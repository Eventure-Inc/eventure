<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import { events as eventsRoute } from '@/routes/calendar';
import { show as showEvent } from '@/routes/events';
import type { CalendarEvent } from '@/types';
import FullCalendar from '@fullcalendar/vue3';
import dayGridPlugin from '@fullcalendar/vue3/daygrid';
import timeGridPlugin from '@fullcalendar/vue3/timegrid';
import classicThemePlugin from '@fullcalendar/vue3/themes/classic';
import '@fullcalendar/vue3/skeleton.css';
import '@fullcalendar/vue3/themes/classic/theme.css';
import '@fullcalendar/vue3/themes/classic/palette.css';
import { Head, Link } from '@inertiajs/vue3';
import { onMounted, onUnmounted, ref, useTemplateRef } from 'vue';
import type { CalendarOptions, EventSourceFuncInfo } from '@fullcalendar/vue3';

const props = defineProps<{ feedUrl: string }>();

// FullCalendar mounts its grid via Preact, independently of Vue's own
// vdom. Inertia SSRs every page in dev, and Preact can't render that
// structure server-side, so hydrating straight into SSR output causes
// a node mismatch and the grid never mounts. Rendering it only after
// the client has mounted sidesteps SSR for this component entirely.
const mounted = ref(false);
onMounted(() => (mounted.value = true));
const calendar = useTemplateRef<InstanceType<typeof FullCalendar>>('calendar');

/**
 * Pick up invitations and RSVP changes without a page refresh. The
 * calendar loads its own events from the JSON endpoint rather than from
 * Inertia props, so this asks FullCalendar to refetch instead of using
 * usePoll. Skipped while the tab is in the background. Stand-in until
 * these are pushed over Reverb.
 */
const refreshTimer = setInterval(() => {
    if (document.visibilityState === 'visible') {
        calendar.value?.getApi().refetchEvents();
    }
}, 60_000);

onUnmounted(() => clearInterval(refreshTimer));

const exporting = ref(false);
const copied = ref(false);

async function copyFeedUrl() {
    try {
        await navigator.clipboard.writeText(props.feedUrl);
        copied.value = true;
        setTimeout(() => (copied.value = false), 2000);
    } catch {
        // Clipboard access can be denied; the link is still shown in the input.
    }
}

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

const dateFormat: Intl.DateTimeFormatOptions = {
    weekday: 'short',
    month: 'short',
    day: 'numeric',
};
const timeFormat: Intl.DateTimeFormatOptions = {
    hour: 'numeric',
    minute: '2-digit',
};

function formatDate(iso: string): string {
    return new Date(iso).toLocaleDateString(undefined, dateFormat);
}

function shortTime(iso: string): string {
    return new Date(iso).toLocaleTimeString(undefined, timeFormat);
}

function timeRange(startIso: string, endIso: string): string {
    return `${formatDate(startIso)} · ${shortTime(startIso)}–${shortTime(endIso)}`;
}

