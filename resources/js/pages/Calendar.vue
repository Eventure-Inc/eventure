<script setup lang="ts">
import SegmentedControl from '@/components/SegmentedControl.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { eventBadges } from '@/lib/eventBadges';
import { events as eventsRoute } from '@/routes/calendar';
import { show as showEvent } from '@/routes/events';
import type { CalendarEvent, CalendarEventRole } from '@/types';
import FullCalendar from '@fullcalendar/vue3';
import dayGridPlugin from '@fullcalendar/vue3/daygrid';
import timeGridPlugin from '@fullcalendar/vue3/timegrid';
import classicThemePlugin from '@fullcalendar/vue3/themes/classic';
import '@fullcalendar/vue3/skeleton.css';
import '@fullcalendar/vue3/themes/classic/theme.css';
import '@fullcalendar/vue3/themes/classic/palette.css';
import { Head, Link } from '@inertiajs/vue3';
import {
    computed,
    nextTick,
    onMounted,
    onUnmounted,
    ref,
    useTemplateRef,
} from 'vue';
import type {
    CalendarOptions,
    DatesSetInfo,
    EventApi,
    EventSourceFuncInfo,
} from '@fullcalendar/vue3';

const props = defineProps<{ feedUrl: string }>();

// FullCalendar mounts its grid via Preact, independently of Vue's own
// vdom. Inertia SSRs every page in dev, and Preact can't render that
// structure server-side, so hydrating straight into SSR output causes
// a node mismatch and the grid never mounts. Rendering it only after
// the client has mounted sidesteps SSR for this component entirely.
const mounted = ref(false);
const calendar = useTemplateRef<InstanceType<typeof FullCalendar>>('calendar');

/**
 * On desktop the grid fills the window below the sticky header, so it
 * grows with big monitors instead of sitting in a fixed-size box. Phones
 * keep the grid's natural height, with the agenda list underneath.
 */
function fittedSize(): {
    height: number | 'auto';
    dayMaxEvents: number | true;
} {
    if (window.innerWidth < 768) {
        return { height: 'auto', dayMaxEvents: 3 };
    }

    return {
        height: Math.round(
            Math.min(Math.max(window.innerHeight - 150, 600), 1300),
        ),
        dayMaxEvents: true,
    };
}

function fitCalendar() {
    const api = calendar.value?.getApi();

    if (!api) {
        return;
    }

    const { height, dayMaxEvents } = fittedSize();
    api.setOption('height', height);
    api.setOption('dayMaxEvents', dayMaxEvents);
}

let resizeFrame = 0;

function onResize() {
    cancelAnimationFrame(resizeFrame);
    resizeFrame = requestAnimationFrame(fitCalendar);
}

onMounted(async () => {
    mounted.value = true;
    await nextTick();
    fitCalendar();
    window.addEventListener('resize', onResize);
});

onUnmounted(() => {
    window.removeEventListener('resize', onResize);
    cancelAnimationFrame(resizeFrame);
});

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

/* The custom toolbar, driving FullCalendar through its API. */
type ViewType = 'dayGridMonth' | 'timeGridWeek' | 'timeGridDay';

const viewTitle = ref('');
const viewType = ref<ViewType>('dayGridMonth');
const viewRange = ref<{ start: Date; end: Date } | null>(null);

const viewOptions: { value: ViewType; label: string }[] = [
    { value: 'dayGridMonth', label: 'Month' },
    { value: 'timeGridWeek', label: 'Week' },
    { value: 'timeGridDay', label: 'Day' },
];

const selectedView = computed({
    get: () => viewType.value,
    set: (type: ViewType) => calendar.value?.getApi().changeView(type),
});

function goPrevious() {
    calendar.value?.getApi().prev();
}

function goNext() {
    calendar.value?.getApi().next();
}

function goToday() {
    calendar.value?.getApi().today();
}

const legend: { role: CalendarEventRole; dot: string }[] = [
    { role: 'hosting', dot: 'bg-sky-400' },
    { role: 'going', dot: 'bg-emerald-400' },
    { role: 'waitlisted', dot: 'bg-amber-400' },
    { role: 'invited', dot: 'bg-neutral-500' },
];

