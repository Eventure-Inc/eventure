<script setup lang="ts">
import WaveBackground from '@/components/WaveBackground.vue';
import { show as showEvent } from '@/routes/events';
import type { EventCardData } from '@/types';
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps<{
    event: EventCardData;
    hideLocation?: boolean;
}>();

/** Reads the tile's month and day from HomeController's "Tue, Jan 15 · 7:00 pm". */
const dateTile = computed(() => {
    const [, month = '', day = ''] =
        props.event.startsAt.match(/^\w+, (\w+) (\d+)/) ?? [];

    return { month, day };
});
</script>

<template>
    <div
        class="overflow-hidden rounded-xl border border-card-border bg-white text-card-ink shadow-card"
    >
        <div class="relative h-40">
            <img :src="event.coverUrl" alt="" class="size-full object-cover" />
            <div class="absolute top-3 right-3">
                <slot name="badge" />
            </div>
        </div>

        <div class="relative">
            <WaveBackground stroke-color="#cfe4d8" background-color="#ffffff" />
            <div class="relative p-5">
                <div class="flex items-start gap-4">
                    <div
                        class="flex size-16 shrink-0 flex-col items-center justify-center rounded-lg border border-card-border bg-card-tile"
                        aria-hidden="true"
                    >
                        <span class="text-2xl leading-7 font-bold">{{
                            dateTile.day
                        }}</span>
                        <span
                            class="text-xs font-medium tracking-wide text-card-muted uppercase"
                            >{{ dateTile.month }}</span
                        >
                    </div>

                    <div class="min-w-0 flex-1">
                        <h3 class="text-xl leading-7 font-bold break-words">
                            <Link
                                :href="showEvent(event.id)"
                                class="transition-colors hover:text-card-accent"
                                >{{ event.name }}</Link
                            >
                        </h3>
                        <div
                            class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-sm text-card-muted"
                        >
                            <span class="inline-flex items-center gap-1.5">
                                <i
                                    class="ti ti-calendar-event text-base"
                                    aria-hidden="true"
                                />
                                {{ event.startsAt }}
                            </span>
                            <span
                                v-if="!hideLocation"
                                class="inline-flex min-w-0 items-center gap-1.5"
                            >
                                <i
                                    class="ti ti-map-pin text-base"
                                    aria-hidden="true"
                                />
                                <span class="min-w-0 break-words">{{
                                    event.location
                                }}</span>
                            </span>
                        </div>
                    </div>
                </div>
                <slot />
            </div>
        </div>
    </div>
</template>
