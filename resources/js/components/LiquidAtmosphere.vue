<script lang="ts">
/** Remembered across pages, so the fallback doesn't flash on each visit. */
let wasInteractive = false;
</script>

<script setup lang="ts">
/**
 * The app's background artwork: a graphite-to-midnight base with slow,
 * silky emerald, teal and faint violet forms around the edges, and a
 * darker calm zone where content sits.
 *
 * Pure CSS and SVG, fixed behind the page. The only motion is a slow
 * transform drift on a few layers, which the browser composites on the
 * GPU without repainting; it stops entirely for reduced motion.
 *
 * - full: the default, for most pages.
 * - subtle: quieter, for dense working screens like Admin.
 */
import LiquidCanvas from '@/components/LiquidCanvas.vue';
import { ref } from 'vue';

withDefaults(defineProps<{ intensity?: 'full' | 'subtle' }>(), {
    intensity: 'full',
});

/** True once the interactive WebGL layer is running; the CSS forms step aside. */
const interactive = ref(wasInteractive);

function setInteractive(value: boolean) {
    interactive.value = value;
    wasInteractive = value;
}
</script>

<template>
    <div
        class="atmosphere"
        :class="{ 'is-interactive': interactive }"
        :data-intensity="intensity"
        aria-hidden="true"
    >
        <div class="atmosphere__base" />

        <LiquidCanvas
            :intensity="intensity === 'subtle' ? 0.5 : 1"
            :mouse-strength="intensity === 'subtle' ? 0.5 : 1"
            @ready="setInteractive(true)"
            @unavailable="setInteractive(false)"
        />

        <div class="atmosphere__glow atmosphere__glow--emerald" />
        <div class="atmosphere__glow atmosphere__glow--teal" />
        <div class="atmosphere__glow atmosphere__glow--violet" />
        <div class="atmosphere__glow atmosphere__glow--midnight" />

        <svg
            class="atmosphere__silk atmosphere__silk--upper"
            viewBox="0 0 1600 900"
            preserveAspectRatio="xMidYMid slice"
        >
            <defs>
                <linearGradient id="silk-emerald" x1="0" y1="0" x2="1" y2="0">
                    <stop offset="0" stop-color="#34d399" stop-opacity="0" />
                    <stop
                        offset="0.35"
                        stop-color="#34d399"
                        stop-opacity="0.55"
                    />
                    <stop
                        offset="0.7"
                        stop-color="#14b8a6"
                        stop-opacity="0.35"
                    />
                    <stop offset="1" stop-color="#0f766e" stop-opacity="0" />
                </linearGradient>
                <linearGradient id="silk-violet" x1="0" y1="0" x2="1" y2="0">
                    <stop offset="0" stop-color="#8b5cf6" stop-opacity="0" />
                    <stop
                        offset="0.6"
                        stop-color="#a78bfa"
                        stop-opacity="0.35"
                    />
                    <stop offset="1" stop-color="#6d28d9" stop-opacity="0" />
                </linearGradient>
                <linearGradient id="silk-sheen" x1="0" y1="0" x2="1" y2="0">
                    <stop offset="0" stop-color="#ffffff" stop-opacity="0" />
                    <stop
                        offset="0.45"
                        stop-color="#d1fae5"
                        stop-opacity="0.5"
                    />
                    <stop offset="1" stop-color="#ffffff" stop-opacity="0" />
                </linearGradient>
                <filter
                    id="silk-soften"
                    x="-20%"
                    y="-50%"
                    width="140%"
                    height="200%"
                >
                    <feGaussianBlur stdDeviation="28" />
                </filter>
                <filter
                    id="silk-haze"
                    x="-20%"
                    y="-50%"
                    width="140%"
                    height="200%"
                >
                    <feGaussianBlur stdDeviation="3" />
                </filter>
            </defs>

            <!-- Broad, soft folds of silk across the top edge. -->
            <g filter="url(#silk-soften)">
                <path
                    d="M-100 210 C 220 60, 470 300, 760 170 S 1250 20, 1700 160"
                    stroke="url(#silk-emerald)"
                    stroke-width="150"
                    fill="none"
                />
                <path
                    d="M-80 60 C 300 180, 620 -40, 980 90 S 1420 230, 1720 40"
                    stroke="url(#silk-violet)"
                    stroke-width="90"
                    fill="none"
                    opacity="0.7"
                />
            </g>

            <!-- Thin refracted highlights riding the folds. -->
            <g filter="url(#silk-haze)" opacity="0.55">
                <path
                    d="M-100 170 C 230 30, 480 260, 770 135 S 1250 -10, 1700 120"
                    stroke="url(#silk-sheen)"
                    stroke-width="1.5"
                    fill="none"
                />
                <path
                    d="M-100 250 C 210 110, 460 330, 750 210 S 1260 70, 1700 205"
                    stroke="url(#silk-sheen)"
                    stroke-width="1"
                    fill="none"
                    opacity="0.6"
                />
            </g>
        </svg>

        <svg
            class="atmosphere__silk atmosphere__silk--lower"
            viewBox="0 0 1600 900"
            preserveAspectRatio="xMidYMid slice"
        >
            <g filter="url(#silk-soften)">
                <path
                    d="M1700 760 C 1420 640, 1180 880, 900 780 S 420 640, -100 820"
                    stroke="url(#silk-emerald)"
                    stroke-width="120"
                    fill="none"
                    opacity="0.65"
                />
            </g>
            <g filter="url(#silk-haze)" opacity="0.4">
                <path
                    d="M1700 720 C 1420 600, 1180 840, 900 745 S 420 600, -100 780"
                    stroke="url(#silk-sheen)"
                    stroke-width="1.25"
                    fill="none"
                />
            </g>
        </svg>

        <div class="atmosphere__calm" />
        <div class="atmosphere__grain" />
    </div>
