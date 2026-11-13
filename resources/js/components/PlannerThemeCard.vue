<script setup lang="ts">
import type { PlannerTheme } from '@/types';
import { ref, watch } from 'vue';

const props = defineProps<{
    theme: PlannerTheme;
    /** The card's illustration: a URL, null when it couldn't be drawn, undefined while loading. */
    imageUrl?: string | null;
    selected?: boolean;
    disabled?: boolean;
}>();

const emit = defineEmits<{
    choose: [theme: PlannerTheme];
}>();

const imageLoaded = ref(false);

watch(
    () => props.imageUrl,
    () => (imageLoaded.value = false),
);
</script>

<template>
    <button
        type="button"
        :disabled="disabled"
        :aria-pressed="selected"
        class="group/theme relative flex flex-col overflow-hidden rounded-2xl bg-neutral-950 text-left ring-1 transition duration-200 focus-visible:ring-2 focus-visible:ring-emerald-300 focus-visible:outline-none disabled:cursor-wait motion-reduce:transition-none"
        :class="
            selected
                ? 'shadow-xl ring-2 shadow-emerald-500/15 ring-emerald-400'
                : 'ring-white/10 hover:-translate-y-1 hover:shadow-xl hover:shadow-black/40 hover:ring-white/25'
        "
        @click="emit('choose', theme)"
    >
        <div
            class="relative aspect-[4/3] overflow-hidden bg-gradient-to-br from-emerald-500/25 via-teal-900/40 to-neutral-950"
        >
            <div
                class="absolute inset-0 flex items-center justify-center"
                aria-hidden="true"
            >
                <span
                    class="flex size-16 items-center justify-center rounded-2xl bg-white/10 text-emerald-200 ring-1 ring-white/15 backdrop-blur"
                    :class="imageUrl === undefined ? 'animate-pulse' : ''"
                >
                    <i :class="['ti', `ti-${theme.icon}`, 'text-4xl']" />
                </span>
            </div>
            <div
                v-if="imageUrl === undefined"
                class="shimmer absolute inset-0"
                aria-hidden="true"
            />
            <img
                v-if="imageUrl"
                :src="imageUrl"
                alt=""
                class="absolute inset-0 size-full object-cover transition duration-500 group-hover/theme:scale-105"
                :class="imageLoaded ? 'opacity-100' : 'opacity-0'"
                @load="imageLoaded = true"
            />
            <span
                v-if="selected"
                class="absolute top-2.5 right-2.5 flex size-7 items-center justify-center rounded-full bg-emerald-400 text-neutral-950 shadow-lg"
                aria-hidden="true"
            >
                <i class="ti ti-check text-base" />
            </span>
        </div>
        <div class="flex flex-1 flex-col p-3.5">
            <h3 class="leading-snug font-semibold text-white">
                {{ theme.title }}
            </h3>
            <p
                v-if="theme.description"
                class="mt-1 line-clamp-2 text-xs leading-relaxed text-neutral-400"
            >
                {{ theme.description }}
            </p>
        </div>
    </button>
</template>

<style scoped>
.shimmer {
    background: linear-gradient(
        100deg,
        transparent 20%,
        rgba(255, 255, 255, 0.08) 50%,
        transparent 80%
    );
    background-size: 200% 100%;
    animation: shimmer 1.4s ease-in-out infinite;
}

@keyframes shimmer {
    from {
        background-position: 150% 0;
    }

    to {
        background-position: -50% 0;
    }
}

@media (prefers-reduced-motion: reduce) {
    .shimmer {
        animation: none;
    }
}
</style>
