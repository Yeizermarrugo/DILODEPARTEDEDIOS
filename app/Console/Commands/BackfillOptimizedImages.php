<?php

namespace App\Console\Commands;

use App\Models\Devocional;
use App\Models\Ensenanza;
use App\Models\PostImage;
use App\Support\ImageVariants;
use App\Traits\OptimizesUploadedImages;
use Illuminate\Console\Command;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class BackfillOptimizedImages extends Command
{
    use OptimizesUploadedImages;

    protected $signature = 'images:optimize-backfill
        {--dry-run : List what would change without touching S3 or the database}
        {--variants-only : Only add the missing smaller versions of WebP images; never touches originals or the database}
        {--limit=0 : Stop after N images per model (0 = no limit)}';

    protected $description = 'Resize + convert to WebP the images already stored in S3/R2 for devocionales, ensenanzas and post_images, and update their URLs.';

    private int $processed = 0;

    private int $failed = 0;

    private int $skipped = 0;

    private int $variantsGenerated = 0;

    private int $bytesBefore = 0;

    private int $bytesAfter = 0;

    public function handle(): int
    {
        $baseUrl = rtrim((string) config('filesystems.disks.s3.url', ''), '/');

        if ($baseUrl === '') {
            $this->error('filesystems.disks.s3.url is not configured.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $limit = (int) $this->option('limit');

        $this->components->info(match (true) {
            $dryRun => 'Dry run — no changes will be made.',
            (bool) $this->option('variants-only') => 'Variants only — new files will be added; originals and DB rows stay as they are.',
            default => 'Live run — S3 objects and DB rows will be modified.',
        });

        $this->backfillColumn(Devocional::class, 'imagen', $baseUrl, $dryRun, $limit, maxWidth: 1600, quality: 80, variants: [ImageVariants::THUMB, ImageVariants::MEDIUM]);
        $this->backfillColumn(Ensenanza::class, 'imagen', $baseUrl, $dryRun, $limit, maxWidth: 1600, quality: 80, variants: [ImageVariants::THUMB]);
        $this->backfillColumn(PostImage::class, 'url', $baseUrl, $dryRun, $limit, maxWidth: 1080, quality: 82, variants: [ImageVariants::THUMB]);

        $savedKb = round(($this->bytesBefore - $this->bytesAfter) / 1024, 1);
        $this->components->info("Done. Processed {$this->processed}, skipped {$this->skipped}, variants generated {$this->variantsGenerated}, failed {$this->failed}. Saved {$savedKb} KiB.");

        return $this->failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @param  class-string<Model>  $modelClass
     * @param  string[]  $variants
     */
    private function backfillColumn(string $modelClass, string $column, string $baseUrl, bool $dryRun, int $limit, int $maxWidth, int $quality, array $variants): void
    {
        $disk = Storage::disk('s3');
        $prefix = $baseUrl.'/';
        $table = (new $modelClass)->getTable();
        $this->components->info("Scanning {$table}.{$column}");

        $count = 0;

        $modelClass::query()
            ->whereNotNull($column)
            ->where($column, 'like', $prefix.'%')
            ->chunkById(25, function ($rows) use ($column, $prefix, $disk, $dryRun, $limit, $maxWidth, $quality, $variants, &$count) {
                foreach ($rows as $row) {
                    if ($limit > 0 && $count >= $limit) {
                        return false;
                    }

                    $url = $row->{$column};
                    $key = substr($url, strlen($prefix));

                    if (ImageVariants::supports($key)) {
                        try {
                            $this->ensureVariants($key, $disk, $dryRun, $variants);
                        } catch (\Throwable $exception) {
                            $this->failed++;
                            $this->warn("Failed to generate variants for {$key}: {$exception->getMessage()}");
                        }

                        $this->skipped++;

                        continue;
                    }

                    if ($this->option('variants-only')) {
                        $this->skipped++;

                        continue;
                    }

                    $count++;

                    try {
                        $this->backfillOne($row, $column, $key, $disk, $prefix, $dryRun, $maxWidth, $quality, $variants);
                    } catch (\Throwable $exception) {
                        $this->failed++;
                        $this->warn("Failed {$key}: {$exception->getMessage()}");
                    }
                }

                return true;
            });
    }

    /** @param string[] $variants */
    private function backfillOne(Model $row, string $column, string $key, $disk, string $prefix, bool $dryRun, int $maxWidth, int $quality, array $variants): void
    {
        if (! $disk->exists($key)) {
            $this->skipped++;
            $this->warn("Missing in S3, skipping: {$key}");

            return;
        }

        $contents = $disk->get($key);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($contents);

        $optimized = $this->optimizeImageBytes($contents, $mime, $maxWidth, $quality);

        if ($optimized['extension'] !== 'webp') {
            // GIF or unsupported format — nothing to optimize.
            $this->skipped++;

            return;
        }

        $originalBytes = strlen($contents);
        $newBytes = strlen($optimized['contents']);

        if ($dryRun) {
            $this->line(sprintf('Would optimize %s (%s KiB -> %s KiB)', $key, round($originalBytes / 1024, 1), round($newBytes / 1024, 1)));
            $this->bytesBefore += $originalBytes;
            $this->bytesAfter += $newBytes;
            $this->processed++;

            return;
        }

        $newKey = dirname($key).'/'.Str::random(40).'.webp';

        $disk->put($newKey, $optimized['contents'], [
            'visibility' => 'public',
            'CacheControl' => 'public, max-age=31536000, immutable',
            'ContentType' => 'image/webp',
        ]);

        foreach ($variants as $variant) {
            $this->storeVariant($disk, $newKey, $optimized['contents'], $variant);
            $this->variantsGenerated++;
        }

        $row->forceFill([$column => $prefix.$newKey])->save();

        $disk->delete($key);

        $this->bytesBefore += $originalBytes;
        $this->bytesAfter += $newBytes;
        $this->processed++;

        $this->line(sprintf('Optimized %s -> %s (%s KiB -> %s KiB)', $key, $newKey, round($originalBytes / 1024, 1), round($newBytes / 1024, 1)));
    }

    /** @param string[] $variants */
    private function ensureVariants(string $key, Filesystem $disk, bool $dryRun, array $variants): void
    {
        $missing = array_filter($variants, fn (string $variant) => ! $disk->exists(ImageVariants::path($key, $variant)));

        if ($missing === [] || ! $disk->exists($key)) {
            return;
        }

        $contents = $dryRun ? '' : $disk->get($key);

        foreach ($missing as $variant) {
            if (! $dryRun) {
                $this->storeVariant($disk, $key, $contents, $variant);
            }

            $this->variantsGenerated++;
            $this->line(($dryRun ? 'Would generate: ' : 'Generated: ').ImageVariants::path($key, $variant));
        }
    }
}
