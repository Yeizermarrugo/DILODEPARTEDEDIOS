<?php

namespace App\Support;

/**
 * Smaller copies stored next to a full-size WebP: "abc.webp" -> "abc_thumb.webp".
 * The name is a convention, never saved in the database. Keep in step with resources/js/lib/imageThumb.ts
 */
final class ImageVariants
{
    /** Cards and grids. */
    public const THUMB = 'thumb';

    /** Content cover on phones. */
    public const MEDIUM = 'medium';

    /** Variant => width in pixels. */
    public const WIDTHS = [self::THUMB => 640, self::MEDIUM => 960];

    /** Accepts a storage path or a full URL; only WebP images have variants. */
    public static function path(string $path, string $variant): ?string
    {
        return self::supports($path) ? substr($path, 0, -strlen('.webp'))."_{$variant}.webp" : null;
    }

    public static function supports(string $path): bool
    {
        return str_ends_with(strtolower($path), '.webp');
    }
}
