<script setup lang="ts">
import BrandMark from '@/components/BrandMark.vue';
import LiquidAtmosphere from '@/components/LiquidAtmosphere.vue';
import { help, home } from '@/routes';
import { Link } from '@inertiajs/vue3';
import AdBanner from '@/components/AdBanner.vue';
import { getPageAds } from '@/adConfig';
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const page = usePage();

const ads = computed(() =>
    ['auth/Login', 'auth/Register'].includes(page.component)
        ? undefined
        : getPageAds(page.component),
);

defineProps<{
    title: string;
}>();
</script>

<template>
    <div class="relative isolate min-h-screen text-neutral-200">
        <LiquidAtmosphere />

        <main
            class="relative flex min-h-screen flex-col items-center justify-center px-4 py-12 sm:py-16"
        >
            <Link
                :href="home()"
                class="group/logo rounded-2xl focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-emerald-300"
            >
                <BrandMark size="lg" />
            </Link>
            <p class="mt-3 mb-8 text-center text-sm text-neutral-400">
                Plan events with the people who matter
            </p>

            <div class="w-full max-w-[400px] animate-rise surface p-6 sm:p-8">
                <h1
                    class="mb-6 text-xl font-semibold tracking-tight text-white"
                >
                    {{ title }}
                </h1>
                <slot />
            </div>

            <p class="mt-6 flex items-center gap-1.5 text-xs text-neutral-500">
                <svg
                    class="size-3.5"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="2"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    aria-hidden="true"
                >
                    <rect x="4" y="11" width="16" height="10" rx="2" />
                    <path d="M8 11V7a4 4 0 0 1 8 0v4" />
                </svg>
                Your events are private and invitation-only
            </p>
            <Link
                :href="help()"
                class="mt-2 text-xs font-medium text-emerald-300 transition-colors hover:text-emerald-200"
                >What is Eventure? Read the help page</Link
            >
        </main>
    </div>
</template>
