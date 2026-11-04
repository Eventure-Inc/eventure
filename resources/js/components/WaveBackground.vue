<script setup lang="ts">
import { createNoise2D } from 'simplex-noise';
import { onBeforeUnmount, onMounted, useTemplateRef } from 'vue';

type Point = {
    x: number;
    y: number;
    wave: { x: number; y: number };
    cursor: { x: number; y: number; vx: number; vy: number };
};

const props = withDefaults(
    defineProps<{
        strokeColor?: string;
        backgroundColor?: string;
        pointerSize?: number;
    }>(),
    {
        strokeColor: '#ffffff',
        backgroundColor: '#000000',
        pointerSize: 0.5,
    },
);

const LINE_GAP = 8;
const POINT_GAP = 8;

const container = useTemplateRef<HTMLDivElement>('container');
const svg = useTemplateRef<SVGSVGElement>('svg');

const mouse = {
    x: -10,
    y: 0,
    lx: 0,
    ly: 0,
    sx: 0,
    sy: 0,
    vs: 0,
    a: 0,
    set: false,
};
const noise = createNoise2D();

let lines: Point[][] = [];
let paths: SVGPathElement[] = [];
let animationFrame: number | null = null;
let isReducedMotion = false;
let resizeObserver: ResizeObserver | undefined;
let visibilityObserver: IntersectionObserver | undefined;

function buildLines(): void {
    if (!container.value || !svg.value) {
        return;
    }

    const { width, height } = container.value.getBoundingClientRect();
    const totalLines = Math.ceil((width + 200) / LINE_GAP);
    const totalPoints = Math.ceil((height + 30) / POINT_GAP);
    const xStart = (width - LINE_GAP * totalLines) / 2;
    const yStart = (height - POINT_GAP * totalPoints) / 2;

    lines = Array.from({ length: totalLines }, (_, lineIndex) =>
        Array.from({ length: totalPoints }, (_, pointIndex) => ({
            x: xStart + LINE_GAP * lineIndex,
            y: yStart + POINT_GAP * pointIndex,
            wave: { x: 0, y: 0 },
            cursor: { x: 0, y: 0, vx: 0, vy: 0 },
        })),
    );

    paths = lines.map(() => {
        const path = document.createElementNS(
            'http://www.w3.org/2000/svg',
            'path',
        );
        path.setAttribute('fill', 'none');
        path.setAttribute('stroke', props.strokeColor);
        path.setAttribute('stroke-width', '1');

        return path;
    });
    svg.value.replaceChildren(...paths);
}

function onPointerMove(event: PointerEvent): void {
    if (!container.value || animationFrame === null) {
        return;
    }

    const bounds = container.value.getBoundingClientRect();
    mouse.x = event.clientX - bounds.left;
    mouse.y = event.clientY - bounds.top;

    if (!mouse.set) {
        mouse.sx = mouse.x;
        mouse.sy = mouse.y;
        mouse.lx = mouse.x;
        mouse.ly = mouse.y;
        mouse.set = true;
    }
}

function movePoints(time: number): void {
    for (const points of lines) {
        for (const point of points) {
            const move =
                noise(
                    (point.x + time * 0.008) * 0.003,
                    (point.y + time * 0.003) * 0.002,
                ) * 8;

            point.wave.x = Math.cos(move) * 12;
            point.wave.y = Math.sin(move) * 6;

            const distance = Math.hypot(point.x - mouse.sx, point.y - mouse.sy);
            const reach = Math.max(175, mouse.vs);

            if (distance < reach) {
                const strength =
                    (1 - distance / reach) * Math.cos(distance * 0.001);
                const push = strength * reach * mouse.vs * 0.00035;

                point.cursor.vx += Math.cos(mouse.a) * push;
                point.cursor.vy += Math.sin(mouse.a) * push;
            }

            point.cursor.vx = (point.cursor.vx - point.cursor.x * 0.01) * 0.95;
            point.cursor.vy = (point.cursor.vy - point.cursor.y * 0.01) * 0.95;
            point.cursor.x = Math.min(
                50,
                Math.max(-50, point.cursor.x + point.cursor.vx),
            );
            point.cursor.y = Math.min(
                50,
                Math.max(-50, point.cursor.y + point.cursor.vy),
            );
        }
    }
}

function drawLines(): void {
    lines.forEach((points, lineIndex) => {
        const pathData = points
            .map((point, pointIndex) => {
                const isFirst = pointIndex === 0;
                const x =
                    point.x + point.wave.x + (isFirst ? 0 : point.cursor.x);
                const y =
                    point.y + point.wave.y + (isFirst ? 0 : point.cursor.y);

                return `${isFirst ? 'M' : 'L'} ${x} ${y}`;
            })
            .join('');

        paths[lineIndex]?.setAttribute('d', pathData);
    });
}

function tick(time: number): void {
    mouse.sx += (mouse.x - mouse.sx) * 0.1;
    mouse.sy += (mouse.y - mouse.sy) * 0.1;

    const dx = mouse.x - mouse.lx;
    const dy = mouse.y - mouse.ly;

    mouse.vs = Math.min(100, mouse.vs + (Math.hypot(dx, dy) - mouse.vs) * 0.1);
    mouse.lx = mouse.x;
    mouse.ly = mouse.y;
    mouse.a = Math.atan2(dy, dx);

    container.value?.style.setProperty('--x', `${mouse.sx}px`);
    container.value?.style.setProperty('--y', `${mouse.sy}px`);

    movePoints(time);
    drawLines();

    animationFrame = requestAnimationFrame(tick);
}

function startAnimating(): void {
    if (animationFrame === null && !isReducedMotion) {
        animationFrame = requestAnimationFrame(tick);
    }
}

function stopAnimating(): void {
    if (animationFrame !== null) {
        cancelAnimationFrame(animationFrame);
        animationFrame = null;
    }
}

function drawStillFrame(): void {
    movePoints(0);
    drawLines();
}

onMounted(() => {
    if (!container.value) {
        return;
    }

    isReducedMotion = window.matchMedia(
        '(prefers-reduced-motion: reduce)',
    ).matches;

    resizeObserver = new ResizeObserver(() => {
        buildLines();

        if (isReducedMotion) {
            drawStillFrame();
        }
    });
    resizeObserver.observe(container.value);

    // Every card runs its own animation, so only the ones on screen animate.
    visibilityObserver = new IntersectionObserver(([entry]) => {
        if (entry?.isIntersecting) {
            startAnimating();
        } else {
            stopAnimating();
        }
    });
    visibilityObserver.observe(container.value);

    window.addEventListener('pointermove', onPointerMove, { passive: true });
});

onBeforeUnmount(() => {
    stopAnimating();
    resizeObserver?.disconnect();
    visibilityObserver?.disconnect();
    window.removeEventListener('pointermove', onPointerMove);
});
</script>

<template>
    <div
        ref="container"
        class="pointer-events-none absolute inset-0 overflow-hidden"
        :style="{
            backgroundColor,
            '--x': '-0.5rem',
            '--y': '50%',
        }"
        aria-hidden="true"
    >
        <svg ref="svg" class="block size-full" />
        <div
            class="absolute top-0 left-0 rounded-full will-change-transform"
            :style="{
                width: `${pointerSize}rem`,
                height: `${pointerSize}rem`,
                background: strokeColor,
                transform:
                    'translate3d(calc(var(--x) - 50%), calc(var(--y) - 50%), 0)',
            }"
        />
    </div>
</template>
