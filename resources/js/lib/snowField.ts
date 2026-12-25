/**
 * Nieve interactiva del banner navideño: un perfil de alturas (una por columna) que crece solo.
 * Al pasar el ratón o el dedo, una bola rueda sobre él, se lleva la nieve y al soltarla se deshace.
 */

const COLUMN = 4; // px por columna
const MAX_PIXEL_RATIO = 2;
const FIRST_FILL = 0.55; // nieve ya caída al llegar
const GROWTH = 2.4; // px por segundo
const MIN_RADIUS = 7;
const MAX_RADIUS = 34;
const PACKING = 0.32; // la nieve suelta ocupa más que la compactada en la bola
const BALL_SPEED = 1100; // px por segundo
const IDLE_MS = 1400;
const MAX_SLOPE = 4; // px de desnivel entre columnas antes de desmoronarse
const SLUMP_PASSES = 3;
const SMOOTHING = 0.35;
const MAX_CRUMBS = 90;
const MAX_FRAME_S = 0.05;
const GRAVITY = 520;
const INTRO_DISTANCE = 0.3; // parte del ancho que rueda la bola de muestra
const SNOW_INK = '#2d465e';

type Ball = { x: number; y: number; radius: number; angle: number };
type Crumb = { x: number; y: number; vx: number; vy: number; size: number };

/** Dibuja los textos sobre la nieve con la misma posición que tienen en la página. */
function drawInk(ctx: CanvasRenderingContext2D, canvas: HTMLCanvasElement, texts: HTMLElement[]) {
    const origin = canvas.getBoundingClientRect();
    ctx.fillStyle = SNOW_INK;
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    texts.forEach((element) => {
        const rect = element.getBoundingClientRect();
        const style = getComputedStyle(element);
        ctx.font = `${style.fontStyle} ${style.fontWeight} ${style.fontSize} ${style.fontFamily}`;
        ctx.fillText(element.textContent ?? '', rect.left - origin.left + rect.width / 2, rect.top - origin.top + rect.height / 2);
    });
}

function drawBall(ctx: CanvasRenderingContext2D, { x, y, radius, angle }: Ball) {
    const shade = ctx.createRadialGradient(x - radius * 0.35, y - radius * 0.4, radius * 0.1, x, y, radius);
    shade.addColorStop(0, '#ffffff');
    shade.addColorStop(0.65, '#e6eef5');
    shade.addColorStop(1, '#a9bfd2');
    ctx.fillStyle = shade;
    ctx.beginPath();
    ctx.arc(x, y, radius, 0, Math.PI * 2);
    ctx.fill();

    // Marcas que giran: sin ellas la bola parece deslizarse
    ctx.save();
    ctx.translate(x, y);
    ctx.rotate(angle);
    ctx.strokeStyle = 'rgba(120, 148, 173, 0.45)';
    ctx.lineWidth = Math.max(1, radius * 0.07);
    ctx.lineCap = 'round';
    [0.3, 0.55, 0.78].forEach((distance, i) => {
        ctx.beginPath();
        ctx.arc(0, 0, radius * distance, i * 2.2, i * 2.2 + 1.1);
        ctx.stroke();
    });
    ctx.restore();
}

