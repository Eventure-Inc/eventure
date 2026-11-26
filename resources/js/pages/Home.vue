<script setup lang="ts">
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import CreateEventButton from '@/components/CreateEventButton.vue';
import CreateEventModal from '@/components/CreateEventModal.vue';
import EmptyState from '@/components/EmptyState.vue';
import EventCard from '@/components/EventCard.vue';
import SegmentedControl from '@/components/SegmentedControl.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { eventBadges } from '@/lib/eventBadges';
import { home } from '@/routes';
import invitation from '@/routes/events/invitation';
import { Form, Head, router, useForm, usePage, usePoll } from '@inertiajs/vue3';
import { computed, onMounted, ref } from 'vue';
import type { EventCardData, HomePageProps, PaginatedEvents } from '@/types';

const props = defineProps<HomePageProps>();

// pastEvents/cancelledEvents are Inertia::optional() props: absent until a
// partial reload requests them. Read via usePage() rather than destructured
// props — a prop that's absent at mount time and only appears later via a
// preserveState visit doesn't reactively flow through defineProps, but the
// shared page store usePage() reads from always updates correctly.
const page = usePage<HomePageProps>();
const pastEvents = computed(() => page.props.pastEvents);
const cancelledEvents = computed(() => page.props.cancelledEvents);
const firstName = computed(() => page.props.auth.user.first_name);

/**
 * Pick up new invitations and RSVP changes (for example a waitlist
 * promotion) without a page refresh. Stand-in until these are pushed
 * over Reverb.
 */
usePoll(20_000, {
    only: ['upcomingEvents', 'awaitingReply'],
});

function attendance(event: EventCardData): string {
    return event.capacity === null
        ? `${event.goingCount} going`
        : `${event.goingCount} of ${event.capacity} going`;
}

/** How full the event is, as a percentage, or null when it has no limit. */
function fillPercent(event: EventCardData): number | null {
    if (event.capacity === null || event.capacity === 0) {
        return null;
    }

    return Math.min(100, Math.round((event.goingCount / event.capacity) * 100));
}

const greeting = computed(() => {
    const hour = new Date().getHours();

    if (hour < 12) {
        return 'Good morning';
    }

    return hour < 18 ? 'Good afternoon' : 'Good evening';
});

const today = new Date().toLocaleDateString(undefined, {
    weekday: 'long',
    month: 'long',
    day: 'numeric',
});

const hostingCount = computed(
    () =>
        props.upcomingEvents.filter((event) => event.role === 'hosting').length,
);

const hasInvitations = computed(() => props.awaitingReply.length > 0);

/**
 * Event columns grow with the screen. With the invitations column
 * beside them there's less room, so the third column waits for 2xl. The
 * next event spans the full row above the rest.
 */
const eventGridClasses = computed(() =>
    hasInvitations.value
        ? 'sm:grid-cols-2 2xl:grid-cols-3'
        : 'sm:grid-cols-2 xl:grid-cols-3',
);

const creatingEvent = ref(false);

/**
 * The create button on other pages links here with ?create=1. Open the
 * modal, then drop the flag so a refresh doesn't open it again.
 */
onMounted(() => {
    const url = new URL(window.location.href);

    if (url.searchParams.has('create')) {
        creatingEvent.value = true;
        url.searchParams.delete('create');
        window.history.replaceState(window.history.state, '', url);
    }
});

const leavingEventId = ref<number | null>(null);
const leaveForm = useForm({});

const leavingEvent = computed(() =>
    props.upcomingEvents.find((event) => event.id === leavingEventId.value),
);

function confirmLeave(eventId: number) {
    leavingEventId.value = eventId;
}

function cancelLeave() {
    leavingEventId.value = null;
}

function leaveEvent() {
    if (leavingEventId.value === null) {
        return;
    }

    leaveForm.delete(invitation.cancel.url(leavingEventId.value), {
        preserveScroll: true,
        onSuccess: () => (leavingEventId.value = null),
    });
}

type EventsTab = 'upcoming' | 'past' | 'canceled';

