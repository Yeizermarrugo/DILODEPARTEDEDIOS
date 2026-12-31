import { ChristmasSnow } from '@/components/ChristmasTheme';
import LikeButton from '@/components/LikeButton';
import PageHead from '@/components/PageHead';
import { DevocionalDetailsSkeleton } from '@/components/SectionSkeletons';
import { ShareButton } from '@/components/ShareButton';
import TextToSpeechButton from '@/components/TextToSpeechButton';
import { useCoverImage } from '@/components/useCoverImage';
import PublishedContent from '@/content/PublishedContent';
import { extractReadingBlocks } from '@/utils/ttsReading';
import { Link, usePage } from '@inertiajs/react';
import { ArrowLeft, ChevronLeft, ChevronRight, Eye } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { csrfHeaders } from '@/lib/csrf';
import '../../css/devocionalDetails.css';

type Devocional = {
    id?: string;
    titulo?: string;
    contenido: string;
    imagen: string;
    created_at?: string;
    autor?: string;
    is_devocional?: number; // 0=estudio | 1=devocional | 2=ensenanza
    views_count?: number;
    shares_count?: number;
};

type NavItem = {
    id: string;
    categoria: string;
    crosses_book: boolean;
};

type StudyNav = {
    prev: NavItem | null;
    next: NavItem | null;
    current_book: string | null;
    position_in_book: number | null;
    total_in_book: number;
};

type SeriesNavEp = {
    id: string;
    titulo: string;
    visible: boolean;
    publish_at: string;
};

type SeriesNav = {
    serie_titulo: string;
    serie_id: string;
    position: number;
    total: number;
    prev: SeriesNavEp | null;
    next: SeriesNavEp | null;
};

type Props = {
    devocional: Devocional;
    like_type?: 'devocional' | 'estudio' | 'ensenanza';
    nav?: StudyNav | null;
    series_nav?: SeriesNav | null;
};

function getContentType(is_devocional?: number | string): 'devocional' | 'estudio' | 'ensenanza' {
    const val = Number(is_devocional);
    if (val === 3) return 'estudio';
    if (val === 2) return 'ensenanza';
    return 'devocional';
}

const StudyNavigation = ({ nav }: { nav: StudyNav }) => {
    const progressPct = nav.position_in_book && nav.total_in_book ? Math.round((nav.position_in_book / nav.total_in_book) * 100) : 0;

    return (
        <div className="study-nav">
            <div className="study-nav__header">
                <span className="study-nav__book-name">{nav.current_book}</span>
                {nav.position_in_book != null && (
                    <span className="study-nav__counter">
                        {nav.position_in_book} / {nav.total_in_book}
                    </span>
                )}
            </div>

            <div className="study-nav__progress-bar">
                <div className="study-nav__progress-fill" style={{ width: `${progressPct}%` }} />
            </div>

            <div className="study-nav__buttons">
                {nav.prev ? (
                    <Link
                        href={`/estudio-biblico/${nav.prev.id}`}
                        className={`study-nav__btn study-nav__btn--prev${nav.prev.crosses_book ? ' study-nav__btn--cross-book' : ''}`}
                        title={nav.prev.crosses_book ? `Libro anterior: ${nav.prev.categoria}` : 'Estudio anterior'}
                    >
                        <ChevronLeft className="study-nav__icon" size={20} />
                        <span className="study-nav__label">
                            {nav.prev.crosses_book ? (
                                <>
                                    <small>Libro anterior</small>
                                    <strong>{nav.prev.categoria}</strong>
                                </>
                            ) : (
                                <span>Anterior</span>
                            )}
                        </span>
                    </Link>
                ) : (
                    <div className="study-nav__btn study-nav__btn--prev study-nav__btn--disabled">
                        <ChevronLeft className="study-nav__icon" size={20} />
                        <span className="study-nav__label">
                            <span>Inicio</span>
                        </span>
                    </div>
                )}

                {nav.next ? (
                    <Link
                        href={`/estudio-biblico/${nav.next.id}`}
                        className={`study-nav__btn study-nav__btn--next${nav.next.crosses_book ? ' study-nav__btn--cross-book' : ''}`}
                        title={nav.next.crosses_book ? `Siguiente libro: ${nav.next.categoria}` : 'Siguiente estudio'}
                    >
                        <span className="study-nav__label">
                            {nav.next.crosses_book ? (
                                <>
                                    <small>Siguiente libro</small>
                                    <strong>{nav.next.categoria}</strong>
                                </>
                            ) : (
                                <span>Siguiente</span>
                            )}
                        </span>
                        <ChevronRight className="study-nav__icon" size={20} />
                    </Link>
                ) : (
                    <div className="study-nav__btn study-nav__btn--next study-nav__btn--disabled">
                        <span className="study-nav__label">
                            <span>Fin</span>
                        </span>
                        <ChevronRight className="study-nav__icon" size={20} />
                    </div>
                )}
            </div>
        </div>
    );
};

