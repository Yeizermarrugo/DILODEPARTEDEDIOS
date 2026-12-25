import { isChristmasSeason } from '@/lib/christmas';
import { startSnowField } from '@/lib/snowField';
import { useEffect, useRef, type CSSProperties } from 'react';
import '../../css/christmas.css';

// ─── Luces del header ────────────────────────────────────────────────────────

const LIGHT_SEGMENTS = 24; // 24 × 120px cubre pantallas de hasta 2880px
const BULBS = [
    { x: 20, y: 12 },
    { x: 60, y: 17 },
    { x: 100, y: 12 },
];

export function ChristmasLights() {
    if (!isChristmasSeason()) return null;

    return (
        <div className="xmas-lights" aria-hidden="true">
            {Array.from({ length: LIGHT_SEGMENTS }, (_, s) => (
                <svg key={s} viewBox="0 0 120 34" width={120} height={34}>
                    <path d="M0 2 Q60 30 120 2" fill="none" stroke="#8297ab" strokeWidth={1.5} />
                    {BULBS.map((b, i) => (
                        <g key={b.x} className={`xmas-bulb xmas-bulb--${(s * BULBS.length + i) % 4}`}>
                            <circle cx={b.x} cy={b.y + 7} r={8} opacity={0.22} />
                            <ellipse cx={b.x} cy={b.y + 7} rx={3.6} ry={5} />
                            <rect x={b.x - 2} y={b.y - 1} width={4} height={4} rx={1} className="xmas-bulb__cap" />
                        </g>
                    ))}
                </svg>
            ))}
        </div>
    );
}

// ─── Nieve ───────────────────────────────────────────────────────────────────

// Valores fijos por índice: reparto irregular sin Math.random en cada render
const FLAKES = Array.from({ length: 24 }, (_, i) => ({
    left: `${(i * 37 + 5) % 100}%`,
    size: 4 + ((i * 5) % 5),
    duration: 13 + ((i * 7) % 11),
    delay: -((i * 11) % 24),
    drift: `${((i * 29) % 90) - 45}px`,
}));

export function ChristmasSnow({ subtle = false }: { subtle?: boolean }) {
    if (!isChristmasSeason()) return null;

    return (
        <div className={`xmas-snow ${subtle ? 'xmas-snow--subtle' : ''}`} aria-hidden="true">
            {FLAKES.map((f, i) => (
                <span
                    key={i}
                    style={
                        {
                            left: f.left,
                            width: f.size,
                            height: f.size,
                            animationDuration: `${f.duration}s`,
                            animationDelay: `${f.delay}s`,
                            '--xmas-drift': f.drift,
                        } as CSSProperties
                    }
                />
            ))}
        </div>
    );
}

// ─── Pesebre ─────────────────────────────────────────────────────────────────

function Nativity() {
    return (
        <svg className="xmas-nativity" viewBox="0 0 360 250" aria-hidden="true">
            <defs>
                <radialGradient id="xmas-glow">
                    <stop offset="0" stopColor="#ffe3a0" stopOpacity="0.95" />
                    <stop offset="0.45" stopColor="#e9b65a" stopOpacity="0.45" />
                    <stop offset="1" stopColor="#d4a853" stopOpacity="0" />
                </radialGradient>
                <linearGradient id="xmas-ray" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0" stopColor="#ffe9b8" stopOpacity="0.5" />
                    <stop offset="1" stopColor="#ffe9b8" stopOpacity="0" />
                </linearGradient>
            </defs>

            {/* Estrella de Belén */}
            <path d="M177 42 L183 42 L206 130 L154 130 Z" fill="url(#xmas-ray)" />
            <g className="xmas-star">
                <circle cx={180} cy={40} r={36} fill="url(#xmas-glow)" />
                <path d="M180 2 L184 34 L206 40 L184 46 L180 88 L176 46 L154 40 L176 34 Z" fill="#fff3d0" />
                <path d="M180 40 m-12 -12 L180 36 L192 28 L184 40 L192 52 L180 44 L168 52 L176 40 Z" fill="#ffe3a0" />
            </g>

            {/* Luz interior */}
            <ellipse cx={180} cy={205} rx={112} ry={74} fill="url(#xmas-glow)" />

            <g fill="#0c1822">
                {/* Establo */}
                <path d="M180 100 L292 156 L287 165 L180 112 L73 165 L68 156 Z" />
                <rect x={88} y={152} width={8} height={98} />
                <rect x={264} y={152} width={8} height={98} />
                <rect x={88} y={158} width={184} height={5} />
                <path d="M96 184 L118 162 L124 162 L96 191 Z M264 184 L242 162 L236 162 L264 191 Z" />

                {/* María, arrodillada */}
                <path d="M137 189 C127 190 125 201 126 211 C118 224 114 238 113 250 L158 250 C159 238 155 228 150 220 L163 226 L165 221 L149 208 C150 197 147 188 137 189 Z" />

                {/* José, de pie con su bastón */}
                <circle cx={221} cy={183} r={8.5} />
                <path d="M212 188 C205 196 204 224 201 250 L244 250 C242 224 239 199 230 188 Z" />
                <path d="M243 180 a5 5 0 0 1 9 3 L252 250 L248.5 250 L248.5 184 a2 2 0 0 0 -3 -1 Z" />
                <path d="M228 198 L250 208 L249 213 L226 208 Z" />

                {/* Pesebre */}
                <path d="M160 229 L200 229 L194 241 L166 241 Z" />
                <path d="M167 239 L163 250 L167 250 L173 239 Z M193 239 L197 250 L193 250 L187 239 Z" />

            </g>

            {/* Ovejas */}
            <g fill="#9db0c0">
                <path d="M36 232 c-5 -9 8 -14 13 -9 c5 -6 15 -4 16 2 c7 0 9 8 4 12 l0 13 l-4 0 l0 -10 l-20 0 l0 10 l-4 0 l0 -11 c-3 -1 -5 -4 -5 -7 Z" />
                <path d="M68 225 c5 -4 12 -1 13 5 c-1 4 -8 5 -12 2 Z" />
                <path d="M326 236 c4 -8 -7 -12 -11 -8 c-4 -5 -13 -3 -14 2 c-6 0 -8 7 -3 10 l0 10 l4 0 l0 -8 l17 0 l0 8 l4 0 l0 -9 c2 -1 3 -3 3 -5 Z" />
                <path d="M299 229 c-4 -4 -11 -1 -12 4 c1 4 7 5 11 2 Z" />
            </g>

            {/* El Niño */}
            <path d="M163 229 C168 221 176 223 180 224 C188 222 195 224 197 229 Z" fill="#ffe9b8" />
            <circle cx={171} cy={221} r={4.6} fill="#fff3d0" />
        </svg>
    );
}

