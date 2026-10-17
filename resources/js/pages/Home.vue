<script setup lang="ts">
import CreateEventModal from '@/components/CreateEventModal.vue';
import EventCard from '@/components/EventCard.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { eventBadges } from '@/lib/eventBadges';
import { home } from '@/routes';
import { show as showEvent } from '@/routes/events';
import invitation from '@/routes/events/invitation';
import {
    Form,
    Head,
    Link,
    router,
    useForm,
    usePage,
    usePoll,
} from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import type { EventCardData, HomePageProps } from '@/types';

const props = defineProps<HomePageProps>();

// pastEvents/cancelledEvents are Inertia::optional() props: absent until a
// partial reload requests them. Read via usePage() rather than destructured
// props — a prop that's absent at mount time and only appears later via a
// preserveState visit doesn't reactively flow through defineProps, but the
// shared page store usePage() reads from always updates correctly.
const page = usePage<HomePageProps>();
const pastEvents = computed(() => page.props.pastEvents);
const cancelledEvents = computed(() => page.props.cancelledEvents);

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

const creatingEvent = ref(false);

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

const activeTabClasses =
    'border-b-2 border-brand pb-0.5 font-medium text-white';
const inactiveTabClasses = 'text-neutral-500 hover:text-neutral-300';

function selectTab(tab: EventsTab) {
    activeTab.value = tab;

    if (tab === 'past' && pastEvents.value === undefined) {
        fetchPast(1);
    } else if (tab === 'canceled' && cancelledEvents.value === undefined) {
        fetchCancelled(1);
    }
}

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
        @close="creatingEvent = false"
    />

    <AppLayout>
        <div v-if="status" class="mx-auto mt-4 max-w-6xl px-4">
            <div
                class="rounded-md bg-brand/10 px-3 py-2 text-sm text-emerald-400"
            >
                {{ status }}
            </div>
        </div>

        <div
            class="mx-auto grid max-w-6xl grid-cols-1 gap-4 p-4 lg:grid-cols-[2fr_1fr]"
        >
            <section>
                <div
                    class="mb-3 flex items-center justify-between border-b border-neutral-800"
                >
                    <div class="flex gap-4 text-sm">
                        <button
                            type="button"
                            :class="
                                activeTab === 'upcoming'
                                    ? activeTabClasses
                                    : inactiveTabClasses
                            "
                            @click="selectTab('upcoming')"
                        >
                            Upcoming
                        </button>
                        <button
                            type="button"
                            :class="
                                activeTab === 'past'
                                    ? activeTabClasses
                                    : inactiveTabClasses
                            "
                            @click="selectTab('past')"
                        >
                            Past
                        </button>
                        <button
                            type="button"
                            :class="
                                activeTab === 'canceled'
                                    ? activeTabClasses
                                    : inactiveTabClasses
                            "
                            @click="selectTab('canceled')"
                        >
                            Canceled
                        </button>
                    </div>
                    <button
                        type="button"
                        class="mb-0.5 rounded-md border border-neutral-700 px-2.5 py-1.5 text-xs text-white hover:border-neutral-500"
                        @click="creatingEvent = true"
                    >
                        + Create event
                    </button>
                </div>

                <template v-if="activeTab === 'upcoming'">
                    <div
                        v-if="props.upcomingEvents.length === 0"
                        class="rounded-xl border border-neutral-800 bg-neutral-900 p-6 text-center text-sm text-neutral-500"
                    >
                        No upcoming events yet.
                    </div>
                    <div v-else class="space-y-3">
                        <EventCard
                            v-for="event in props.upcomingEvents"
                            :key="event.id"
                            :event="event"
                        >
                            <template #badge>
                                <span
                                    class="shrink-0 rounded-md px-2 py-0.5 text-xs"
                                    :class="eventBadges[event.role].classes"
                                >
                                    {{ eventBadges[event.role].label }}
                                    <template
                                        v-if="event.role === 'waitlisted'"
                                    >
                                        · #{{ event.waitlistPosition }}
                                    </template>
                                </span>
                            </template>
                            <p
                                class="mt-3 flex items-center justify-between border-t border-neutral-800 pt-3 text-sm text-neutral-500"
                            >
                                <span
                                    >{{ event.hostName }} ·
                                    {{ attendance(event) }}</span
                                >
                                <button
                                    v-if="event.role !== 'hosting'"
                                    type="button"
                                    class="shrink-0 text-sm text-neutral-400 hover:text-neutral-200"
                                    @click="confirmLeave(event.id)"
                                >
                                    Leave event
                                </button>
                            </p>
                        </EventCard>
                    </div>
                </template>

                <template v-else-if="activeTab === 'past'">
                    <div
                        v-if="loadingPast"
                        class="rounded-xl border border-neutral-800 bg-neutral-900 p-6 text-center text-sm text-neutral-500"
                    >
                        Loading…
                    </div>
                    <template v-else-if="pastEvents">
                        <div
                            v-if="pastEvents.data.length === 0"
                            class="rounded-xl border border-neutral-800 bg-neutral-900 p-6 text-center text-sm text-neutral-500"
                        >
                            No past events.
                        </div>
                        <div v-else class="space-y-3">
                            <EventCard
                                v-for="event in pastEvents.data"
                                :key="event.id"
                                :event="event"
                            >
                                <template #badge>
                                    <span
                                        class="shrink-0 rounded-md px-2 py-0.5 text-xs"
                                        :class="eventBadges[event.role].classes"
                                    >
                                        {{ eventBadges[event.role].label }}
                                        <template
                                            v-if="event.role === 'waitlisted'"
                                        >
                                            · #{{ event.waitlistPosition }}
                                        </template>
                                    </span>
                                </template>
                                <p
                                    class="mt-3 border-t border-neutral-800 pt-3 text-sm text-neutral-500"
                                >
                                    {{ event.hostName }} ·
                                    {{ attendance(event) }}
                                </p>
                            </EventCard>
                        </div>
                        <div
                            v-if="pastEvents.last_page > 1"
                            class="mt-3 flex items-center justify-between text-sm text-neutral-400"
                        >
                            <button
                                type="button"
                                class="disabled:opacity-40"
                                :disabled="pastEvents.current_page <= 1"
                                @click="fetchPast(pastEvents.current_page - 1)"
                            >
                                Previous
                            </button>
                            <span
                                >Page {{ pastEvents.current_page }} of
                                {{ pastEvents.last_page }}</span
                            >
                            <button
                                type="button"
                                class="disabled:opacity-40"
                                :disabled="
                                    pastEvents.current_page >=
                                    pastEvents.last_page
                                "
                                @click="fetchPast(pastEvents.current_page + 1)"
                            >
                                Next
                            </button>
                        </div>
                    </template>
                </template>

                <template v-else-if="activeTab === 'canceled'">
                    <div
                        v-if="loadingCancelled"
                        class="rounded-xl border border-neutral-800 bg-neutral-900 p-6 text-center text-sm text-neutral-500"
                    >
                        Loading…
                    </div>
                    <template v-else-if="cancelledEvents">
                        <div
                            v-if="cancelledEvents.data.length === 0"
                            class="rounded-xl border border-neutral-800 bg-neutral-900 p-6 text-center text-sm text-neutral-500"
                        >
                            No canceled events.
                        </div>
                        <div v-else class="space-y-3">
                            <EventCard
                                v-for="event in cancelledEvents.data"
                                :key="event.id"
                                :event="event"
                            >
                                <template #badge>
                                    <span
                                        class="shrink-0 rounded-md px-2 py-0.5 text-xs"
                                        :class="eventBadges[event.role].classes"
                                    >
                                        {{ eventBadges[event.role].label }}
                                    </span>
                                </template>
                                <p
                                    class="mt-3 border-t border-neutral-800 pt-3 text-sm text-neutral-500"
                                >
                                    {{ event.hostName }} ·
                                    {{ attendance(event) }}
                                    <br />
                                    Canceled {{ event.cancelledAt }}
                                </p>
                            </EventCard>
                        </div>
                        <div
                            v-if="cancelledEvents.last_page > 1"
                            class="mt-3 flex items-center justify-between text-sm text-neutral-400"
                        >
                            <button
                                type="button"
                                class="disabled:opacity-40"
                                :disabled="cancelledEvents.current_page <= 1"
                                @click="
                                    fetchCancelled(
                                        cancelledEvents.current_page - 1,
                                    )
                                "
                            >
                                Previous
                            </button>
                            <span
                                >Page {{ cancelledEvents.current_page }} of
                                {{ cancelledEvents.last_page }}</span
                            >
                            <button
                                type="button"
                                class="disabled:opacity-40"
                                :disabled="
                                    cancelledEvents.current_page >=
                                    cancelledEvents.last_page
                                "
                                @click="
                                    fetchCancelled(
                                        cancelledEvents.current_page + 1,
                                    )
                                "
                            >
                                Next
                            </button>
                        </div>
                    </template>
                </template>
            </section>

            <section>
                <h2 class="mb-3 text-base font-medium text-white">
                    Awaiting your reply
                    <span class="ml-1 text-sm text-neutral-500">{{
                        props.awaitingReply.length
                    }}</span>
                </h2>

                <div
                    v-if="props.awaitingReply.length === 0"
                    class="rounded-xl border border-neutral-800 bg-neutral-900 p-6 text-center text-sm text-neutral-500"
                >
                    No invitations awaiting your reply.
                </div>
                <div v-else class="space-y-3">
                    <div
                        v-for="event in props.awaitingReply"
                        :key="event.id"
                        class="rounded-xl border border-neutral-800 bg-neutral-900 p-4"
                    >
                        <h3 class="font-medium text-white">
                            <Link
                                :href="showEvent(event.id)"
                                class="hover:underline"
                                >{{ event.name }}</Link
                            >
                        </h3>
                        <p class="mt-1 text-sm text-neutral-300">
                            {{ event.startsAt }}
                        </p>
                        <p class="text-sm text-neutral-500">
                            {{ event.hostName }} · {{ attendance(event) }}
                        </p>
                        <div
                            class="mt-3 flex gap-2 border-t border-neutral-800 pt-3"
                        >
                            <Form
                                v-bind="invitation.accept.form(event.id)"
                                #default="{ processing }"
                            >
                                <button
                                    type="submit"
                                    :disabled="processing"
                                    class="rounded-md bg-neutral-800 px-3 py-1.5 text-sm font-medium text-white hover:bg-neutral-700 disabled:opacity-60"
                                >
                                    Accept
                                </button>
                            </Form>
                            <Form
                                v-bind="invitation.decline.form(event.id)"
                                #default="{ processing }"
                            >
                                <button
                                    type="submit"
                                    :disabled="processing"
                                    class="px-2 py-1.5 text-sm text-neutral-400 hover:text-neutral-200 disabled:opacity-60"
                                >
                                    Decline
                                </button>
                            </Form>
                        </div>
                    </div>
                </div>
            </section>
        </div>

        <Teleport to="body">
            <div
                v-if="leavingEvent"
                class="fixed inset-0 z-20 flex items-center justify-center bg-black/60 p-4"
                @click.self="cancelLeave"
            >
                <div
                    class="w-full max-w-md rounded-xl border border-neutral-800 bg-neutral-900 p-6"
                >
                    <h2 class="mb-2 text-base font-medium text-white">
                        Leave event
                    </h2>
                    <p class="mb-4 text-sm text-neutral-400">
                        Leave {{ leavingEvent.name }}? If there's a waitlist,
                        your spot will go to the next person in line.
                    </p>

                    <div class="flex justify-end gap-3">
                        <button
                            type="button"
                            class="rounded-md border border-neutral-700 px-4 py-2 text-sm font-medium text-neutral-300 transition-colors hover:bg-neutral-800"
                            @click="cancelLeave"
                        >
                            Cancel
                        </button>
                        <button
                            type="button"
                            :disabled="leaveForm.processing"
                            class="rounded-md bg-red-700 px-4 py-2 text-sm font-medium text-white transition-colors hover:bg-red-600 disabled:opacity-60"
                            @click="leaveEvent"
                        >
                            {{
                                leaveForm.processing
                                    ? 'Leaving…'
                                    : 'Leave event'
                            }}
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>
    </AppLayout>
</template>