const activeTab = ref<EventsTab>('upcoming');
const loadingPast = ref(false);
const loadingCancelled = ref(false);

const tabOptions = computed(() => [
    {
        value: 'upcoming' as const,
        label: 'Upcoming',
        count: props.upcomingEvents.length,
    },
    { value: 'past' as const, label: 'Past' },
    { value: 'canceled' as const, label: 'Canceled' },
]);

function selectTab(tab: EventsTab) {
    activeTab.value = tab;

    if (tab === 'past' && pastEvents.value === undefined) {
        fetchPast(1);
    } else if (tab === 'canceled' && cancelledEvents.value === undefined) {
        fetchCancelled(1);
    }
}

const selectedTab = computed({
    get: () => activeTab.value,
    set: (tab: EventsTab) => selectTab(tab),
});

/** The paginated list behind the Past or Canceled tab. */
const archive = computed<{
    events: PaginatedEvents | undefined;
    loading: boolean;
    emptyTitle: string;
    emptyIcon: string;
    fetch: (pageNumber: number) => void;
} | null>(() => {
    if (activeTab.value === 'past') {
        return {
            events: pastEvents.value,
            loading: loadingPast.value,
            emptyTitle: 'No past events yet',
            emptyIcon: 'history',
            fetch: fetchPast,
        };
    }

    if (activeTab.value === 'canceled') {
        return {
            events: cancelledEvents.value,
            loading: loadingCancelled.value,
            emptyTitle: 'No canceled events',
            emptyIcon: 'calendar-off',
            fetch: fetchCancelled,
        };
    }

    return null;
});

function fetchPast(pageNumber: number) {
    loadingPast.value = true;
    router.get(
        home.url(),
        { past_page: pageNumber },
        {
            only: ['pastEvents'],
            preserveState: true,
            preserveScroll: true,
            preserveUrl: true,
            replace: true,
            onFinish: () => (loadingPast.value = false),
        },
    );
}

function fetchCancelled(pageNumber: number) {
    loadingCancelled.value = true;
    router.get(
        home.url(),
        { cancelled_page: pageNumber },
        {
            only: ['cancelledEvents'],
            preserveState: true,
            preserveScroll: true,
            preserveUrl: true,
            replace: true,
            onFinish: () => (loadingCancelled.value = false),
        },
    );
}
</script>