// Franja superior + laterales: las estrellas nunca pasan por detrás del texto ni del establo
const STARS = Array.from({ length: 46 }, (_, i) => {
    const side = i >= 30;
    const x = (i * 61.8 + 3) % 100;
    return {
        left: `${side ? (x < 50 ? x * 0.14 : 93 + (x - 50) * 0.13) : x}%`,
        top: `${side ? 20 + ((i * 23.7) % 45) : 2 + ((i * 7.3) % 17)}%`,
        size: 1.5 + (i % 3) * 0.6,
    };
});

function NightSky() {
    return (
        <div className="xmas-sky" aria-hidden="true">
            {STARS.map((s, i) => (
                <span key={i} style={{ left: s.left, top: s.top, width: s.size, height: s.size }} />
            ))}
        </div>
    );
}

// ─── Nieve interactiva ───────────────────────────────────────────────────────

function SnowField() {
    const canvasRef = useRef<HTMLCanvasElement>(null);
    const verseRef = useRef<HTMLSpanElement>(null);
    const citeRef = useRef<HTMLElement>(null);

    useEffect(() => {
        if (!canvasRef.current || !verseRef.current || !citeRef.current) return;
        return startSnowField(canvasRef.current, [verseRef.current, citeRef.current]);
    }, []);

    return (
        <div className="xmas-field">
            <blockquote className="xmas-field__verse">
                <span ref={verseRef}>«Como la nieve serán emblanquecidos»</span>
                <cite ref={citeRef}>Isaías 1:18</cite>
            </blockquote>
            <canvas ref={canvasRef} aria-hidden="true" />
        </div>
    );
}

// ─── Franja del home ─────────────────────────────────────────────────────────

export function ChristmasBanner() {
    if (!isChristmasSeason()) return null;

    return (
        <section className="xmas-banner" aria-label="Mensaje de Navidad">
            <NightSky />
            <svg className="xmas-hills" viewBox="0 0 1440 120" preserveAspectRatio="none" aria-hidden="true">
                <path d="M0 62 C220 10 420 84 700 50 C960 18 1180 74 1440 34 L1440 120 L0 120 Z" fill="#1b3145" />
                <path d="M0 104 C260 72 520 112 800 98 C1060 84 1240 104 1440 88 L1440 120 L0 120 Z" fill="#0c1822" />
            </svg>
            <div className="xmas-banner__inner">
                <div className="xmas-banner__text">
                    <h2 className="xmas-title">Feliz Navidad</h2>
                    <blockquote className="xmas-verse">
                        «Os ha nacido hoy, en la ciudad de David, un Salvador, que es Cristo el Señor»
                        <cite>Lucas 2:11</cite>
                    </blockquote>
                </div>
                <Nativity />
            </div>
            <SnowField />
        </section>
    );
}

// ─── Tarjeta de bienvenida ───────────────────────────────────────────────────

export function ChristmasCard({ onClose }: { onClose: () => void }) {
    const cardRef = useRef<HTMLDivElement>(null);

    useEffect(() => {
        cardRef.current?.focus();
        const onKey = (e: KeyboardEvent) => e.key === 'Escape' && onClose();
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, [onClose]);

    return (
        <div className="xmas-overlay" onClick={onClose}>
            <div
                ref={cardRef}
                tabIndex={-1}
                className="xmas-card"
                role="dialog"
                aria-modal="true"
                aria-labelledby="xmas-card-title"
                onClick={(e) => e.stopPropagation()}
            >
                <NightSky />
                <button type="button" className="xmas-card__close" onClick={onClose} aria-label="Cerrar">
                    &times;
                </button>
                <div className="xmas-card__text">
                    <h2 id="xmas-card-title" className="xmas-title">
                        Feliz Navidad
                    </h2>
                    <p>Que la luz de Jesús llene tu hogar de paz, amor y esperanza.</p>
                    <button type="button" className="xmas-card__cta" onClick={onClose}>
                        Entrar
                    </button>
                </div>
                <Nativity />
            </div>
        </div>
    );
}
