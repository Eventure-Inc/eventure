<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import { events as eventsRoute } from '@/routes/calendar';
import type { CalendarEvent } from '@/types';
import FullCalendar from '@fullcalendar/vue3';
import dayGridPlugin from '@fullcalendar/vue3/daygrid';
import timeGridPlugin from '@fullcalendar/vue3/timegrid';
import classicThemePlugin from '@fullcalendar/vue3/themes/classic';
import '@fullcalendar/vue3/skeleton.css';
import '@fullcalendar/vue3/themes/classic/theme.css';
import '@fullcalendar/vue3/themes/classic/palette.css';
import { Head } from '@inertiajs/vue3';
import { onMounted, ref } from 'vue';
import type { CalendarOptions, EventSourceFuncInfo } from '@fullcalendar/vue3';

// FullCalendar mounts its grid via Preact, independently of Vue's own
// vdom. Inertia SSRs every page in dev, and Preact can't render that
// structure server-side, so hydrating straight into SSR output causes
// a node mismatch and the grid never mounts. Rendering it only after
// the client has mounted sidesteps SSR for this component entirely.
const mounted = ref(false);
onMounted(() => (mounted.value = true));

const selectedEvent = ref<
    | (CalendarEvent['extendedProps'] & {
          title: string;
          start: string;
          end: string;
      })
    | null
>(null);

function closeDetails() {
    selectedEvent.value = null;
}

function timeRange(startIso: string, endIso: string): string {
    const start = new Date(startIso);
    const end = new Date(endIso);
    const dateFormat: Intl.DateTimeFormatOptions = {
        weekday: 'short',
        month: 'short',
        day: 'numeric',
    };
    const timeFormat: Intl.DateTimeFormatOptions = {
        hour: 'numeric',
        minute: '2-digit',
    };

    return `${start.toLocaleDateString(undefined, dateFormat)} · ${start.toLocaleTimeString(undefined, timeFormat)}–${end.toLocaleTimeString(undefined, timeFormat)}`;
}

function attendance(event: {
    goingCount: number;
    capacity: number | null;
}): string {
    return event.capacity === null
        ? `${event.goingCount} going`
        : `${event.goingCount} of ${event.capacity} going`;
}

const calendarOptions: CalendarOptions = {
    plugins: [classicThemePlugin, dayGridPlugin, timeGridPlugin],
    initialView: 'dayGridMonth',
    headerToolbar: {
        left: 'prev,next today',
        center: 'title',
        right: 'dayGridMonth,timeGridWeek,timeGridDay',
    },
    height: 'auto',
    events(
        info: EventSourceFuncInfo,
        successCallback: (events: CalendarEvent[]) => void,
        failureCallback: (error: Error) => void,
    ) {
        fetch(
            eventsRoute.url({
                query: { start: info.startStr, end: info.endStr },
            }),
        )
            .then((response) => response.json())
            .then((data: CalendarEvent[]) => successCallback(data))
            .catch(failureCallback);
    },
    eventClick(info) {
        const props = info.event
            .extendedProps as CalendarEvent['extendedProps'];

        selectedEvent.value = {
            ...props,
            title: info.event.title,
            start: info.event.startStr,
            end: info.event.endStr,
        };
    },
};
</script>

<template>
    <Head title="Calendar" />

    <AppLayout>
        <div class="mx-auto max-w-5xl p-4">
            <h1 class="mb-4 text-xl font-semibold text-white">Calendar</h1>

            <div
                class="eventure-calendar rounded-xl border border-neutral-800 bg-neutral-900 p-4"
                data-color-scheme="dark"
            >
                <FullCalendar v-if="mounted" :options="calendarOptions" />
                <div
                    v-else
                    class="h-[600px] animate-pulse rounded-lg bg-neutral-800"
                />
            </div>
        </div>

        <Teleport to="body">
            <div
                v-if="selectedEvent"
                class="fixed inset-0 z-20 flex items-center justify-center bg-black/60 p-4"
                @click.self="closeDetails"
            >
                <div
                    class="w-full max-w-md rounded-xl border border-neutral-800 bg-neutral-900 p-6"
                >
                    <h2 class="mb-2 text-base font-medium text-white">
                        {{ selectedEvent.title }}
                    </h2>
                    <p class="mb-1 text-sm text-neutral-300">
                        {{ timeRange(selectedEvent.start, selectedEvent.end) }}
                    </p>
                    <p class="mb-1 text-sm text-neutral-300">
                        {{ selectedEvent.location }}
                    </p>
                    <p class="text-sm text-neutral-500">
                        {{ selectedEvent.hostName }} ·
                        {{ attendance(selectedEvent) }}
                        <template v-if="selectedEvent.role === 'waitlisted'">
                            · Waitlist #{{ selectedEvent.waitlistPosition }}
                        </template>
                    </p>

                    <div class="mt-4 flex justify-end">
                        <button
                            type="button"
                            class="rounded-md border border-neutral-700 px-4 py-2 text-sm font-medium text-neutral-300 transition-colors hover:bg-neutral-800"
                            @click="closeDetails"
                        >
                            Close
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>
    </AppLayout>
</template>

<style>
/*
 * FullCalendar v7's "classic" theme already ships a dark palette
 * (activated by [data-color-scheme=dark], set on .eventure-calendar
 * below) - these overrides just swap its default blue/slate accents
 * for this app's brand teal and neutral palette.
 */
.eventure-calendar {
    --fc-classic-background: transparent;
    --fc-classic-foreground: var(--color-neutral-200);
    --fc-classic-faint-foreground: var(--color-neutral-500);
    --fc-classic-muted-foreground: var(--color-neutral-400);
    --fc-classic-border: var(--color-neutral-800);
    --fc-classic-strong-border: var(--color-neutral-700);
    --fc-classic-primary: var(--color-brand);
    --fc-classic-primary-foreground: #ffffff;
    --fc-classic-button: var(--color-neutral-800);
    --fc-classic-button-border: var(--color-neutral-700);
    --fc-classic-button-foreground: var(--color-neutral-200);
    --fc-classic-button-strong: var(--color-brand);
    --fc-classic-button-strong-border: var(--color-brand);
    --fc-classic-today: color-mix(in srgb, var(--color-brand) 15%, transparent);
}

.eventure-calendar .fc-role-hosting {
    background-color: var(--color-blue-600);
    border-color: var(--color-blue-600);
}

.eventure-calendar .fc-role-going {
    background-color: var(--color-emerald-700);
    border-color: var(--color-emerald-700);
}

.eventure-calendar .fc-role-waitlisted {
    background-color: var(--color-amber-700);
    border-color: var(--color-amber-700);
}

.eventure-calendar .fc-role-invited {
    background-color: var(--color-neutral-700);
    border-color: var(--color-neutral-700);
    opacity: 0.55;
}
</style>
