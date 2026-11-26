<script lang="ts">
/** Whether the canvas has faded in once; later pages show it straight away. */
let shownBefore = false;
</script>

<script setup lang="ts">
import { getLiquidRenderer, releaseLiquidRenderer } from '@/lib/liquidRenderer';
import type { LiquidColors, LiquidRenderer } from '@/lib/liquidRenderer';
import { onMounted, onUnmounted, ref, watch } from 'vue';

/**
 * The interactive WebGL layer of the background: slow liquid-silk folds
 * that bend gently toward the cursor. Emits `unavailable` when WebGL2
 * isn't supported (or the GPU drops it), so the parent can show its
 * static fallback instead.
 *
 * Phones and touch screens get a lighter, 30 fps version without cursor
 * tracking; reduced-motion users get a single still frame.
 */
const props = withDefaults(
    defineProps<{
        /** 0–1: how much of the artwork shows over the base color. */
        intensity?: number;
        /** Multiplier on the flow speed. */
        speed?: number;
        /** 0–1: how strongly the cursor bends the surface. */
        mouseStrength?: number;
        colors?: LiquidColors;
    }>(),
    {
        intensity: 1,
        speed: 1,
        mouseStrength: 1,
        colors: () => ({
            base: '#06080c',
            deep: '#0a1226',
            primary: '#34d399',
            secondary: '#14b8a6',
            accent: '#8b5cf6',
        }),
    },
);

const emit = defineEmits<{
    ready: [];
    unavailable: [];
}>();

const host = ref<HTMLElement | null>(null);
const visible = ref(shownBefore);
let renderer: LiquidRenderer | null = null;

function deviceOptions() {
    const coarse = window.matchMedia('(pointer: coarse)').matches;
    const small = window.innerWidth < 768;
    const still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const light = coarse || small;

    return {
        intensity: props.intensity,
        speed: props.speed,
        mouseStrength: light ? 0 : props.mouseStrength,
        colors: props.colors,
        resolutionScale: light ? 0.35 : 0.5,
        maxFps: light ? 30 : 60,
        still,
    };
}

onMounted(() => {
    renderer = getLiquidRenderer(deviceOptions());

    if (!renderer || !host.value) {
        emit('unavailable');

        return;
    }

    renderer.onLost = () => {
        visible.value = false;
        emit('unavailable');
    };

    host.value.appendChild(renderer.canvas);
    renderer.start();

    // Fade in on the next frame, once the first image is drawn.
    requestAnimationFrame(() => {
        visible.value = true;
        shownBefore = true;
        emit('ready');
    });
});

watch(
    () => [props.intensity, props.speed, props.mouseStrength, props.colors],
    () => renderer?.setOptions(deviceOptions()),
    { deep: true },
);

onUnmounted(() => {
    if (renderer) {
        renderer.stop();
        renderer.onLost = null;
        renderer.canvas.remove();
        releaseLiquidRenderer();
    }
});
</script>

<template>
    <div
        ref="host"
        class="liquid-canvas"
        :class="{ 'is-visible': visible }"
        aria-hidden="true"
    />
</template>

<style scoped>
.liquid-canvas {
    position: absolute;
    inset: 0;
    opacity: 0;
    transition: opacity 1.2s ease;
}

.liquid-canvas.is-visible {
    opacity: 1;
}

.liquid-canvas :deep(canvas) {
    display: block;
    width: 100%;
    height: 100%;
}
</style>
