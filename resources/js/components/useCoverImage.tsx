import { useEffect, useState } from 'react';
import { toMediumSrc } from '@/lib/imageThumb';

// Mismo corte que la precarga de app.blade.php
const PHONE_QUERY = '(max-width: 480px)';

interface CoverImage {
    src: string;
    loaded: boolean;
}

/** Portada según pantalla: mediana en celulares, full en el resto o si la mediana aún no existe. */
export function useCoverImage(url: string): CoverImage {
    const [loaded, setLoaded] = useState(false);
    const [missingSrc, setMissingSrc] = useState<string | null>(null);

    const isPhone = typeof window !== 'undefined' && window.matchMedia(PHONE_QUERY).matches;
    const mediumSrc = toMediumSrc(url);
    const src = isPhone && mediumSrc !== missingSrc ? mediumSrc : url;

    useEffect(() => {
        if (!src) return;
        const img = new window.Image();
        img.onload = () => setLoaded(true);
        img.onerror = () => {
            if (src !== url) setMissingSrc(src);
        };
        img.src = src;

        return () => {
            img.onload = null;
            img.onerror = null;
        };
    }, [src, url]);

    return { src, loaded };
}