export function startSnowField(canvas: HTMLCanvasElement, texts: HTMLElement[]): () => void {
    const ctx = canvas.getContext('2d');
    if (!ctx) return () => {};

    const still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    let width = 0;
    let height = 0;
    let depth = 0;
    let snow = new Float32Array(0);
    let full = new Float32Array(0);
    let ball: Ball | null = null;
    let crumbs: Crumb[] = [];
    let target: number | null = null;
    let lastMove = 0;
    let lastFrame = 0;
    let frame = 0;
    let visible = false;
    let introDone = still;

    const columnAt = (x: number) => Math.max(0, Math.min(snow.length - 1, Math.round(x / COLUMN)));

    const resize = () => {
        if (canvas.clientWidth === width && canvas.clientHeight === height) return;
        width = canvas.clientWidth;
        height = canvas.clientHeight;
        depth = canvas.parentElement?.clientHeight ?? height;
        const ratio = Math.min(MAX_PIXEL_RATIO, window.devicePixelRatio || 1);
        canvas.width = Math.round(width * ratio);
        canvas.height = Math.round(height * ratio);
        ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
        full = Float32Array.from(
            { length: Math.ceil(width / COLUMN) + 1 },
            (_, i) => depth * (0.86 + 0.07 * Math.sin(i * 0.045) + 0.035 * Math.sin(i * 0.13 + 1) + 0.012 * Math.sin(i * 0.7)),
        );
        snow = full.map((h) => h * (still ? 1 : FIRST_FILL));
        ball = null;
        crumbs = [];
        draw();
    };

    const draw = () => {
        ctx.clearRect(0, 0, width, height);

        ctx.beginPath();
        ctx.moveTo(0, height);
        snow.forEach((h, i) => ctx.lineTo(i * COLUMN, height - h));
        ctx.lineTo(width, height);
        ctx.closePath();
        const body = ctx.createLinearGradient(0, height - depth, 0, height);
        body.addColorStop(0, '#ffffff');
        body.addColorStop(1, '#c9d8e6');
        ctx.fillStyle = body;
        ctx.fill();

        // source-atop: la tinta solo aparece donde hay nieve
        ctx.save();
        ctx.globalCompositeOperation = 'source-atop';
        drawInk(ctx, canvas, texts);
        ctx.restore();

        ctx.fillStyle = '#eef4f9';
        crumbs.forEach((c) => {
            ctx.beginPath();
            ctx.arc(c.x, c.y, c.size, 0, Math.PI * 2);
            ctx.fill();
        });
        if (ball) drawBall(ctx, ball);
    };

    const scatter = (x: number, y: number, count: number, force: number) => {
        const fresh = Array.from({ length: Math.min(count, MAX_CRUMBS - crumbs.length) }, () => ({
            x,
            y,
            vx: (Math.random() - 0.5) * force,
            vy: -Math.random() * force * 0.8,
            size: 1 + Math.random() * 2,
        }));
        crumbs = [...crumbs, ...fresh];
    };

    /** Quita una capa a cada columna que la bola acaba de cruzar y devuelve la nieve recogida. */
    const collect = (from: number, to: number, layer: number) => {
        const step = Math.sign(to - from);
        let area = 0;
        for (let i = columnAt(from); i !== columnAt(to); i += step) {
            const taken = Math.min(snow[i + step], layer);
            snow[i + step] -= taken;
            area += taken * COLUMN;
        }
        return area;
    };

    const roll = (seconds: number) => {
        if (target === null) return;
        ball ??= { x: target, y: height - snow[columnAt(target)] - MIN_RADIUS, radius: MIN_RADIUS, angle: 0 };
        const reach = BALL_SPEED * seconds;
        const x = Math.max(0, Math.min(width, ball.x + Math.max(-reach, Math.min(reach, target - ball.x))));
        const moved = x - ball.x;
        const area = collect(ball.x, x, 10 + ball.radius);
        const radius = Math.min(MAX_RADIUS, Math.sqrt(ball.radius ** 2 + (area * PACKING) / Math.PI));
        const ground = height - snow[columnAt(x)] - radius;
        ball = { x, y: ball.y + (ground - ball.y) * Math.min(1, seconds * 14), radius, angle: ball.angle + moved / radius };
        if (area > 60) scatter(x + Math.sign(moved) * radius * 0.7, height - snow[columnAt(x)] - 4, 2, 130);
    };

    const crumble = () => {
        target = null;
        if (!ball) return;
        const { x, y, radius } = ball;
        scatter(x, y, 14 + Math.round(radius), 90 + radius * 5);
        const spread = radius * 1.6;
        const mound = (Math.PI * radius ** 2) / (spread * Math.sqrt(Math.PI));
        snow = snow.map((h, i) => Math.min(depth, h + mound * Math.exp(-(((i * COLUMN - x) / spread) ** 2))));
        ball = null;
    };

    /** La nieve no aguanta en vertical: el exceso cae a la columna vecina. */
    const slump = () => {
        for (let pass = 0; pass < SLUMP_PASSES; pass++) {
            for (let i = 1; i < snow.length; i++) {
                const drop = snow[i] - snow[i - 1];
                const excess = Math.abs(drop) - MAX_SLOPE;
                if (excess <= 0) continue;
                const shift = Math.sign(drop) * excess * 0.3;
                snow[i] -= shift;
                snow[i - 1] += shift;
            }
        }
        // Alisa lo que falta para el perfil final: con la nieve completa no cambia nada y se detiene
        const gap = snow.map((h, i) => full[i] - h);
        for (let i = 1; i < snow.length - 1; i++) {
            snow[i] = full[i] - gap[i] - SMOOTHING * ((gap[i - 1] + gap[i + 1]) / 2 - gap[i]);
        }
    };

    const moveCrumbs = (seconds: number) => {
        crumbs = crumbs
            .map((c) => ({ ...c, x: c.x + c.vx * seconds, y: c.y + c.vy * seconds, vy: c.vy + GRAVITY * seconds }))
            .filter((c) => c.y < height - snow[columnAt(c.x)] + 4);
    };

    const tick = (now: number) => {
        frame = 0;
        const seconds = Math.min(MAX_FRAME_S, (now - lastFrame) / 1000);
        lastFrame = now;

        roll(seconds);
        if (ball && now - lastMove > IDLE_MS) crumble();
        moveCrumbs(seconds);
        slump();
        let settled = true;
        snow.forEach((h, i) => {
            if (h === full[i]) return;
            const step = GROWTH * seconds * (h > full[i] ? -2 : 1);
            snow[i] = Math.abs(full[i] - h) <= Math.abs(step) ? full[i] : h + step;
            settled = false;
        });
        draw();
        if (!settled || ball || crumbs.length) wake();
    };

    // Sin cambios pendientes no se pide otro fotograma: en reposo no gasta batería
    const wake = () => {
        if (still || frame || !visible) return;
        if (performance.now() - lastFrame > 1000) lastFrame = performance.now();
        frame = requestAnimationFrame(tick);
    };

    const push = (x: number) => {
        target = x;
        lastMove = performance.now();
        wake();
    };

    const onMove = (e: PointerEvent) => push(e.clientX - canvas.getBoundingClientRect().left);
    const onEnd = () => {
        crumble();
        wake();
    };

    const observer = new IntersectionObserver(
        ([entry]) => {
            visible = entry.isIntersecting;
            if (!visible) {
                cancelAnimationFrame(frame);
                frame = 0;
                return;
            }
            if (!introDone) {
                // Una bola rueda sola la primera vez: enseña que se puede jugar
                introDone = true;
                ball = { x: 0, y: height - depth * FIRST_FILL - MIN_RADIUS, radius: MIN_RADIUS, angle: 0 };
                push(width * INTRO_DISTANCE);
            }
            wake();
        },
        { threshold: 0.6 },
    );

    const resizer = new ResizeObserver(() => {
        resize();
        wake();
    });

    resize();
    resizer.observe(canvas);
    observer.observe(canvas);
    document.fonts?.ready.then(draw);
    if (!still) {
        canvas.addEventListener('pointermove', onMove);
        canvas.addEventListener('pointerdown', onMove);
        ['pointerup', 'pointercancel', 'pointerleave'].forEach((type) => canvas.addEventListener(type, onEnd));
    }

    return () => {
        cancelAnimationFrame(frame);
        visible = false;
        observer.disconnect();
        resizer.disconnect();
        canvas.removeEventListener('pointermove', onMove);
        canvas.removeEventListener('pointerdown', onMove);
        ['pointerup', 'pointercancel', 'pointerleave'].forEach((type) => canvas.removeEventListener(type, onEnd));
    };
}
