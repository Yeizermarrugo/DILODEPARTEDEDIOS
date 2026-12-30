type ImageVariant = 'thumb' | 'medium';

/**
 * Deriva la URL de una versión reducida generada en backend a partir de la URL
 * full, ej. ".../imagenes/abc.webp" -> ".../imagenes/abc_thumb.webp". Solo los
 * WebP las tienen (ver app/Support/ImageVariants.php).
 */
function toVariantSrc(url: string, variant: ImageVariant): string {
    return url.replace(/\.webp$/i, `_${variant}.webp`);
}

/** Miniatura (~640px) para tarjetas y listas. */
export function toThumbSrc(url: string | null | undefined): string | undefined {
    return url ? toVariantSrc(url, 'thumb') : undefined;
}

/** Versión mediana (~960px) para la portada en celulares. */
export function toMediumSrc(url: string): string {
    return toVariantSrc(url, 'medium');
}