/* Event details, for the preview dialog and the agenda list. */
type SelectedEvent = CalendarEvent['extendedProps'] & {
    title: string;
    start: string;
    end: string;
};

type AgendaItem = SelectedEvent & { key: string; startDate: Date };

function toSelectedEvent(event: EventApi): SelectedEvent {
    return {
        ...(event.extendedProps as CalendarEvent['extendedProps']),
        title: event.title,
        start: event.startStr,
        end: event.endStr,
    };
}

const loadedEvents = ref<AgendaItem[]>([]);

/** Loaded events that fall in the visible month, week, or day, soonest first. */
const agenda = computed(() => {
    const range = viewRange.value;

    if (!range) {
        return [];
    }

    return loadedEvents.value
        .filter(
            (item) =>
                item.startDate < range.end &&
                new Date(item.end || item.start) >= range.start,
        )
        .sort((a, b) => a.startDate.getTime() - b.startDate.getTime());
});

const selectedEvent = ref<SelectedEvent | null>(null);

function closeDetails() {
    selectedEvent.value = null;
}

const exporting = ref(false);
const copied = ref(false);

async function copyFeedUrl() {
    try {
        await navigator.clipboard.writeText(props.feedUrl);
        copied.value = true;
        setTimeout(() => (copied.value = false), 2000);
    } catch {
        // Clipboard access can be denied; the link is still shown in the dialog.
    }
}

function closeOnEscape(event: KeyboardEvent) {
    if (event.key === 'Escape') {
        selectedEvent.value = null;
        exporting.value = false;
    }
}

onMounted(() => document.addEventListener('keydown', closeOnEscape));
onUnmounted(() => document.removeEventListener('keydown', closeOnEscape));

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

function dayTile(date: Date): { month: string; day: number } {
    return {
        month: date.toLocaleDateString(undefined, { month: 'short' }),
        day: date.getDate(),
    };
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
    headerToolbar: false,
    height: 'auto',
    eventDisplay: 'block',
    dayMaxEvents: 3,
    expandRows: true,
    nowIndicator: true,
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
    datesSet(info: DatesSetInfo) {
        viewTitle.value = info.view.title;
        viewType.value = info.view.type as ViewType;
        viewRange.value = {
            start: info.view.currentStart,
            end: info.view.currentEnd,
        };
    },
    eventsSet(events: EventApi[]) {
        loadedEvents.value = events
            .filter((event) => event.start !== null)
            .map((event) => ({
                ...toSelectedEvent(event),
                key: event.id,
                startDate: event.start as Date,
            }));
    },
    eventClick(info) {
        selectedEvent.value = toSelectedEvent(info.event);
    },
};
</script>

