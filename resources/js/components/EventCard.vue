<script setup lang="ts">
import { show as showEvent } from '@/routes/events';
import type { EventCardData } from '@/types';
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps<{
    event: EventCardData;
    hideLocation?: boolean;
    /** Shorter cover, for side columns. */
    compact?: boolean;
    /** Greyed out, e.g. for past or cancelled events. */
    muted?: boolean;
    /** Larger photo and title, for the next event on Home. */
    featured?: boolean;
}>();

/** Splits HomeController's "Tue, Jan 15 · 7:00 pm" into its parts. */
const when = computed(() => {
    const [, weekday = '', month = '', day = ''] =
        props.event.startsAt.match(/^(\w+), (\w+) (\d+)/) ?? [];
    const time = props.event.startsAt.split(' · ')[1] ?? '';

    return { weekday, month, day, time };
});
</script>

<template>
    <article
        class="group/card relative flex flex-col overflow-hidden rounded-3xl bg-graphite-900 shadow-[0_24px_48px_-28px_rgb(0_0_0/0.9)] ring-1 ring-white/[0.08] transition duration-300 ease-out focus-within:ring-emerald-300/50 hover:-translate-y-0.5 hover:shadow-[0_32px_60px_-28px_rgb(0_0_0/0.95)] hover:ring-white/20"
        :class="{
            'opacity-70 hover:opacity-100': muted,
            'lg:flex-row': featured,
        }"
    >
        <div
            class="relative overflow-hidden"
            :class="
                compact
                    ? 'h-24'
                    : featured
                      ? 'aspect-[16/10] sm:aspect-[21/9] lg:aspect-auto lg:min-h-[22rem] lg:w-[62%] lg:shrink-0'
                      : 'aspect-[16/9]'
            "
        >
            <img
                :src="event.coverUrl"
                alt=""
                loading="lazy"
                class="size-full object-cover transition-transform duration-700 ease-out group-hover/card:scale-105"
                :class="{ grayscale: muted }"
            />
            <div
                class="absolute inset-0 bg-gradient-to-t from-graphite-900 via-graphite-900/25 to-transparent"
                :class="{
                    'lg:bg-gradient-to-r lg:from-transparent lg:via-transparent lg:to-graphite-900':
                        featured,
                }"
                aria-hidden="true"
            />
            <div class="absolute inset-x-3 top-3 flex items-start gap-2">
                <span
                    v-if="featured"
                    class="inline-flex items-center gap-1.5 rounded-full bg-black/55 px-2.5 py-1 text-[11px] font-semibold tracking-wider text-emerald-200 uppercase ring-1 ring-emerald-300/25 backdrop-blur-md"
                >
                    <span
                        class="size-1.5 rounded-full bg-emerald-300"
                        aria-hidden="true"
                    />
                    Next up
                </span>
                <div
                    v-if="$slots.badge"
                    class="rounded-full bg-black/55 backdrop-blur-md"
                    :class="{ 'ml-auto': !featured }"
                >
                    <slot name="badge" />
                </div>
            </div>
        </div>

        <!--
            z-index without position: as a flex item this still stacks above
            the cover, while the title link's overlay stays sized to the
            whole card.
        -->
        <div
            class="z-[1] -mt-10 flex min-w-0 flex-1 flex-col px-5 pb-5"
            :class="{
                'sm:px-7 sm:pb-7 lg:mt-0 lg:-ml-14 lg:justify-center lg:py-8 lg:pr-8 lg:pl-0':
                    featured,
            }"
        >
            <div class="flex items-end gap-4">
                <div
                    class="flex shrink-0 flex-col items-center justify-center rounded-2xl bg-graphite-950/85 text-white shadow-lg ring-1 ring-white/15 backdrop-blur-md"
                    :class="featured ? 'size-20' : 'size-16'"
                    aria-hidden="true"
                >
                    <span
                        class="text-[10px] font-semibold tracking-widest text-emerald-300 uppercase"
                        >{{ when.month }}</span
                    >
                    <span
                        class="leading-7 font-bold tabular-nums"
                        :class="featured ? 'text-3xl' : 'text-2xl'"
                        >{{ when.day }}</span
                    >
                </div>
            </div>

            <h3
                class="mt-3 leading-snug font-semibold tracking-tight break-words text-white"
                :class="featured ? 'text-2xl sm:text-3xl' : 'text-lg'"
            >
                <Link
                    :href="showEvent(event.id)"
                    class="after:absolute after:inset-0 after:rounded-3xl focus-visible:outline-none"
                    >{{ event.name }}</Link
                >
            </h3>

            <div
                class="mt-1.5 flex flex-wrap gap-x-4 gap-y-1 text-sm text-neutral-400"
            >
                <span class="inline-flex items-center gap-1.5">
                    <i
                        class="ti ti-clock text-base text-neutral-500"
                        aria-hidden="true"
                    />
                    {{ when.weekday }} · {{ when.time }}
                </span>
                <span
                    v-if="!hideLocation"
                    class="inline-flex min-w-0 items-center gap-1.5"
                >
                    <i
                        class="ti ti-map-pin text-base text-neutral-500"
                        aria-hidden="true"
                    />
                    <span class="min-w-0 truncate">{{ event.location }}</span>
                </span>
            </div>

            <!-- Above the stretched title link, so its buttons stay clickable. -->
            <div class="relative z-10 mt-auto" :class="{ 'lg:mt-8': featured }">
                <slot />
            </div>
        </div>
    </article>
</template>
