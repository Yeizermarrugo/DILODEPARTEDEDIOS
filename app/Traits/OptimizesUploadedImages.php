<?php

namespace App\Traits;

use App\Rules\ValidImageContent;
use App\Support\ImageVariants;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;

trait OptimizesUploadedImages
{
    /**
     * Redimensiona (si excede $maxWidth) y convierte a WebP.
     * Los GIF se dejan intactos para no romper animaciones.
     *
     * @return array{contents: string, extension: string, mime: string}
     */
    protected function optimizeImageForUpload(UploadedFile $file, int $maxWidth, int $quality): array
    {
        return $this->optimizeImageBytes(
            file_get_contents($file->getRealPath()),
            $file->getMimeType(),
            $maxWidth,
            $quality,
            $file->getClientOriginalExtension() ?: 'bin',
        );
    }

    /**
     * @return array{contents: string, extension: string, mime: string}
     */
    protected function optimizeImageBytes(string $contents, string $mime, int $maxWidth, int $quality, string $fallbackExtension = 'bin'): array
    {
        $dimensions = @getimagesizefromstring($contents);
        if ($dimensions === false || $dimensions[0] > ValidImageContent::MAX_DIMENSION
            || $dimensions[1] > ValidImageContent::MAX_DIMENSION
            || $dimensions[0] * $dimensions[1] > ValidImageContent::MAX_PIXELS) {
            throw new \RuntimeException('La imagen excede las dimensiones permitidas o no es válida.');
        }

        if ($mime === 'image/gif') {
            return ['contents' => $contents, 'extension' => 'gif', 'mime' => 'image/gif'];
        }

        // Leer la orientación EXIF antes de decodificar para poder liberar los bytes originales.
        $orientation = $mime === 'image/jpeg' ? $this->exifOrientation($contents) : 1;

        $source = match ($mime) {
            'image/jpeg' => imagecreatefromstring($contents),
            'image/png' => imagecreatefromstring($contents),
            'image/webp' => imagecreatefromstring($contents),
            default => null,
        };

        if (! $source) {
            return ['contents' => $contents, 'extension' => $fallbackExtension, 'mime' => $mime];
        }

        unset($contents);

        if (! imageistruecolor($source)) {
            imagepalettetotruecolor($source);
        }
        imagealphablending($source, false);
        imagesavealpha($source, true);

        $width = imagesx($source);
        $height = imagesy($source);

        if (max($width, $height) > $maxWidth) {
            $targetWidth = max(1, (int) round($width * $maxWidth / max($width, $height)));
            $source = $this->resizeToWidth($source, $targetWidth, $width, $height);
        }

        // Rotar después de redimensionar: rotar la imagen completa duplica un bitmap
        // de ~48 MB (12 MP) y agota el memory_limit de 128M.
        $source = $this->applyExifOrientation($source, $orientation);

        return ['contents' => $this->encodeWebp($source, $quality), 'extension' => 'webp', 'mime' => 'image/webp'];
    }

    /**
     * Genera una variante más pequeña (para cards/grids) a partir de un WebP ya optimizado.
     */
    protected function makeThumbnail(string $webpContents, int $thumbWidth, int $quality = 75): string
    {
        $source = imagecreatefromstring($webpContents);

        if (! imageistruecolor($source)) {
            imagepalettetotruecolor($source);
        }
        imagealphablending($source, false);
        imagesavealpha($source, true);

        $width = imagesx($source);
        $height = imagesy($source);

        if ($width > $thumbWidth) {
            $source = $this->resizeToWidth($source, $thumbWidth, $width, $height);
        }

        return $this->encodeWebp($source, $quality);
    }

    /** Guarda junto al WebP full una de sus versiones reducidas (ver ImageVariants). */
    protected function storeVariant(Filesystem $disk, string $webpKey, string $webpContents, string $variant): void
    {
        $disk->put(ImageVariants::path($webpKey, $variant), $this->makeThumbnail($webpContents, ImageVariants::WIDTHS[$variant]), [
            'visibility' => 'public',
            'CacheControl' => 'public, max-age=31536000, immutable',
            'ContentType' => 'image/webp',
        ]);
    }

    private function resizeToWidth($source, int $targetWidth, int $width, int $height)
    {
        $targetHeight = max(1, (int) round($height * ($targetWidth / $width)));
        $resized = imagecreatetruecolor($targetWidth, $targetHeight);
        imagealphablending($resized, false);
        imagesavealpha($resized, true);
        imagecopyresampled($resized, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);
        imagedestroy($source);

        return $resized;
    }

    private function encodeWebp($source, int $quality): string
    {
        ob_start();
        imagewebp($source, null, $quality);
        $contents = ob_get_clean();
        imagedestroy($source);

        return $contents;
    }

    private function exifOrientation(string $contents): int
    {
        $stream = fopen('php://memory', 'r+');
        fwrite($stream, $contents);
        rewind($stream);
        $exif = @exif_read_data($stream);
        fclose($stream);

        return (int) ($exif['Orientation'] ?? 1);
    }

    private function applyExifOrientation($image, int $orientation)
    {
        $rotated = match ($orientation) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => null,
        };

        if (! $rotated) {
            return $image;
        }

        imagedestroy($image);

        return $rotated;
    }
}
