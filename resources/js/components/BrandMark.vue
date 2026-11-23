<script setup lang="ts">
/**
 * The Eventure logo: the gradient "E" tile and the wordmark. The tile
 * tilts when its nearest `group/logo` ancestor (usually the link that
 * wraps it) is hovered.
 *
 * - md: the navigation bar.
 * - lg: standalone screens like sign in.
 */
withDefaults(defineProps<{ size?: 'md' | 'lg' }>(), {
    size: 'md',
});
</script>

<template>
    <span class="flex items-center gap-2.5">
        <span
            class="flex items-center justify-center bg-gradient-to-br from-emerald-300 to-teal-600 font-black text-neutral-950 shadow-lg shadow-emerald-500/20 transition-transform group-hover/logo:-rotate-6"
            :class="
                size === 'lg'
                    ? 'size-11 rounded-2xl text-xl'
                    : 'size-9 rounded-xl text-base'
            "
            >E</span
        >
        <span
            class="font-bold tracking-tight text-white"
            :class="size === 'lg' ? 'text-2xl' : 'text-lg'"
            >Eventure</span
        >
    </span>
</template>
