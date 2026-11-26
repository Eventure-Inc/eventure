<script setup lang="ts">
/**
 * The Eventure logo: the app icon and the wordmark. The icon tilts when
 * its nearest `group/logo` ancestor (usually the link that wraps it) is
 * hovered.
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
        <img
            src="/images/eventure-app-icon.svg"
            alt=""
            width="36"
            height="36"
            class="shrink-0 drop-shadow-[0_6px_14px_rgb(16_185_129_/_0.25)] transition-transform group-hover/logo:-rotate-6 motion-reduce:transition-none"
            :class="size === 'lg' ? 'size-11' : 'size-9'"
        />
        <span
            class="font-bold tracking-tight text-white"
            :class="size === 'lg' ? 'text-2xl' : 'text-lg'"
            >Eventure</span
        >
    </span>
</template>