<template>
    <Head title="Calendar" />

    <AppLayout>
        <div class="shell pt-8 sm:pt-12">
            <header
                class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between"
            >
                <div>
                    <p class="eyebrow">Your schedule</p>
                    <h1
                        class="mt-1.5 min-h-10 text-3xl font-bold tracking-tight text-white sm:min-h-11 sm:text-4xl"
                        aria-live="polite"
                    >
                        {{ viewTitle || 'Calendar' }}
                    </h1>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <div
                        class="flex items-center gap-1 rounded-full bg-white/[0.04] p-1 ring-1 ring-white/10"
                    >
                        <button
                            type="button"
                            class="flex size-8 items-center justify-center rounded-full text-neutral-300 transition-colors hover:bg-white/10 hover:text-white"
                            aria-label="Previous"
                            @click="goPrevious"
                        >
                            <i class="ti ti-chevron-left" aria-hidden="true" />
                        </button>
                        <button
                            type="button"
                            class="rounded-full px-3 py-1 text-sm font-medium text-neutral-200 transition-colors hover:bg-white/10 hover:text-white"
                            @click="goToday"
                        >
                            Today
                        </button>
                        <button
                            type="button"
                            class="flex size-8 items-center justify-center rounded-full text-neutral-300 transition-colors hover:bg-white/10 hover:text-white"
                            aria-label="Next"
                            @click="goNext"
                        >
                            <i class="ti ti-chevron-right" aria-hidden="true" />
                        </button>
                    </div>

                    <SegmentedControl
                        v-model="selectedView"
                        :options="viewOptions"
                        label="Calendar view"
                    />

                    <button
                        type="button"
                        class="btn rounded-full btn-secondary"
                        @click="exporting = true"
                    >
                        <i class="ti ti-calendar-share" aria-hidden="true" />
                        Subscribe
                    </button>
                </div>
            </header>

            <ul
                class="mt-5 flex flex-wrap gap-x-5 gap-y-2 text-xs text-neutral-400"
                aria-label="Legend"
            >
                <li
                    v-for="item in legend"
                    :key="item.role"
                    class="flex items-center gap-1.5"
                >
                    <span
                        class="size-2.5 rounded-full"
                        :class="[
                            item.dot,
                            item.role === 'invited' ? 'opacity-60' : '',
                        ]"
                        aria-hidden="true"
                    />
                    {{ eventBadges[item.role].label }}
                    <span
                        v-if="item.role === 'invited'"
                        class="text-neutral-600"
                        >(not answered yet)</span
                    >
                </li>
            </ul>

            <div
                class="mt-5 grid grid-cols-1 gap-6 lg:grid-cols-[minmax(0,1fr)_20rem] xl:gap-8 2xl:grid-cols-[minmax(0,1fr)_22rem]"
            >
                <div
                    class="eventure-calendar overflow-hidden surface p-2 sm:p-4"
                    data-color-scheme="dark"
                >
                    <FullCalendar
                        v-if="mounted"
                        ref="calendar"
                        :options="calendarOptions"
                    />
                    <div
                        v-else
                        class="h-[600px] animate-pulse rounded-2xl bg-white/[0.04]"
                    />
                </div>

                <aside
                    class="lg:sticky lg:top-24 lg:self-start"
                    aria-labelledby="agenda-heading"
                >
                    <h2
                        id="agenda-heading"
                        class="mb-3 flex items-center gap-2 px-1 text-xs font-semibold tracking-wider text-neutral-500 uppercase"
                    >
                        In this view
                        <span
                            class="rounded-full bg-white/5 px-1.5 text-neutral-400 tabular-nums"
                            >{{ agenda.length }}</span
                        >
                    </h2>

                    <div
                        v-if="agenda.length === 0"
                        class="flex items-center gap-3 surface p-4 text-sm text-neutral-400"
                    >
                        <i
                            class="ti ti-calendar-smile text-2xl text-emerald-300/70"
                            aria-hidden="true"
                        />
                        Nothing scheduled here.
                    </div>

                    <ul v-else class="space-y-2">
                        <li v-for="item in agenda" :key="item.key">
                            <button
                                type="button"
                                class="group/agenda flex w-full items-center gap-3 rounded-2xl bg-white/[0.03] p-2.5 text-left ring-1 ring-white/[0.08] transition hover:-translate-y-px hover:bg-white/[0.06] hover:ring-white/15 focus-visible:outline-2 focus-visible:outline-emerald-300"
                                :class="{
                                    'opacity-60 hover:opacity-100':
                                        item.role === 'invited',
                                }"
                                @click="selectedEvent = item"
                            >
                                <span
                                    class="flex size-12 shrink-0 flex-col items-center justify-center rounded-xl bg-black/40 ring-1 ring-white/10"
                                    aria-hidden="true"
                                >
                                    <span
                                        class="text-[10px] font-semibold tracking-widest text-emerald-300 uppercase"
                                        >{{
                                            dayTile(item.startDate).month
                                        }}</span
                                    >
                                    <span
                                        class="text-lg leading-5 font-bold text-white tabular-nums"
                                        >{{ dayTile(item.startDate).day }}</span
                                    >
                                </span>
                                <span class="min-w-0 flex-1">
                                    <span
                                        class="block truncate text-sm font-semibold text-white"
                                        >{{ item.title }}</span
                                    >
                                    <span
                                        class="block truncate text-xs text-neutral-500"
                                        >{{ shortTime(item.start) }} ·
                                        {{ item.location }}</span
                                    >
                                </span>
                                <span
                                    class="size-2 shrink-0 rounded-full"
                                    :class="
                                        legend.find((l) => l.role === item.role)
                                            ?.dot
                                    "
                                    :title="eventBadges[item.role].label"
                                />
                            </button>
                        </li>
                    </ul>
                </aside>
            </div>
        </div>

        <Teleport to="body">
            <Transition
                enter-active-class="transition duration-200 ease-out"
                enter-from-class="opacity-0"
                leave-active-class="transition duration-150 ease-in"
                leave-to-class="opacity-0"
            >
                <div
                    v-if="selectedEvent"
                    class="fixed inset-0 z-30 flex items-end justify-center bg-black/70 p-3 backdrop-blur-sm sm:items-center sm:p-4"
                    @click.self="closeDetails"
                >
                    <div
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="calendar-event-title"
                        class="relative w-full max-w-md animate-rise overflow-hidden rounded-3xl bg-graphite-900 shadow-2xl ring-1 shadow-black/60 ring-white/10"
                    >
                        <div
                            class="pointer-events-none absolute -top-24 -right-16 size-56 rounded-full bg-emerald-500/15 blur-3xl"
                            aria-hidden="true"
                        />
                        <button
                            type="button"
                            class="absolute top-4 right-4 z-10 flex size-9 items-center justify-center rounded-full text-neutral-400 transition-colors hover:bg-white/5 hover:text-white"
                            aria-label="Close"
                            @click="closeDetails"
                        >
                            <i class="ti ti-x text-xl" aria-hidden="true" />
                        </button>

                        <div class="relative p-6">
                            <span
                                class="inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-xs font-semibold"
                                :class="eventBadges[selectedEvent.role].classes"
                            >
                                <i
                                    :class="[
                                        'ti',
                                        `ti-${eventBadges[selectedEvent.role].icon}`,
                                    ]"
                                    aria-hidden="true"
                                />
                                {{ eventBadges[selectedEvent.role].label }}
                                <template
                                    v-if="selectedEvent.role === 'waitlisted'"
                                >
                                    · #{{ selectedEvent.waitlistPosition }}
                                </template>
                            </span>
                            <h2
                                id="calendar-event-title"
                                class="mt-3 pr-8 text-2xl font-bold tracking-tight text-white"
                            >
                                {{ selectedEvent.title }}
                            </h2>

                            <dl class="mt-4 space-y-2.5 text-sm">
                                <div class="flex items-start gap-3">
                                    <dt class="sr-only">When</dt>
                                    <i
                                        class="ti ti-clock mt-0.5 text-base text-neutral-500"
                                        aria-hidden="true"
                                    />
                                    <dd
                                        class="flex flex-wrap items-center gap-1.5 text-neutral-200"
                                    >
                                        {{
                                            timeRange(
                                                selectedEvent.start,
                                                selectedEvent.end,
                                            )
                                        }}
                                        <span
                                            v-if="
                                                dayOffset(
                                                    selectedEvent.start,
                                                    selectedEvent.end,
                                                ) > 0
                                            "
                                            class="rounded-full bg-emerald-400/15 px-1.5 py-0.5 text-xs font-semibold text-emerald-300"
                                            :title="
                                                formatDate(selectedEvent.end)
                                            "
                                            >+{{
                                                dayOffset(
                                                    selectedEvent.start,
                                                    selectedEvent.end,
                                                )
                                            }}</span
                                        >
                                    </dd>
                                </div>
                                <div class="flex items-start gap-3">
                                    <dt class="sr-only">Where</dt>
                                    <i
                                        class="ti ti-map-pin mt-0.5 text-base text-neutral-500"
                                        aria-hidden="true"
                                    />
                                    <dd class="text-neutral-200">
                                        {{ selectedEvent.location }}
                                    </dd>
                                </div>
                                <div class="flex items-start gap-3">
                                    <dt class="sr-only">Host and attendance</dt>
                                    <i
                                        class="ti ti-users mt-0.5 text-base text-neutral-500"
                                        aria-hidden="true"
                                    />
                                    <dd class="text-neutral-400">
                                        Hosted by {{ selectedEvent.hostName }} ·
                                        {{ attendance(selectedEvent) }}
                                    </dd>
                                </div>
                            </dl>

                            <div
                                class="mt-6 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end"
                            >
                                <button
                                    type="button"
                                    class="btn btn-secondary"
                                    @click="closeDetails"
                                >
                                    Close
                                </button>
                                <Link
                                    :href="showEvent(selectedEvent.eventId)"
                                    class="btn btn-primary"
                                >
                                    View event
                                    <i
                                        class="ti ti-arrow-right"
                                        aria-hidden="true"
                                    />
                                </Link>
                            </div>
                        </div>
                    </div>
                </div>
            </Transition>
        </Teleport>

        <Teleport to="body">
            <Transition
                enter-active-class="transition duration-200 ease-out"
                enter-from-class="opacity-0"
                leave-active-class="transition duration-150 ease-in"
                leave-to-class="opacity-0"
            >
                <div
                    v-if="exporting"
                    class="fixed inset-0 z-30 flex items-end justify-center overflow-y-auto bg-black/70 p-3 backdrop-blur-sm sm:items-center sm:p-4"
                    @click.self="exporting = false"
                >
                    <div
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="calendar-export-title"
                        class="my-4 w-full max-w-lg animate-rise rounded-3xl bg-graphite-900 p-6 shadow-2xl ring-1 shadow-black/60 ring-white/10"
                    >
                        <div class="flex items-start gap-4">
                            <span
                                class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-emerald-300 to-teal-600 text-neutral-950"
                                aria-hidden="true"
                            >
                                <i class="ti ti-calendar-share text-xl" />
                            </span>
                            <div>
                                <h2
                                    id="calendar-export-title"
                                    class="text-lg font-semibold text-white"
                                >
                                    Subscribe in another calendar
                                </h2>
                                <p class="mt-1 text-sm text-neutral-400">
                                    Add this link to Google, Outlook, or Apple
                                    Calendar to see your Eventure schedule there
                                    too. It updates as your RSVPs change, though
                                    most apps only check every 12&ndash;24
                                    hours.
                                </p>
                            </div>
                        </div>

                        <button
                            type="button"
                            class="group/link mt-5 flex w-full items-center gap-2 rounded-xl bg-black/35 px-3.5 py-2.5 text-left ring-1 ring-white/10 transition hover:ring-emerald-300/40"
                            @click="copyFeedUrl"
                        >
                            <i
                                class="ti ti-link text-neutral-500"
                                aria-hidden="true"
                            />
                            <span
                                class="min-w-0 flex-1 truncate font-mono text-xs text-neutral-200"
                                >{{ feedUrl }}</span
                            >
                            <span
                                class="inline-flex shrink-0 items-center gap-1 text-xs font-semibold"
                                :class="
                                    copied
                                        ? 'text-emerald-300'
                                        : 'text-neutral-400 group-hover/link:text-white'
                                "
                                aria-live="polite"
                            >
                                <i
                                    :class="[
                                        'ti',
                                        copied ? 'ti-check' : 'ti-copy',
                                    ]"
                                    aria-hidden="true"
                                />
                                {{ copied ? 'Copied' : 'Copy link' }}
                            </span>
                        </button>

                        <div class="mt-5 space-y-2">
                            <details
                                class="group rounded-2xl bg-white/[0.03] px-4 py-3 ring-1 ring-white/[0.08] open:bg-white/[0.05]"
                            >
                                <summary
                                    class="flex cursor-pointer list-none items-center justify-between text-sm font-medium text-neutral-200"
                                >
                                    Google Calendar
                                    <i
                                        class="ti ti-chevron-down text-neutral-500 transition-transform group-open:rotate-180"
                                        aria-hidden="true"
                                    />
                                </summary>
                                <ol
                                    class="mt-2 list-decimal space-y-1 pl-5 text-sm text-neutral-400"
                                >
                                    <li>
                                        Open
                                        <span class="text-neutral-300"
                                            >calendar.google.com</span
                                        >
                                        in a browser (subscribing isn't
                                        supported from the mobile app).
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
                                class="group rounded-2xl bg-white/[0.03] px-4 py-3 ring-1 ring-white/[0.08] open:bg-white/[0.05]"
                            >
                                <summary
                                    class="flex cursor-pointer list-none items-center justify-between text-sm font-medium text-neutral-200"
                                >
                                    Microsoft 365 / Outlook
                                    <i
                                        class="ti ti-chevron-down text-neutral-500 transition-transform group-open:rotate-180"
                                        aria-hidden="true"
                                    />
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
                                class="group rounded-2xl bg-white/[0.03] px-4 py-3 ring-1 ring-white/[0.08] open:bg-white/[0.05]"
                            >
                                <summary
                                    class="flex cursor-pointer list-none items-center justify-between text-sm font-medium text-neutral-200"
                                >
                                    Apple Calendar
                                    <i
                                        class="ti ti-chevron-down text-neutral-500 transition-transform group-open:rotate-180"
                                        aria-hidden="true"
                                    />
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
                                            to also see it on your iPhone and
                                            iPad automatically.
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
                                                >Add Account &rsaquo; Other
                                                &rsaquo; Add Subscribed
                                                Calendar</span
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

                        <div class="mt-6 flex justify-end">
                            <button
                                type="button"
                                class="btn btn-secondary"
                                @click="exporting = false"
                            >
                                Done
                            </button>
                        </div>
                    </div>
                </div>
            </Transition>
        </Teleport>
    </AppLayout>
