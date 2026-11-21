<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

/**
 * The app's primary call to action. Renders a button (listen for
 * `click`), or a link when `href` is given, e.g. from pages that open
 * the modal on Home.
 *
 * - hero: the large card-style CTA on Home.
 * - nav: the compact pill in the top bar.
 * - fab: the round button in the middle of the mobile tab bar.
 */
withDefaults(
    defineProps<{
        variant?: 'hero' | 'nav' | 'fab';
        href?: string;
    }>(),
    { variant: 'nav', href: undefined },
);
</script>

<template>
    <component
        :is="href ? Link : 'button'"
        :href="href"
        :type="href ? undefined : 'button'"
        :aria-label="variant === 'fab' ? 'Create an event' : undefined"
        class="group/cta relative isolate inline-flex items-center overflow-hidden text-neutral-950 transition duration-200 ease-out focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-300 active:scale-[0.97]"
        :class="{
            'w-full gap-4 rounded-2xl bg-gradient-to-br from-emerald-300 via-emerald-400 to-teal-500 p-4 pr-5 text-left shadow-[0_18px_40px_-20px_rgba(16,185,129,0.55)] hover:-translate-y-0.5 hover:shadow-[0_22px_46px_-18px_rgba(16,185,129,0.7)] sm:p-5 sm:pr-6':
                variant === 'hero',
            'gap-2 rounded-full bg-gradient-to-br from-emerald-300 via-emerald-400 to-teal-500 py-2 pr-4 pl-3 text-sm font-semibold shadow-[0_6px_18px_-8px_rgba(16,185,129,0.6)] hover:shadow-[0_8px_22px_-6px_rgba(16,185,129,0.75)]':
                variant === 'nav',
            'size-14 justify-center rounded-full bg-gradient-to-br from-emerald-300 via-emerald-400 to-teal-500 shadow-[0_10px_30px_-6px_rgba(16,185,129,0.85)] ring-4 ring-graphite-950':
                variant === 'fab',
        }"
    >
        <!-- Light sweep on hover. -->
        <span
            class="pointer-events-none absolute inset-y-0 -left-1/2 -z-10 w-1/2 -skew-x-12 bg-white/35 opacity-0 transition-all duration-700 ease-out group-hover/cta:left-[120%] group-hover/cta:opacity-100"
            aria-hidden="true"
        />

        <template v-if="variant === 'hero'">
            <span
                class="flex size-12 shrink-0 items-center justify-center rounded-xl bg-neutral-950/90 text-emerald-300 shadow-inner transition-transform duration-300 group-hover/cta:rotate-90 sm:size-14"
                aria-hidden="true"
            >
                <i class="ti ti-plus text-2xl sm:text-3xl" />
            </span>
            <span class="min-w-0 flex-1">
                <span
                    class="block text-lg leading-tight font-bold tracking-tight sm:text-xl"
                    >Create an event</span
                >
                <span
                    class="mt-0.5 block text-sm font-medium text-emerald-950/75"
                    >Plan it yourself, or let AI find the venue and theme.</span
                >
            </span>
            <i
                class="ti ti-arrow-right hidden text-2xl transition-transform group-hover/cta:translate-x-1 sm:block"
                aria-hidden="true"
            />
        </template>

        <template v-else-if="variant === 'nav'">
            <i
                class="ti ti-plus text-lg transition-transform duration-300 group-hover/cta:rotate-90"
                aria-hidden="true"
            />
            Create event
        </template>

        <i
            v-else
            class="ti ti-plus text-3xl transition-transform duration-300 group-hover/cta:rotate-90"
            aria-hidden="true"
        />
    </component>
</template>