/** How many calendar days later the event ends than it starts, in the viewer's local timezone (0 for a same-day event). */
function dayOffset(startIso: string, endIso: string): number {
    const start = new Date(startIso);
    const end = new Date(endIso);
    const startMidnight = new Date(
        start.getFullYear(),
        start.getMonth(),
        start.getDate(),
    );
    const endMidnight = new Date(
        end.getFullYear(),
        end.getMonth(),
        end.getDate(),
    );

    return Math.round(
        (endMidnight.getTime() - startMidnight.getTime()) / 86400000,
    );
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
            <div class="mb-4 flex items-center justify-between">
                <h1 class="text-xl font-semibold text-white">Calendar</h1>
                <button
                    type="button"
                    class="rounded-md border border-neutral-700 px-2.5 py-1.5 text-xs text-white hover:border-neutral-500"
                    @click="exporting = true"
                >
                    Calendar Export
                </button>
            </div>

            <div
                class="eventure-calendar rounded-xl border border-neutral-800 bg-neutral-900 p-4"
                data-color-scheme="dark"
            >
                <FullCalendar
                    v-if="mounted"
                    ref="calendar"
                    :options="calendarOptions"
                />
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
                    <p
                        class="mb-1 flex flex-wrap items-center gap-1.5 text-sm text-neutral-300"
                    >
                        {{ timeRange(selectedEvent.start, selectedEvent.end) }}
                        <span
                            v-if="
                                dayOffset(
                                    selectedEvent.start,
                                    selectedEvent.end,
                                ) > 0
                            "
                            class="rounded-full bg-emerald-400/15 px-1.5 py-0.5 text-xs font-semibold text-emerald-300"
                            :title="formatDate(selectedEvent.end)"
                            >+{{
                                dayOffset(
                                    selectedEvent.start,
                                    selectedEvent.end,
                                )
                            }}</span
                        >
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

                    <div class="mt-4 flex justify-end gap-3">
                        <button
                            type="button"
                            class="rounded-md border border-neutral-700 px-4 py-2 text-sm font-medium text-neutral-300 transition-colors hover:bg-neutral-800"
                            @click="closeDetails"
                        >
                            Close
                        </button>
                        <Link
                            :href="showEvent(selectedEvent.eventId)"
                            class="rounded-md bg-brand px-4 py-2 text-sm font-medium text-white transition-colors hover:bg-brand-hover"
                        >
                            View event
                        </Link>
                    </div>
                </div>
            </div>
        </Teleport>

        <Teleport to="body">
            <div
                v-if="exporting"
                class="fixed inset-0 z-20 flex items-center justify-center bg-black/60 p-4"
                @click.self="exporting = false"
            >
                <div
                    class="w-full max-w-lg rounded-xl border border-neutral-800 bg-neutral-900 p-6"
                >
                    <h2 class="mb-2 text-base font-medium text-white">
                        Calendar export
                    </h2>
                    <p class="mb-4 text-sm text-neutral-400">
                        Subscribe to this link from another calendar app to see
                        your Eventure schedule there too. It updates
                        automatically as your RSVPs change, though most apps
                        only check for updates every 12&ndash;24 hours.
                    </p>

                    <div class="flex items-center justify-between gap-3">
                        <span class="truncate text-sm text-neutral-300">{{
                            feedUrl
                        }}</span>
                        <button
                            type="button"
                            class="shrink-0 text-sm font-medium text-blue-400 hover:text-blue-300"
                            @click="copyFeedUrl"
                        >
                            {{ copied ? 'Copied!' : 'Copy link' }}
                        </button>
                    </div>

                    <div
                        class="mt-4 space-y-2 border-t border-neutral-800 pt-4"
                    >
                        <details
                            class="group rounded-md border border-neutral-800 px-3 py-2"
                        >
                            <summary
                                class="cursor-pointer text-sm font-medium text-neutral-200"
                            >
                                Setup instructions for Google Calendar
                            </summary>
                            <ol
                                class="mt-2 list-decimal space-y-1 pl-5 text-sm text-neutral-400"
                            >
                                <li>
                                    Open
                                    <span class="text-neutral-300"
                                        >calendar.google.com</span
                                    >
                                    in a browser (subscribing isn't supported
                                    from the mobile app).
                                </li>
                                <li>
                                    Next to "Other calendars," click the
                                    <span class="text-neutral-300">+</span>.
                                </li>
                                <li>
                                    Choose
                                    <span class="text-neutral-300"
                                        >From URL</span
                                    >.
                                </li>
                                <li>Paste the link above.</li>
                                <li>
                                    Click
                                    <span class="text-neutral-300"
                                        >Add calendar</span
                                    >.
                                </li>
                            </ol>
                        </details>

                        <details
                            class="group rounded-md border border-neutral-800 px-3 py-2"
                        >
                            <summary
                                class="cursor-pointer text-sm font-medium text-neutral-200"
                            >
                                Setup instructions for Microsoft 365 / Outlook
                            </summary>
                            <ol
                                class="mt-2 list-decimal space-y-1 pl-5 text-sm text-neutral-400"
                            >
                                <li>
                                    Sign in at outlook.com or Microsoft 365.
                                </li>
                                <li>
                                    In Calendar view, click
                                    <span class="text-neutral-300"
                                        >Add calendar</span
                                    >.
                                </li>
                                <li>
                                    Choose
                                    <span class="text-neutral-300"
                                        >Subscribe from web</span
                                    >.
                                </li>
                                <li>Paste the link above.</li>
                                <li>Give it a name, then click Import.</li>
                            </ol>
                        </details>

                        <details
                            class="group rounded-md border border-neutral-800 px-3 py-2"
                        >
                            <summary
                                class="cursor-pointer text-sm font-medium text-neutral-200"
                            >
                                Setup instructions for Apple Calendar
                            </summary>
                            <div
                                class="mt-2 space-y-2 text-sm text-neutral-400"
                            >
                                <p class="text-neutral-300">On a Mac:</p>
                                <ol class="list-decimal space-y-1 pl-5">
                                    <li>
                                        In Calendar, choose
                                        <span class="text-neutral-300"
                                            >File &rsaquo; New Calendar
                                            Subscription</span
                                        >.
                                    </li>
                                    <li>
                                        Paste the link above and click
                                        Subscribe.
                                    </li>
                                    <li>
                                        Set the location to
                                        <span class="text-neutral-300"
                                            >iCloud</span
                                        >
                                        to also see it on your iPhone and iPad
                                        automatically.
                                    </li>
                                </ol>
                                <p class="text-neutral-300">
                                    On iPhone or iPad:
                                </p>
                                <ol class="list-decimal space-y-1 pl-5">
                                    <li>
                                        Open
                                        <span class="text-neutral-300"
                                            >Settings &rsaquo; Apps &rsaquo;
                                            Calendar &rsaquo; Calendar
                                            Accounts</span
                                        >.
                                    </li>
                                    <li>
                                        Tap
                                        <span class="text-neutral-300"
                                            >Add Account &rsaquo; Other &rsaquo;
                                            Add Subscribed Calendar</span
                                        >.
                                    </li>
                                    <li>
                                        Paste the link above into the Server
                                        field and tap Next, then Save.
                                    </li>
                                </ol>
                            </div>
                        </details>
                    </div>

                    <div class="mt-4 flex justify-end">
                        <button
                            type="button"
                            class="rounded-md border border-neutral-700 px-4 py-2 text-sm font-medium text-neutral-300 transition-colors hover:bg-neutral-800"
                            @click="exporting = false"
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