function useCountdown(targetIso: string | null) {
    const [time, setTime] = useState<{ h: number; m: number; s: number } | null>(null);

    useEffect(() => {
        if (!targetIso) {
            setTime(null);
            return;
        }

        const tick = () => {
            const diff = new Date(targetIso).getTime() - Date.now();
            if (diff <= 0 || diff >= 24 * 3600 * 1000) {
                setTime(null);
                return;
            }
            const totalSec = Math.floor(diff / 1000);
            setTime({ h: Math.floor(totalSec / 3600), m: Math.floor((totalSec % 3600) / 60), s: totalSec % 60 });
        };

        tick();
        const id = setInterval(tick, 1000);
        return () => clearInterval(id);
    }, [targetIso]);

    return time;
}

const SeriesNavigation = ({ nav }: { nav: SeriesNav }) => {
    const progressPct = Math.round((nav.position / nav.total) * 100);
    const nextCountdown = useCountdown(nav.next && !nav.next.visible ? nav.next.publish_at : null);
    const pad = (n: number) => String(n).padStart(2, '0');

    const formatDate = (iso: string) =>
        new Date(iso)
            .toLocaleDateString('es-ES', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })
            .replace(/^\w/, (c) => c.toUpperCase());

    return (
        <div className="study-nav">
            <div className="study-nav__header">
                <span className="study-nav__book-name">{nav.serie_titulo}</span>
                <span className="study-nav__counter">
                    {nav.position} / {nav.total}
                </span>
            </div>

            <div className="study-nav__progress-bar">
                <div className="study-nav__progress-fill" style={{ width: `${progressPct}%` }} />
            </div>

            <div className="study-nav__buttons">
                {nav.prev && nav.prev.visible ? (
                    <Link href={`/series/${nav.prev.id}`} className="study-nav__btn study-nav__btn--prev">
                        <ChevronLeft className="study-nav__icon" size={20} />
                        <span className="study-nav__label">
                            <span>Anterior</span>
                        </span>
                    </Link>
                ) : (
                    <div className="study-nav__btn study-nav__btn--prev study-nav__btn--disabled">
                        <ChevronLeft className="study-nav__icon" size={20} />
                        <span className="study-nav__label">
                            <span>Inicio</span>
                        </span>
                    </div>
                )}

                {nav.next ? (
                    nav.next.visible ? (
                        <Link href={`/series/${nav.next.id}`} className="study-nav__btn study-nav__btn--next">
                            <span className="study-nav__label">
                                <span>Siguiente</span>
                            </span>
                            <ChevronRight className="study-nav__icon" size={20} />
                        </Link>
                    ) : (
                        <div className="study-nav__btn study-nav__btn--next study-nav__btn--upcoming">
                            <span className="study-nav__label">
                                <small>Próximamente</small>
                                {nextCountdown ? (
                                    <span className="study-nav__countdown">
                                        {pad(nextCountdown.h)}:{pad(nextCountdown.m)}:{pad(nextCountdown.s)}
                                    </span>
                                ) : (
                                    <strong>{formatDate(nav.next.publish_at)}</strong>
                                )}
                            </span>
                            <ChevronRight className="study-nav__icon" size={20} />
                        </div>
                    )
                ) : (
                    <div className="study-nav__btn study-nav__btn--next study-nav__btn--disabled">
                        <span className="study-nav__label">
                            <span>Fin</span>
                        </span>
                        <ChevronRight className="study-nav__icon" size={20} />
                    </div>
                )}
            </div>
        </div>
    );
};

/** El servidor ya envió el texto (initial/article.blade.php): pasar por el esqueleto lo haría parpadear. */
const hasInitialContent = (): boolean => document.querySelector('[data-initial-content]') !== null;