<template>
    <Head title="Home" />

    <CreateEventModal
        v-if="creatingEvent"
        :connections="inviteableConnections"
        :cover-presets="coverPresets"
        @close="creatingEvent = false"
    />

    <AppLayout :create-event="() => (creatingEvent = true)">
        <div class="shell pt-8 sm:pt-12">
            <div
                v-if="status"
                class="mb-6 flex items-center gap-2 rounded-2xl bg-emerald-400/10 px-4 py-3 text-sm text-emerald-200 ring-1 ring-emerald-300/20"
                role="status"
            >
                <i class="ti ti-circle-check text-lg" aria-hidden="true" />
                {{ status }}
            </div>

            <section
                class="grid grid-cols-1 items-end gap-6 lg:grid-cols-[minmax(0,1fr)_26rem] 2xl:grid-cols-[minmax(0,1fr)_30rem]"
            >
                <div>
                    <p class="eyebrow">{{ today }}</p>
                    <h1
                        class="mt-2 text-4xl font-bold tracking-tight text-balance text-white sm:text-5xl 2xl:text-6xl"
                    >
                        {{ greeting }}, {{ firstName }}
                    </h1>
                    <dl class="mt-5 flex flex-wrap gap-2">
                        <div
                            class="flex items-baseline gap-2 rounded-full bg-white/[0.04] px-4 py-2 ring-1 ring-white/10"
                        >
                            <dt class="sr-only">Upcoming events</dt>
                            <dd
                                class="text-lg font-bold text-white tabular-nums"
                            >
                                {{ upcomingEvents.length }}
                            </dd>
                            <span class="text-sm text-neutral-400"
                                >upcoming</span
                            >
                        </div>
                        <div
                            class="flex items-baseline gap-2 rounded-full bg-white/[0.04] px-4 py-2 ring-1 ring-white/10"
                        >
                            <dt class="sr-only">Events you're hosting</dt>
                            <dd
                                class="text-lg font-bold text-white tabular-nums"
                            >
                                {{ hostingCount }}
                            </dd>
                            <span class="text-sm text-neutral-400"
                                >hosting</span
                            >
                        </div>
                        <div
                            v-if="hasInvitations"
                            class="flex items-baseline gap-2 rounded-full bg-amber-400/10 px-4 py-2 ring-1 ring-amber-300/25"
                        >
                            <dt class="sr-only">Invitations awaiting reply</dt>
                            <dd
                                class="text-lg font-bold text-amber-200 tabular-nums"
                            >
                                {{ awaitingReply.length }}
                            </dd>
                            <span class="text-sm text-neutral-400"
                                >awaiting reply</span
                            >
                        </div>
                        <div
                            v-else
                            class="flex items-center gap-2 rounded-full bg-emerald-400/[0.07] px-4 py-2 ring-1 ring-emerald-300/20"
                        >
                            <dt class="sr-only">Invitations awaiting reply</dt>
                            <i
                                class="ti ti-mail-check text-lg text-emerald-300"
                                aria-hidden="true"
                            />
                            <dd class="text-sm text-emerald-100/80">
                                No invitations waiting
                            </dd>
                        </div>
                    </dl>
                </div>

                <CreateEventButton
                    variant="hero"
                    @click="creatingEvent = true"
                />
            </section>

            <div
                class="mt-12 grid grid-cols-1 gap-8 xl:gap-10"
                :class="{
                    'lg:grid-cols-[minmax(0,1fr)_22rem] 2xl:grid-cols-[minmax(0,1fr)_24rem]':
                        hasInvitations,
                }"
            >
                <section aria-labelledby="your-events-heading">
                    <div
                        class="mb-4 flex flex-wrap items-center justify-between gap-3"
                    >
                        <h2
                            id="your-events-heading"
                            class="text-xl font-semibold tracking-tight text-white"
                        >
                            Your events
                        </h2>
                        <SegmentedControl
                            v-model="selectedTab"
                            :options="tabOptions"
                            label="Which events to show"
                        />
                    </div>

                    <template v-if="activeTab === 'upcoming'">
                        <EmptyState
                            v-if="upcomingEvents.length === 0"
                            icon="calendar-plus"
                            title="Nothing on the calendar yet"
                            description="Host something and invite your people. Events you're invited to show up here too."
                        >
                            <button
                                type="button"
                                class="btn btn-primary"
                                @click="creatingEvent = true"
                            >
                                <i class="ti ti-plus" aria-hidden="true" />
                                Create an event
                            </button>
                        </EmptyState>

                        <TransitionGroup
                            v-else
                            tag="div"
                            class="grid grid-cols-1 gap-5"
                            :class="eventGridClasses"
                            enter-active-class="transition duration-300 ease-out"
                            enter-from-class="opacity-0 translate-y-2"
                            leave-active-class="transition duration-200 ease-in"
                            leave-to-class="opacity-0 scale-95"
                        >
                            <EventCard
                                v-for="(event, index) in upcomingEvents"
                                :key="event.id"
                                :event="event"
                                :featured="index === 0"
                                :class="{ 'col-span-full': index === 0 }"
                            >
                                <template #badge>
                                    <span
                                        class="inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-xs font-semibold"
                                        :class="eventBadges[event.role].classes"
                                    >
                                        <i
                                            :class="[
                                                'ti',
                                                `ti-${eventBadges[event.role].icon}`,
                                            ]"
                                            aria-hidden="true"
                                        />
                                        {{ eventBadges[event.role].label }}
                                        <template
                                            v-if="event.role === 'waitlisted'"
                                        >
                                            · #{{ event.waitlistPosition }}
                                        </template>
                                    </span>
                                </template>

                                <div
                                    class="mt-4 border-t border-white/[0.06] pt-3"
                                >
                                    <div
                                        class="flex items-center justify-between gap-3 text-sm"
                                    >
                                        <span
                                            class="min-w-0 truncate text-neutral-400"
                                        >
                                            <template
                                                v-if="event.role === 'hosting'"
                                                >Hosted by you</template
                                            >
                                            <template v-else
                                                >Hosted by
                                                {{ event.hostName }}</template
                                            >
                                            ·
                                            <span class="text-neutral-200">{{
                                                attendance(event)
                                            }}</span>
                                        </span>
                                        <button
                                            v-if="event.role !== 'hosting'"
                                            type="button"
                                            class="shrink-0 rounded-full px-2.5 py-1 text-xs font-medium text-neutral-500 transition-colors hover:bg-red-500/10 hover:text-red-300"
                                            @click="confirmLeave(event.id)"
                                        >
                                            Leave
                                        </button>
                                    </div>
                                    <div
                                        v-if="fillPercent(event) !== null"
                                        class="mt-2.5 h-1 overflow-hidden rounded-full bg-white/[0.06]"
                                        role="presentation"
                                    >
                                        <div
                                            class="h-full rounded-full transition-[width] duration-500"
                                            :class="
                                                fillPercent(event) === 100
                                                    ? 'bg-amber-400'
                                                    : 'bg-gradient-to-r from-emerald-400 to-teal-400'
                                            "
                                            :style="{
                                                width: `${fillPercent(event)}%`,
                                            }"
                                        />
                                    </div>
                                </div>
                            </EventCard>
                        </TransitionGroup>
                    </template>

                    <template v-else-if="archive">
                        <div
                            v-if="archive.loading || !archive.events"
                            class="grid grid-cols-1 gap-5"
                            :class="eventGridClasses"
                            aria-busy="true"
                        >
                            <div
                                v-for="n in 2"
                                :key="n"
                                class="h-64 animate-pulse rounded-3xl bg-white/[0.04] ring-1 ring-white/[0.06]"
                            />
                        </div>
                        <template v-else>
                            <EmptyState
                                v-if="archive.events.data.length === 0"
                                :icon="archive.emptyIcon"
                                :title="archive.emptyTitle"
                            />
                            <div
                                v-else
                                class="grid grid-cols-1 gap-5"
                                :class="eventGridClasses"
                            >
                                <EventCard
                                    v-for="event in archive.events.data"
                                    :key="event.id"
                                    :event="event"
                                    muted
                                >
                                    <template #badge>
                                        <span
                                            class="inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-xs font-semibold"
                                            :class="
                                                eventBadges[event.role].classes
                                            "
                                        >
                                            <i
                                                :class="[
                                                    'ti',
                                                    `ti-${eventBadges[event.role].icon}`,
                                                ]"
                                                aria-hidden="true"
                                            />
                                            {{ eventBadges[event.role].label }}
                                            <template
                                                v-if="
                                                    activeTab === 'past' &&
                                                    event.role === 'waitlisted'
                                                "
                                            >
                                                · #{{ event.waitlistPosition }}
                                            </template>
                                        </span>
                                    </template>
                                    <p
                                        class="mt-4 border-t border-white/[0.06] pt-3 text-sm text-neutral-400"
                                    >
                                        Hosted by {{ event.hostName }} ·
                                        {{ attendance(event) }}
                                        <span
                                            v-if="
                                                activeTab === 'canceled' &&
                                                event.cancelledAt
                                            "
                                            class="mt-1 flex items-center gap-1 text-red-300/80"
                                        >
                                            <i
                                                class="ti ti-ban"
                                                aria-hidden="true"
                                            />
                                            Canceled {{ event.cancelledAt }}
                                        </span>
                                    </p>
                                </EventCard>
                            </div>

                            <nav
                                v-if="archive.events.last_page > 1"
                                class="mt-6 flex items-center justify-between gap-3"
                                aria-label="Pagination"
                            >
                                <button
                                    type="button"
                                    class="btn btn-secondary"
                                    :disabled="archive.events.current_page <= 1"
                                    @click="
                                        archive.fetch(
                                            archive.events.current_page - 1,
                                        )
                                    "
                                >
                                    <i
                                        class="ti ti-chevron-left"
                                        aria-hidden="true"
                                    />
                                    Previous
                                </button>
                                <span class="text-sm text-neutral-500"
                                    >Page {{ archive.events.current_page }} of
                                    {{ archive.events.last_page }}</span
                                >
                                <button
                                    type="button"
                                    class="btn btn-secondary"
                                    :disabled="
                                        archive.events.current_page >=
                                        archive.events.last_page
                                    "
                                    @click="
                                        archive.fetch(
                                            archive.events.current_page + 1,
                                        )
                                    "
                                >
                                    Next
                                    <i
                                        class="ti ti-chevron-right"
                                        aria-hidden="true"
                                    />
                                </button>
                            </nav>
                        </template>
                    </template>
                </section>

                <aside
                    v-if="hasInvitations"
                    class="lg:sticky lg:top-24 lg:self-start"
                    aria-labelledby="awaiting-heading"
                >
                    <div class="mb-4 flex items-center gap-2">
                        <h2
                            id="awaiting-heading"
                            class="text-xl font-semibold tracking-tight text-white"
                        >
                            Awaiting your reply
                        </h2>
                        <span
                            v-if="awaitingReply.length > 0"
                            class="rounded-full bg-amber-400/15 px-2 py-0.5 text-xs font-bold text-amber-200 tabular-nums ring-1 ring-amber-300/25"
                            >{{ awaitingReply.length }}</span
                        >
                    </div>

                    <TransitionGroup
                        tag="div"
                        class="space-y-4"
                        enter-active-class="transition duration-300 ease-out"
                        enter-from-class="opacity-0 translate-y-2"
                        leave-active-class="transition duration-200 ease-in"
                        leave-to-class="opacity-0 scale-95"
                    >
                        <EventCard
                            v-for="event in awaitingReply"
                            :key="event.id"
                            :event="event"
                            hide-location
                            compact
                        >
                            <p class="mt-1 text-sm text-neutral-500">
                                {{ event.hostName }} ·
                                {{ attendance(event) }}
                            </p>
                            <div class="mt-4 grid grid-cols-2 gap-2">
                                <Form
                                    v-bind="invitation.accept.form(event.id)"
                                    #default="{ processing }"
                                >
                                    <button
                                        type="submit"
                                        :disabled="processing"
                                        class="btn w-full btn-primary"
                                    >
                                        <i
                                            :class="[
                                                'ti',
                                                processing
                                                    ? 'ti-loader-2 animate-spin'
                                                    : 'ti-check',
                                            ]"
                                            aria-hidden="true"
                                        />
                                        Going
                                    </button>
                                </Form>
                                <Form
                                    v-bind="invitation.decline.form(event.id)"
                                    #default="{ processing }"
                                >
                                    <button
                                        type="submit"
                                        :disabled="processing"
                                        class="btn w-full btn-secondary"
                                    >
                                        Can't go
                                    </button>
                                </Form>
                            </div>
                        </EventCard>
                    </TransitionGroup>

                    <p
                        v-if="awaitingReply.length > 0"
                        class="mt-3 px-1 text-xs text-neutral-500"
                    >
                        Replies help hosts plan. Unanswered invites stay here
                        until the event passes.
                    </p>
                </aside>
            </div>
        </div>

        <ConfirmDialog
            :open="leavingEvent !== undefined"
            title="Leave this event?"
            confirm-label="Leave event"
            processing-label="Leaving…"
            :processing="leaveForm.processing"
            icon="door-exit"
            @confirm="leaveEvent"
            @cancel="cancelLeave"
        >
            Leave <span class="font-semibold">{{ leavingEvent?.name }}</span
            >? If there's a waitlist, your spot will go to the next person in
            line.
        </ConfirmDialog>
    </AppLayout>
</template>
