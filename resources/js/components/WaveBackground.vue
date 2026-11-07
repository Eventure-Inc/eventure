<script setup lang="ts">
import { createNoise2D } from 'simplex-noise';
import { onBeforeUnmount, onMounted, useTemplateRef } from 'vue';

type Point = {
    x: number;
    y: number;
    wave: { x: number; y: number };
};

const props = withDefaults(
    defineProps<{
        strokeColor?: string;
        backgroundColor?: string;
    }>(),
    {
        strokeColor: '#ffffff',
        backgroundColor: '#000000',
    },
);

const LINE_GAP = 8;
const POINT_GAP = 8;

const container = useTemplateRef<HTMLDivElement>('container');
const svg = useTemplateRef<SVGSVGElement>('svg');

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
        }
    }
}

function drawLines(): void {
    lines.forEach((points, lineIndex) => {
        const pathData = points
            .map((point, pointIndex) => {
                const x = point.x + point.wave.x;
                const y = point.y + point.wave.y;

                return `${pointIndex === 0 ? 'M' : 'L'} ${x} ${y}`;
            })
            .join('');

        paths[lineIndex]?.setAttribute('d', pathData);
    });
}

function tick(time: number): void {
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
});

onBeforeUnmount(() => {
    stopAnimating();
    resizeObserver?.disconnect();
    visibilityObserver?.disconnect();
});
</script>

<template>
    <div
        ref="container"
        class="pointer-events-none absolute inset-0 overflow-hidden"
        :style="{ backgroundColor }"
        aria-hidden="true"
    >
        <svg ref="svg" class="block size-full" />
    </div>
</template>