const DevocionalDetailsPage = (props: Props) => {
    const page = usePage().props as Record<string, unknown>;
    const devocional = props.devocional ?? (page.devocional as Devocional | undefined);
    const likeType = (props.like_type ?? (page.like_type as string | undefined) ?? getContentType(devocional?.is_devocional)) as
        | 'devocional'
        | 'estudio'
        | 'ensenanza';
    const nav = props.nav ?? (page.nav as StudyNav | undefined | null) ?? null;
    const seriesNav = props.series_nav ?? (page.series_nav as SeriesNav | undefined | null) ?? null;

    const [loading, setLoading] = useState(() => typeof window !== 'undefined' && !hasInitialContent());
    const [viewsCount, setViewsCount] = useState(devocional?.views_count ?? 0);
    const [activeBlockIndex, setActiveBlockIndex] = useState<number | null>(null);
    const [pastHero, setPastHero] = useState(false);
    const { src: coverSrc, loaded: imageLoaded } = useCoverImage(devocional?.imagen ?? '');
    const readingBlocks = useMemo(() => extractReadingBlocks(devocional?.contenido ?? ''), [devocional?.contenido]);
    const hasLeadingHeading = readingBlocks[0]?.kind === 'heading';
    const bodyIndex = activeBlockIndex === null ? null : activeBlockIndex - (hasLeadingHeading ? 1 : 0);
    const bodyActiveIndex = bodyIndex === null || bodyIndex < 0 ? null : bodyIndex;

    useEffect(() => {
        const t = setTimeout(() => setLoading(false), 1000);
        return () => clearTimeout(t);
    }, []);

    useEffect(() => {
        const onScroll = () => {
            // Hero height ≈ 56.25vw (16:9). Transition starts at 70% of hero.
            const threshold = window.innerWidth * (9 / 16) * 0.7;
            setPastHero(window.scrollY > threshold);
        };
        window.addEventListener('scroll', onScroll, { passive: true });
        onScroll();
        return () => window.removeEventListener('scroll', onScroll);
    }, []);

    useEffect(() => {
        setViewsCount(devocional?.views_count ?? 0);
    }, [devocional?.views_count]);

    // ── Track view ─────────────────────────────────────────────────────────────
    useEffect(() => {
        const devId = devocional?.id;
        if (!devId) return;

        fetch(`/devocionales/${devId}/view`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                ...csrfHeaders(),
            },
        })
            .then((r) => r.json())
            .then((data: { status: string }) => {
                if (data.status === 'recorded') {
                    setViewsCount((c) => c + 1);
                }
            });
    }, [devocional?.id]);

    if (!devocional) return <div>No se encontró el devocional.</div>;

    // ── Helpers ────────────────────────────────────────────────────────────────
    const getH1Text = (html: string) => html.match(/<h1[^>]*>(.*?)<\/h1>/i)?.[1].trim() ?? '';

    const removeFirstH1 = (html: string) => html.replace(/<h1[^>]*>.*?<\/h1>/gi, '').trim();

    const decodeEntities = (str: string) => {
        if (typeof document === 'undefined')
            return str
                .replace(/&amp;/g, '&')
                .replace(/&lt;/g, '<')
                .replace(/&gt;/g, '>')
                .replace(/&quot;/g, '"')
                .replace(/&#039;/g, "'")
                .replace(/&nbsp;/g, ' ');
        const el = document.createElement('textarea');
        el.innerHTML = str;
        return el.value;
    };

    const devocionalContent = removeFirstH1(devocional.contenido);
    const h1Text = decodeEntities(getH1Text(devocional.contenido) || devocional.titulo || '');

    const backHref = likeType === 'estudio' ? '/estudios' : likeType === 'ensenanza' ? '/series' : '/devocionales';

    const formattedDate = devocional.created_at
        ? new Date(devocional.created_at)
              .toLocaleDateString('es-ES', { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' })
              .replace(/^\w/, (c) => c.toUpperCase())
        : '';

    if (loading && !imageLoaded) {
        return (
            <>
                <PageHead />
                <DevocionalDetailsSkeleton />
            </>
        );
    }

    return (
        <div className="dd-page">
            <PageHead />
            {/* Tenue: es una página de lectura */}
            <ChristmasSnow subtle />
            <a href={backHref} className={`dd-back-btn${pastHero ? ' dd-back-btn--scrolled' : ''}`}>
                <ArrowLeft size={14} /> Atrás
            </a>

            {/* ── Hero ─────────────────────────────────────── */}
            <div className="dd-hero">
                <div className="dd-hero__bg" style={{ backgroundImage: `url(${coverSrc})` }} aria-hidden="true" />
                <div className="dd-hero__overlay" aria-hidden="true" />
            </div>

            {/* Title fixed in viewport — content scrolls over it for "hide behind" illusion */}
            <div className="dd-hero__title-wrapper">
                <h1 className="dd-hero__title">{h1Text}</h1>
            </div>

            {/* ── Body ─────────────────────────────────────── */}
            <div className="dd-body">
                <div className="dd-content">
                    <TextToSpeechButton contentId={devocional.id} html={devocional.contenido ?? ''} onBlockChange={setActiveBlockIndex} />

                    <article className="dd-article" lang="es">
                        <PublishedContent html={devocionalContent} activeIndex={bodyActiveIndex} />
                    </article>

                    <footer className="dd-footer">
                        <div className="dd-byline">
                            {devocional.autor && <span className="dd-byline__author">{devocional.autor}</span>}
                            {formattedDate && <time className="dd-byline__date">{formattedDate}</time>}
                        </div>

                        {devocional.id && (
                            <div className="dd-actions">
                                <span className="dd-actions__views">
                                    <Eye size={16} />
                                    {viewsCount}
                                </span>
                                <ShareButton type={likeType} id={devocional.id} sharesCount={devocional.shares_count ?? 0} variant="default" />
                                <LikeButton type={likeType} id={devocional.id} variant="default" />
                            </div>
                        )}
                    </footer>

                    {nav && likeType === 'estudio' && <StudyNavigation nav={nav} />}
                    {seriesNav && likeType === 'ensenanza' && <SeriesNavigation nav={seriesNav} />}
                </div>
            </div>
        </div>
    );
};

export default DevocionalDetailsPage;