</template>

<style scoped>
.atmosphere {
    --atmo-strength: 1;

    position: fixed;
    inset: 0;
    z-index: -10;
    overflow: hidden;
    pointer-events: none;
    contain: strict;
}

.atmosphere[data-intensity='subtle'] {
    --atmo-strength: 0.45;
}

.atmosphere__base {
    position: absolute;
    inset: 0;
    background:
        radial-gradient(120% 80% at 50% -10%, #0a1226 0%, transparent 60%),
        linear-gradient(180deg, #080b12 0%, #06080c 55%, #05070a 100%);
}

/*
 * The CSS forms below are the fallback artwork. When the WebGL layer is
 * running they fade out, leaving only the calm zone and grain on top.
 */
.atmosphere__glow,
.atmosphere__silk {
    transition: opacity 1.2s ease;
}

/*
 * Once faded out, hide them outright and drop their GPU layers, so the
 * browser stops keeping blurred SVGs composited behind the canvas.
 */
.atmosphere.is-interactive .atmosphere__glow,
.atmosphere.is-interactive .atmosphere__silk {
    opacity: 0 !important;
    visibility: hidden;
    animation-play-state: paused;
    will-change: auto;
    transition:
        opacity 1.2s ease,
        visibility 0s linear 1.2s;
}

/* The shader has its own calm zone, so the CSS one only adds a touch. */
.atmosphere.is-interactive .atmosphere__calm {
    opacity: 0.45;
}

/* Large, pre-softened light pools. Radial gradients need no blur filter. */
.atmosphere__glow {
    position: absolute;
    border-radius: 9999px;
    opacity: calc(var(--atmo-strength) * 1);
    will-change: transform;
}

.atmosphere__glow--emerald {
    top: -28vmax;
    left: -18vmax;
    width: 70vmax;
    height: 52vmax;
    background: radial-gradient(
        closest-side,
        rgb(16 185 129 / 0.16),
        rgb(16 185 129 / 0.05) 55%,
        transparent
    );
    animation: atmo-drift-a 46s ease-in-out infinite alternate;
}

.atmosphere__glow--teal {
    top: -24vmax;
    right: -22vmax;
    width: 64vmax;
    height: 50vmax;
    background: radial-gradient(
        closest-side,
        rgb(20 184 166 / 0.16),
        rgb(20 184 166 / 0.04) 60%,
        transparent
    );
    animation: atmo-drift-b 58s ease-in-out infinite alternate;
}

.atmosphere__glow--violet {
    top: 30vh;
    right: -30vmax;
    width: 48vmax;
    height: 48vmax;
    background: radial-gradient(
        closest-side,
        rgb(139 92 246 / 0.1),
        rgb(139 92 246 / 0.03) 60%,
        transparent
    );
    animation: atmo-drift-c 64s ease-in-out infinite alternate;
}

.atmosphere__glow--midnight {
    bottom: -30vmax;
    left: -20vmax;
    width: 80vmax;
    height: 55vmax;
    background: radial-gradient(
        closest-side,
        rgb(30 58 138 / 0.18),
        transparent
    );
    animation: atmo-drift-b 72s ease-in-out infinite alternate-reverse;
}

.atmosphere__silk {
    position: absolute;
    left: -10%;
    width: 120%;
    height: 70vh;
    min-height: 420px;
    opacity: calc(var(--atmo-strength) * 0.85);
    will-change: transform;
}

.atmosphere__silk--upper {
    top: -14vh;
    animation: atmo-flow 52s ease-in-out infinite alternate;
}

.atmosphere__silk--lower {
    bottom: -22vh;
    opacity: calc(var(--atmo-strength) * 0.55);
    animation: atmo-flow 68s ease-in-out infinite alternate-reverse;
}

/* Darkens the middle of the page, where cards, text and forms live. */
.atmosphere__calm {
    position: absolute;
    inset: 0;
    background: radial-gradient(
        ellipse 62% 58% at 50% 62%,
        rgb(6 8 12 / 0.82) 0%,
        rgb(6 8 12 / 0.45) 55%,
        transparent 85%
    );
}

/* Fine film grain, so the gradients never band. */
.atmosphere__grain {
    position: absolute;
    inset: 0;
    opacity: 0.05;
    background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='160' height='160'%3E%3Cfilter id='n'%3E%3CfeTurbulence type='fractalNoise' baseFrequency='0.85' numOctaves='2' stitchTiles='stitch'/%3E%3C/filter%3E%3Crect width='100%25' height='100%25' filter='url(%23n)'/%3E%3C/svg%3E");
}

@keyframes atmo-drift-a {
    from {
        transform: translate3d(0, 0, 0) scale(1);
    }
    to {
        transform: translate3d(6vmax, 3vmax, 0) scale(1.08);
    }
}

@keyframes atmo-drift-b {
    from {
        transform: translate3d(0, 0, 0) scale(1.05);
    }
    to {
        transform: translate3d(-5vmax, 4vmax, 0) scale(0.97);
    }
}

@keyframes atmo-drift-c {
    from {
        transform: translate3d(0, 0, 0);
    }
    to {
        transform: translate3d(-6vmax, -5vmax, 0);
    }
}

@keyframes atmo-flow {
    from {
        transform: translate3d(-2%, 0, 0) rotate(-1.5deg);
    }
    to {
        transform: translate3d(2%, 2.5%, 0) rotate(1.5deg);
    }
}

/* Small screens: keep the artwork, drop the slowest-to-render layer. */
@media (max-width: 640px) {
    .atmosphere__silk--lower {
        display: none;
    }

    .atmosphere__silk--upper {
        height: 45vh;
    }
}

@media (prefers-reduced-motion: reduce) {
    .atmosphere__glow,
    .atmosphere__silk {
        animation: none !important;
        will-change: auto;
    }
}
</style>
