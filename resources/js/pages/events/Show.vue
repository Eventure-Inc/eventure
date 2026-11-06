<script setup lang="ts">
import EditEventModal from '@/components/EditEventModal.vue';
import ManageInvitationsModal from '@/components/ManageInvitationsModal.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { initials } from '@/lib/utils';
import { home } from '@/routes';
import { cancel as cancelEvent } from '@/routes/events';
import invitationRoutes from '@/routes/events/invitation';
import { store as sendMessage } from '@/routes/events/messages';
import type { EventMessage, EventShowPageProps } from '@/types';
import {
    Form,
    Head,
    Link,
    router,
    useForm,
    usePage,
    usePoll,
} from '@inertiajs/vue3';
import type { ConnectionStatus } from '@laravel/echo-vue';
import { useConnectionStatus, useEcho } from '@laravel/echo-vue';
import { computed, nextTick, onUnmounted, ref, watch } from 'vue';

const props = defineProps<EventShowPageProps>();

// invitees/inviteableConnections are Inertia::optional() props: absent
// until a partial reload requests them. Read via usePage() rather than
// destructured props — a prop that's absent at mount time and only
// appears later via a preserveState visit doesn't reactively flow through
// defineProps, but the shared page store usePage() reads from does.
const page = usePage<EventShowPageProps>();
const invitees = computed(() => page.props.invitees);
const inviteableConnections = computed(() => page.props.inviteableConnections);
const googleMapsApiKey = import.meta.env.VITE_GOOGLE_MAPS_API_KEY;

const directionsUrl = computed(() =>
    props.event.placeId && props.event.location
        ? `https://www.google.com/maps/dir/?api=1&destination=${encodeURIComponent(props.event.location)}`
        : '',
);

const mapUrl = computed(() =>
    props.event.placeId && props.event.location && googleMapsApiKey
        ? `https://www.google.com/maps/embed/v1/place?key=${encodeURIComponent(googleMapsApiKey)}&q=${encodeURIComponent(props.event.location)}`
        : '',
);

function formatDateRange(startIso: string, endIso: string): string {
    const start = new Date(startIso);
    const end = new Date(endIso);
    const dateFormat: Intl.DateTimeFormatOptions = {
        weekday: 'long',
        month: 'long',
        day: 'numeric',
    };
    const timeFormat: Intl.DateTimeFormatOptions = {
        hour: 'numeric',
        minute: '2-digit',
    };

    return `${start.toLocaleDateString(undefined, dateFormat)} · ${start.toLocaleTimeString(undefined, timeFormat)} – ${end.toLocaleTimeString(undefined, timeFormat)}`;
}

function shortTime(iso: string): string {
    return new Date(iso).toLocaleTimeString(undefined, {
        hour: 'numeric',
        minute: '2-digit',
    });
}

const attendance = computed(() => {
    const event = props.event;

    return event.capacity === null
        ? `${event.goingCount} going`
        : `${event.goingCount} of ${event.capacity} going`;
});

/**
 * Shown in place of the RSVP buttons once the invitation can no longer be
 * answered or withdrawn from. The server decides that (canRespond /
 * canWithdraw); this only picks the wording.
 */
const rsvpClosedNote = computed(() =>
    props.event.cancelledAt
        ? 'This event was cancelled.'
        : 'This event has ended.',
);

const attendanceRatio = computed(() => {
    if (props.event.capacity === null || props.event.capacity === 0) {
        return null;
    }

    return Math.min(100, (props.event.goingCount / props.event.capacity) * 100);
});

const editing = ref(false);

const managingInvitations = ref(false);

function openManageInvitations() {
    if (invitees.value !== undefined) {
        managingInvitations.value = true;
        return;
    }

    router.reload({
        only: ['invitees', 'inviteableConnections'],
        onSuccess: () => (managingInvitations.value = true),
    });
}

const cancellingEvent = ref(false);
const cancelEventForm = useForm({});

function confirmCancelEvent() {
    cancellingEvent.value = true;
}

function abortCancelEvent() {
    cancellingEvent.value = false;
}

