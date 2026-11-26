<script setup lang="ts">
import { cn, initials } from '@/lib/utils';
import { computed } from 'vue';

const props = withDefaults(
    defineProps<{
        firstName: string;
        lastName: string;
        /** A stable number (e.g. a user or connection id) used to pick a color. */
        seed?: number;
        size?: 'sm' | 'md' | 'lg';
        class?: string;
    }>(),
    { seed: undefined, size: 'md', class: undefined },
);

const palette = [
    'from-emerald-400/90 to-teal-600 text-emerald-950',
    'from-sky-400/90 to-indigo-600 text-sky-950',
    'from-amber-300/90 to-orange-600 text-amber-950',
    'from-fuchsia-400/90 to-purple-700 text-fuchsia-950',
    'from-rose-400/90 to-red-700 text-rose-950',
    'from-lime-300/90 to-emerald-700 text-lime-950',
];

const colorClasses = computed(() => {
    const seed = props.seed ?? (props.firstName.charCodeAt(0) || 0);

    return palette[Math.abs(seed) % palette.length];
});

const sizeClasses = {
    sm: 'size-7 text-[11px]',
    md: 'size-10 text-sm',
    lg: 'size-12 text-base',
};
</script>

<template>
    <span
        :class="
            cn(
                'inline-flex shrink-0 items-center justify-center rounded-full bg-gradient-to-br font-bold ring-1 ring-white/15 select-none',
                colorClasses,
                sizeClasses[size],
                props.class,
            )
        "
        aria-hidden="true"
    >
        {{ initials(firstName, lastName) }}
    </span>
</template>
