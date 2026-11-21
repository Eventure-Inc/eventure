<script setup lang="ts">
defineProps<{
    icon: string;
    title: string;
    description?: string;
}>();
</script>

<template>
    <div
        class="flex flex-col items-center surface px-6 py-10 text-center"
        role="status"
    >
        <span
            class="flex size-12 items-center justify-center rounded-2xl bg-emerald-400/10 text-emerald-300 ring-1 ring-emerald-300/20"
            aria-hidden="true"
        >
            <i :class="['ti text-2xl', `ti-${icon}`]" />
        </span>
        <p class="mt-4 font-semibold text-white">{{ title }}</p>
        <p v-if="description" class="mt-1 max-w-sm text-sm text-neutral-400">
            {{ description }}
        </p>
        <div v-if="$slots.default" class="mt-5">
            <slot />
        </div>
    </div>
</template>
