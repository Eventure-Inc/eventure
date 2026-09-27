<script setup lang="ts">
import { home } from '@/routes';
import { Link } from '@inertiajs/vue3';

defineProps<{
    title: string;
}>();
</script>

<template>
    <div
        class="flex min-h-screen flex-col items-center bg-neutral-950 px-6 py-16"
    >
        <Link :href="home()" class="mb-1.5 flex items-center gap-2.5">
            <span
                class="flex h-9 w-9 items-center justify-center rounded-lg bg-brand text-lg font-semibold text-white"
                >E</span
            >
            <span class="text-xl font-medium text-white">Eventure</span>
        </Link>
        <p class="mb-6 text-sm text-neutral-400">
            Plan events with the people who matter
        </p>

        <div
            class="w-full max-w-[380px] rounded-xl border border-neutral-800 bg-neutral-900 p-6"
        >
            <h1 class="mb-4 text-base font-medium text-white">{{ title }}</h1>
            <slot />
        </div>

        <p class="mt-5 flex items-center gap-1.5 text-xs text-neutral-500">
            <svg
                class="h-3.5 w-3.5"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="2"
                stroke-linecap="round"
                stroke-linejoin="round"
            >
                <rect x="4" y="11" width="16" height="10" rx="2" />
                <path d="M8 11V7a4 4 0 0 1 8 0v4" />
            </svg>
            Your events and groups are private by default
        </p>
    </div>
</template>