function performCancelEvent() {
    cancelEventForm.delete(cancelEvent.url(props.event.id), {
        preserveScroll: true,
        onSuccess: () => (cancellingEvent.value = false),
    });
}

const leaving = ref(false);
const leaveForm = useForm({});

function confirmLeave() {
    leaving.value = true;
}

function cancelLeave() {
    leaving.value = false;
}

function leaveEvent() {
    leaveForm.delete(invitationRoutes.cancel.url(props.event.id), {
        preserveScroll: true,
        onSuccess: () => (leaving.value = false),
    });
}

const messageForm = useForm({ body: '' });
const chatLog = ref<HTMLElement | null>(null);

// Messages arrive two ways: live over the event's channel, and in the
// page's own `messages` prop (after posting, and from the fallback poll
// when the live connection is down). Both feed this one list; the id
// check skips anything already shown, so the two can never duplicate.
const messages = ref<EventMessage[]>([...props.messages]);

function scrollChatToBottom() {
    nextTick(() => {
        if (chatLog.value) {
            chatLog.value.scrollTop = chatLog.value.scrollHeight;
        }
    });
}

function addMessages(incoming: EventMessage[]) {
    const known = new Set(messages.value.map((message) => message.id));
    const unseen = incoming.filter((message) => !known.has(message.id));

    if (unseen.length === 0) {
        return;
    }

    messages.value = [...messages.value, ...unseen].sort((a, b) => a.id - b.id);
    scrollChatToBottom();
}

/**
 * Props to refresh when the event changes. The host's invite lists are
 * only included once they've been loaded (by opening Manage invitations),
 * so a ping doesn't fetch lists nobody is looking at.
 */
function eventReloadProps(): string[] {
    const only = ['event', 'invitation', 'attendees'];

    if (invitees.value !== undefined) {
        only.push('invitees', 'inviteableConnections');
    }

    return only;
}

/**
 * One action can send several pings at once (e.g. lowering capacity moves
 * several people to the waitlist), so wait briefly and reload once.
 */
let eventReloadTimer: ReturnType<typeof setTimeout> | undefined;

function reloadEventSoon() {
    clearTimeout(eventReloadTimer);
    eventReloadTimer = setTimeout(
        () => router.reload({ only: eventReloadProps() }),
        300,
    );
}

onUnmounted(() => clearTimeout(eventReloadTimer));

/**
 * Both useEcho() and useConnectionStatus() connect a real WebSocket as
 * soon as they're called (not lazily on mount), so they're skipped
 * during SSR — it fails there (no VITE_REVERB_APP_KEY in the SSR env)
 * and a one-shot server render can't keep a connection open anyway. The
 * client re-runs this on hydration; 'connecting' is just a harmless
 * placeholder for the immediate watcher below until then.
 */
const connectionStatus = import.meta.env.SSR
    ? ref<ConnectionStatus>('connecting')
    : useConnectionStatus();

if (!import.meta.env.SSR) {
    useEcho(
        `event.${props.event.id}`,
        '.message.sent',
        (message: EventMessage) => addMessages([message]),
    );

    useEcho(`event.${props.event.id}`, '.event.changed', reloadEventSoon);
}

watch(() => props.messages, addMessages);

/**
 * Fallback for when the live connection is down (Reverb stopped, or not
 * yet running in production): fetch messages and event details every 5
 * seconds until it reconnects. Polling only while disconnected keeps a
 * working connection from making needless requests.
 */
const disconnectedPoll = usePoll(
    5_000,
    { only: ['messages', 'event', 'invitation', 'attendees'] },
    { autoStart: false },
);

watch(
    connectionStatus,
    (status) => {
        if (status === 'connected') {
            disconnectedPoll.stop();
            router.reload({ only: ['messages', ...eventReloadProps()] });
        } else {
            disconnectedPoll.start();
        }
    },
    { immediate: true },
);

function postMessage() {
    messageForm.post(sendMessage.url(props.event.id), {
        preserveScroll: true,
        onSuccess: () => messageForm.reset('body'),
    });
}
</script>

