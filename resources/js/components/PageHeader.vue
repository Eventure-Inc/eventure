<script setup lang="ts">
defineProps<{
    eyebrow?: string;
    title: string;
    subtitle?: string;
}>();
</script>

<template>
    <header
        class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between"
    >
        <div class="min-w-0">
            <p v-if="eyebrow" class="eyebrow">{{ eyebrow }}</p>
            <h1
                class="mt-1.5 text-3xl font-bold tracking-tight text-balance text-white sm:text-4xl"
            >
                {{ title }}
            </h1>
            <p v-if="subtitle || $slots.subtitle" class="mt-2 text-neutral-400">
                <slot name="subtitle">{{ subtitle }}</slot>
            </p>
        </div>
        <div
            v-if="$slots.actions"
            class="flex shrink-0 flex-wrap items-center gap-2"
        >
            <slot name="actions" />
        </div>
    </header>
</template>