</template>

<style>
/*
 * FullCalendar v7's "classic" theme already ships a dark palette
 * (activated by [data-color-scheme=dark], set on .eventure-calendar
 * above). These overrides blend it into the app's surfaces and swap
 * its accents for the app's emerald.
 */
.eventure-calendar {
    --fc-classic-background: transparent;
    --fc-classic-foreground: var(--color-neutral-200);
    --fc-classic-faint-foreground: var(--color-neutral-600);
    --fc-classic-muted-foreground: var(--color-neutral-500);
    --fc-classic-border: rgb(255 255 255 / 0.06);
    --fc-classic-strong-border: rgb(255 255 255 / 0.1);
    --fc-classic-primary: var(--color-emerald-400);
    --fc-classic-primary-foreground: var(--color-neutral-950);
    --fc-classic-now: var(--color-rose-400);
    --fc-classic-highlight: rgb(52 211 153 / 0.08);
    --fc-classic-today: rgb(52 211 153 / 0.08);
    --fc-classic-ring-color: var(--color-emerald-300);
}

/* Text scales a little with the screen, so big monitors aren't squinty. */
.eventure-calendar {
    font-size: clamp(13px, 0.3vw + 9px, 15px);
}

.eventure-calendar [class*='fc-role-'] {
    border-radius: 0.5rem;
    border-width: 0 0 0 3px;
    padding: 2px 5px;
    font-size: 0.85em;
    font-weight: 600;
    transition:
        filter 150ms ease,
        transform 150ms ease;
}

.eventure-calendar [class*='fc-role-']:hover {
    filter: brightness(1.15);
    transform: translateY(-1px);
}

.eventure-calendar [class*='fc-role-'],
.eventure-calendar [class*='fc-role-'] * {
    color: inherit;
}

.eventure-calendar .fc-role-hosting {
    background-color: rgb(56 189 248 / 0.18);
    border-color: var(--color-sky-400);
    color: var(--color-sky-100);
}

.eventure-calendar .fc-role-going {
    background-color: rgb(52 211 153 / 0.18);
    border-color: var(--color-emerald-400);
    color: var(--color-emerald-100);
}

.eventure-calendar .fc-role-waitlisted {
    background-color: rgb(251 191 36 / 0.16);
    border-color: var(--color-amber-400);
    color: var(--color-amber-100);
}

.eventure-calendar .fc-role-invited {
    background-color: rgb(255 255 255 / 0.06);
    border-color: var(--color-neutral-500);
    color: var(--color-neutral-300);
    opacity: 0.6;
}
</style>