<template>
    <Head :title="event.name" />

    <AppLayout>
        <div class="mx-auto max-w-5xl p-4">
            <Link
                :href="home()"
                class="mb-3 inline-flex items-center gap-1 text-sm text-neutral-400 hover:text-neutral-200"
            >
                &larr; Home
            </Link>

            <div class="grid grid-cols-1 gap-4 lg:grid-cols-[2fr_1fr]">
                <div>
                    <div class="flex items-start justify-between gap-3">
                        <h1 class="text-xl font-semibold text-white">
                            {{ event.name }}
                        </h1>
                        <span
                            v-if="event.isHost"
                            class="shrink-0 rounded-md bg-blue-950 px-2 py-0.5 text-xs text-blue-300"
                        >
                            You're hosting
                        </span>
                    </div>
                    <p class="mt-1 text-sm text-neutral-400">
                        Hosted by {{ event.hostName }}
                    </p>
                    <p
                        v-if="event.cancelledAt"
                        class="mt-3 rounded-md bg-red-950/40 px-3 py-2 text-sm text-red-400"
                    >
                        This event was cancelled.
                    </p>

                    <div v-if="event.canManage" class="mt-3 flex gap-2">
                        <button
                            type="button"
                            class="rounded-md border border-neutral-700 px-3 py-1.5 text-sm text-neutral-300 hover:bg-neutral-800"
                            @click="editing = true"
                        >
                            Edit event
                        </button>
                        <button
                            type="button"
                            class="rounded-md border border-neutral-700 px-3 py-1.5 text-sm text-neutral-300 hover:bg-neutral-800"
                            @click="openManageInvitations"
                        >
                            Manage invitations
                        </button>
                        <button
                            type="button"
                            class="rounded-md border border-neutral-700 px-3 py-1.5 text-sm text-red-400 hover:bg-neutral-800"
                            @click="confirmCancelEvent"
                        >
                            Cancel event
                        </button>
                    </div>

                    <div
                        class="mt-4 rounded-xl border border-neutral-800 bg-neutral-900 p-4"
                    >
                        <p class="text-sm text-neutral-200">
                            {{ formatDateRange(event.startsAt, event.endsAt) }}
                        </p>
                        <div
                            v-if="event.location"
                            class="mt-2 border-t border-neutral-800 pt-2"
                        >
                            <div
                                v-if="mapUrl"
                                class="grid gap-3 sm:grid-cols-5 sm:items-stretch"
                            >
                                <iframe
                                    :src="mapUrl"
                                    class="h-40 w-full rounded-lg border-0 sm:col-span-3"
                                    loading="lazy"
                                    referrerpolicy="no-referrer-when-downgrade"
                                    allowfullscreen
                                    title="Event location map"
                                />

                                <div
                                    class="flex flex-col justify-center sm:col-span-2"
                                >
                                    <p
                                        class="text-sm font-medium text-neutral-200"
                                    >
                                        {{ event.location }}
                                    </p>

                                    <p
                                        v-if="
                                            event.formattedAddress &&
                                            event.formattedAddress !==
                                                event.location
                                        "
                                        class="mt-1 text-sm text-neutral-400"
                                    >
                                        {{ event.formattedAddress }}
                                    </p>

                                    <a
                                        v-if="directionsUrl"
                                        :href="directionsUrl"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="mt-3 text-sm text-blue-400 hover:text-blue-300"
                                    >
                                        Get Directions ↗
                                    </a>
                                </div>
                            </div>

                            <p v-else class="text-sm text-neutral-200">
                                {{ event.location }}
                            </p>
                        </div>
                    </div>

                    <p
                        v-if="event.description"
                        class="mt-4 text-sm whitespace-pre-line text-neutral-300"
                    >
                        {{ event.description }}
                    </p>

                    <div
                        class="mt-4 rounded-xl border border-neutral-800 bg-neutral-900 p-4"
                    >
                        <div class="flex items-center justify-between">
                            <h2 class="text-sm font-medium text-white">
                                Going
                            </h2>
                            <span class="text-xs text-neutral-500">{{
                                attendance
                            }}</span>
                        </div>
                        <div
                            v-if="attendanceRatio !== null"
                            class="mt-2 h-1.5 overflow-hidden rounded-full bg-neutral-800"
                        >
                            <div
                                class="h-full rounded-full bg-brand"
                                :style="{ width: `${attendanceRatio}%` }"
                            />
                        </div>
                        <div
                            v-if="attendees.length > 0"
                            class="mt-3 flex -space-x-2"
                        >
                            <div
                                v-for="attendee in attendees"
                                :key="attendee.id"
                                class="flex h-8 w-8 items-center justify-center rounded-full border-2 border-neutral-900 bg-neutral-800 text-xs font-medium text-neutral-300"
                                :title="`${attendee.firstName} ${attendee.lastName}`"
                            >
                                {{
                                    initials(
                                        attendee.firstName,
                                        attendee.lastName,
                                    )
                                }}
                            </div>
                        </div>
                    </div>

                    <div
                        class="mt-4 rounded-xl border border-neutral-800 bg-neutral-900"
                    >
                        <div class="border-b border-neutral-800 px-4 py-3">
                            <h2 class="text-sm font-medium text-white">
                                Event chat
                            </h2>
                        </div>

                        <div
                            ref="chatLog"
                            class="max-h-96 space-y-3 overflow-y-auto px-4 py-3"
                        >
                            <p
                                v-if="messages.length === 0"
                                class="py-6 text-center text-sm text-neutral-500"
                            >
                                No messages yet.
                            </p>
                            <template
                                v-for="message in messages"
                                :key="message.id"
                            >
                                <p
                                    v-if="message.type === 'system'"
                                    class="text-center text-xs text-neutral-500"
                                >
                                    {{ message.body }}
                                </p>
                                <div v-else class="flex gap-2.5">
                                    <div
                                        class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-neutral-800 text-[11px] font-medium text-neutral-300"
                                    >
                                        {{
                                            message.userName
                                                ?.split(' ')
                                                .map((part) => part.charAt(0))
                                                .join('')
                                        }}
                                    </div>
                                    <div class="min-w-0">
                                        <p class="text-xs text-neutral-500">
                                            {{ message.userName }}
                                            <span
                                                v-if="
                                                    message.userId ===
                                                    event.hostId
                                                "
                                                class="ml-1 rounded bg-blue-950 px-1 py-px text-[10px] text-blue-300"
                                                >Host</span
                                            >
                                            &middot;
                                            {{ shortTime(message.createdAt) }}
                                        </p>
                                        <p class="text-sm text-neutral-200">
                                            {{ message.body }}
                                        </p>
                                    </div>
                                </div>
                            </template>
                        </div>

                        <form
                            v-if="event.canChat"
                            class="flex items-center gap-2 border-t border-neutral-800 p-3"
                            @submit.prevent="postMessage"
                        >
                            <input
                                v-model="messageForm.body"
                                type="text"
                                placeholder="Message the group"
                                class="w-full rounded-md border border-neutral-700 bg-neutral-950 px-3 py-2 text-sm text-white placeholder-neutral-500 focus:border-brand focus:ring-1 focus:ring-brand focus:outline-none"
                            />
                            <button
                                type="submit"
                                :disabled="
                                    messageForm.processing ||
                                    messageForm.body.trim() === ''
                                "
                                class="shrink-0 rounded-md bg-brand px-3 py-2 text-sm font-medium text-white hover:bg-brand-hover disabled:opacity-60"
                            >
                                Send
                            </button>
                        </form>
                        <p
                            v-else
                            class="border-t border-neutral-800 px-4 py-3 text-center text-xs text-neutral-500"
                        >
                            This chat is read-only.
                        </p>
                        <p
                            v-if="messageForm.errors.body"
                            class="px-4 pb-3 text-xs text-red-400"
                        >
                            {{ messageForm.errors.body }}
                        </p>
                    </div>
                </div>

                <div
                    v-if="!event.isHost && invitation"
                    class="rounded-xl border border-neutral-800 bg-neutral-900 p-4"
                >
                    <template v-if="invitation.status === 'invited'">
                        <p class="mb-3 text-sm text-neutral-300">
                            You're invited to this event.
                        </p>
                        <div v-if="invitation.canRespond" class="flex gap-2">
                            <div class="flex gap-2">
                                <Form
                                    v-bind="
                                        invitationRoutes.accept.form(event.id)
                                    "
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
                                    v-bind="
                                        invitationRoutes.decline.form(event.id)
                                    "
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
                        <p v-else class="text-sm text-neutral-500">
                            {{ rsvpClosedNote }}
                        </p>
                    </template>

                    <template v-else-if="invitation.status === 'going'">
                        <p class="mb-3 text-sm font-medium text-emerald-400">
                            &check; You're going
                        </p>
                        <button
                            v-if="invitation.canWithdraw"
                            type="button"
                            class="w-full rounded-md border border-neutral-700 px-3 py-2 text-sm text-neutral-300 hover:bg-neutral-800"
                            @click="confirmLeave"
                        >
                            Leave event
                        </button>
                        <p v-else class="text-sm text-neutral-500">
                            {{ rsvpClosedNote }}
                        </p>
                    </template>

                    <template v-else-if="invitation.status === 'waitlisted'">
                        <p class="mb-3 text-sm font-medium text-amber-400">
                            You're on the waitlist
                            <template v-if="invitation.position"
                                >&middot; #{{ invitation.position }}</template
                            >
                        </p>
                        <button
                            type="button"
                            class="w-full rounded-md border border-neutral-700 px-3 py-2 text-sm text-neutral-300 hover:bg-neutral-800"
                            @click="confirmLeave"
                        >
                            Leave event
                        </button>
                    </template>

                    <template v-else-if="invitation.status === 'declined'">
                        <p class="text-sm text-neutral-500">
                            You declined this event.
                        </p>
                    </template>

                    <template v-else-if="invitation.status === 'cancelled'">
                        <p class="text-sm text-neutral-500">
                            You left this event.
                        </p>
                    </template>
                </div>
            </div>
        </div>

        <EditEventModal
            v-if="editing"
            :event="event"
            @close="editing = false"
        />

        <ManageInvitationsModal
            v-if="managingInvitations && invitees && inviteableConnections"
            :event="event"
            :invitees="invitees"
            :inviteable-connections="inviteableConnections"
            @close="managingInvitations = false"
        />

        <Teleport to="body">
            <div
                v-if="cancellingEvent"
                class="fixed inset-0 z-20 flex items-center justify-center bg-black/60 p-4"
                @click.self="abortCancelEvent"
            >
                <div
                    class="w-full max-w-md rounded-xl border border-neutral-800 bg-neutral-900 p-6"
                >
                    <h2 class="mb-2 text-base font-medium text-white">
                        Cancel event
                    </h2>
                    <p class="mb-4 text-sm text-neutral-400">
                        Cancel {{ event.name }}? Everyone invited, going, or
                        waitlisted will be notified that it's off. This can't be
                        undone.
                    </p>

                    <div class="flex justify-end gap-3">
                        <button
                            type="button"
                            class="rounded-md border border-neutral-700 px-4 py-2 text-sm font-medium text-neutral-300 transition-colors hover:bg-neutral-800"
                            @click="abortCancelEvent"
                        >
                            Never mind
                        </button>
                        <button
                            type="button"
                            :disabled="cancelEventForm.processing"
                            class="rounded-md bg-red-700 px-4 py-2 text-sm font-medium text-white transition-colors hover:bg-red-600 disabled:opacity-60"
                            @click="performCancelEvent"
                        >
                            {{
                                cancelEventForm.processing
                                    ? 'Cancelling…'
                                    : 'Cancel event'
                            }}
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>

        <Teleport to="body">
            <div
                v-if="leaving && invitation?.canWithdraw"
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
                        Leave {{ event.name }}? If there's a waitlist, your spot
                        will go to the next person in line.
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
