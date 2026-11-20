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

const everyoneGoing = computed(() => page.props.everyoneGoing);

const heroActionClasses =
    'inline-flex items-center gap-1.5 rounded-full px-3.5 py-2 text-sm font-medium text-white transition-all active:scale-95 motion-reduce:transition-none';
const panelClasses =
    'rounded-3xl bg-gradient-to-b from-neutral-900/90 to-neutral-950/90 backdrop-blur-md shadow-xl shadow-black/40 ring-1 ring-white/10 transition-shadow hover:ring-white/20';

const avatarGradients = [
    'from-emerald-500 to-teal-800',
    'from-sky-500 to-indigo-800',
    'from-amber-500 to-orange-800',
    'from-rose-500 to-fuchsia-800',
    'from-violet-500 to-purple-800',
];

function avatarGradient(userId: number): string {
    return avatarGradients[userId % avatarGradients.length] ?? '';
}

const hostInitials = computed(() =>
    props.event.hostName
        .split(' ')
        .map((part) => part.charAt(0))
        .join(''),
);

const isFull = computed(
    () =>
        props.event.capacity !== null &&
        props.event.goingCount >= props.event.capacity,
);

const otherAttendeesCount = computed(() =>
    Math.max(0, props.event.goingCount - props.attendees.length),
);

const spotsLeft = computed(() =>
    props.event.capacity === null
        ? null
        : Math.max(0, props.event.capacity - props.event.goingCount),
);

const showingEveryone = ref(false);
const loadingEveryone = ref(false);

function openEveryone() {
    loadingEveryone.value = true;

    router.reload({
        only: ['everyoneGoing'],
        onSuccess: () => (showingEveryone.value = true),
        onFinish: () => (loadingEveryone.value = false),
    });
}

function isOwnMessage(message: EventMessage): boolean {
    return message.userId === page.props.auth.user?.id;
}

/** Whether a message directly follows another from the same sender. */
function isContinuation(index: number): boolean {
    const message = messages.value[index];
    const previous = messages.value[index - 1];

    return (
        previous !== undefined &&
        message !== undefined &&
        previous.type !== 'system' &&
        message.type !== 'system' &&
        previous.userId === message.userId
    );
}

/** Same as from the previous implementation*/
/**
 * A custom place name ("Tyler's House") is private: never mapped, linked
 * to directions, or treated as an address.
 */
const isCustomLocation = computed(() => props.event.locationType === 'custom');

const directionsUrl = computed(() =>
    !isCustomLocation.value && props.event.placeId && props.event.location
        ? `https://www.google.com/maps/dir/?api=1&destination=${encodeURIComponent(props.event.location)}`
        : '',
);

const mapUrl = computed(() =>
    !isCustomLocation.value &&
    props.event.placeId &&
    props.event.location &&
    googleMapsApiKey
        ? `https://www.google.com/maps/embed/v1/place?key=${encodeURIComponent(googleMapsApiKey)}&q=${encodeURIComponent(props.event.location)}`
        : '',
);

const addressRepeatsLocation = computed(() => {
    const { formattedAddress, location } = props.event;

    return formattedAddress?.startsWith(location) ?? false;
});

const locationTitle = computed(() =>
    addressRepeatsLocation.value
        ? props.event.formattedAddress
        : props.event.location,
);

const locationSubtitle = computed(() =>
    addressRepeatsLocation.value ? null : props.event.formattedAddress,
);

const googleMapsApiKey = import.meta.env.VITE_GOOGLE_MAPS_API_KEY;

function formatDate(iso: string): string {
    return new Date(iso).toLocaleDateString(undefined, {
        weekday: 'long',
        month: 'long',
        day: 'numeric',
    });
}

const dateTile = computed(() => {
    const start = new Date(props.event.startsAt);

    return {
        month: start.toLocaleDateString(undefined, { month: 'short' }),
        day: start.getDate(),
    };
});

function shortTime(iso: string): string {
    return new Date(iso).toLocaleTimeString(undefined, {
        hour: 'numeric',
        minute: '2-digit',
    });
}

/** How many calendar days later the event ends than it starts, in the viewer's local timezone (0 for a same-day event). */
const dayOffset = computed(() => {
    const start = new Date(props.event.startsAt);
    const end = new Date(props.event.endsAt);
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
});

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

    if (everyoneGoing.value !== undefined) {
        only.push('everyoneGoing');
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

const isChatLive = computed(() => connectionStatus.value === 'connected');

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
        <div class="relative min-h-[calc(100vh-9rem)]">
            <div
                class="pointer-events-none absolute inset-0 overflow-clip"
                aria-hidden="true"
            >
                <div class="sticky top-0 h-screen overflow-hidden">
                    <Transition name="backdrop">
                        <div
                            v-if="event.backgroundUrl"
                            :key="event.backgroundUrl"
                            class="absolute inset-0 bg-repeat"
                            :style="{
                                backgroundImage: `url('${event.backgroundUrl}')`,
                                backgroundSize: 'clamp(22rem, 38vw, 36rem)',
                            }"
                        />
                        <img
                            v-else
                            key="cover"
                            :src="event.coverUrl"
                            alt=""
                            class="absolute inset-0 size-full scale-110 object-cover opacity-80 blur-xl"
                        />
                    </Transition>
                    <div
                        class="absolute inset-0 bg-gradient-to-b from-black/10 via-black/30 to-black/75"
                    />
                    <div
                        class="absolute inset-0 bg-[radial-gradient(ellipse_at_center,transparent_45%,rgba(0,0,0,0.45)_100%)]"
                    />
                </div>
            </div>
            <div class="relative mx-auto max-w-6xl p-4 pb-12">
                <Link
                    :href="home()"
                    class="group/back mb-3 inline-flex items-center gap-1.5 rounded-full bg-black/85 px-3.5 py-1.5 text-sm font-medium text-white ring-1 ring-white/15 transition-colors hover:ring-white/40"
                >
                    <span
                        class="transition-transform group-hover/back:-translate-x-0.5 motion-reduce:transition-none"
                        >&larr;</span
                    >
                    Home
                </Link>

                <header
                    class="group relative flex min-h-[26rem] flex-col justify-end overflow-hidden rounded-[2rem] bg-neutral-900 shadow-2xl ring-1 shadow-black/60 ring-white/10 sm:min-h-[30rem]"
                >
                    <img
                        :src="event.coverUrl"
                        alt=""
                        class="absolute inset-0 size-full object-cover transition-transform duration-[1200ms] ease-out group-hover:scale-105 motion-reduce:transition-none motion-reduce:group-hover:scale-100"
                    />
                    <div
                        class="absolute inset-0 bg-gradient-to-t from-black via-black/55 to-black/10"
                    />
                    <div
                        class="absolute inset-0 bg-gradient-to-tr from-brand/35 via-transparent to-transparent"
                    />

                    <div
                        class="absolute top-4 right-4 flex flex-wrap justify-end gap-2"
                    >
                        <span
                            v-if="event.cancelledAt"
                            class="rounded-full bg-red-600 px-3 py-1 text-xs font-semibold text-white shadow-lg"
                        >
                            Cancelled
                        </span>
                        <span
                            v-if="event.isHost"
                            class="rounded-full bg-black/70 px-3 py-1 text-xs font-semibold text-emerald-300 shadow-lg ring-1 ring-emerald-300/40"
                        >
                            You're hosting
                        </span>
                        <span
                            v-if="isFull"
                            class="rounded-full bg-black/70 px-3 py-1 text-xs font-semibold text-amber-300 shadow-lg ring-1 ring-amber-300/40"
                        >
                            Full
                        </span>
                    </div>

                    <div class="relative p-6 pb-20 sm:p-10 sm:pb-24">
                        <h1
                            class="max-w-3xl text-4xl leading-[1.08] font-bold tracking-tight text-balance break-words text-white drop-shadow-lg sm:text-6xl"
                        >
                            {{ event.name }}
                        </h1>

                        <div
                            class="mt-6 flex flex-wrap items-center justify-between gap-4"
                        >
                            <div class="flex items-center gap-3">
                                <div
                                    class="flex size-11 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-emerald-400 to-brand text-sm font-bold text-white shadow-lg ring-2 ring-white/70"
                                    aria-hidden="true"
                                >
                                    {{ hostInitials }}
                                </div>
                                <p
                                    class="text-sm leading-tight text-neutral-300"
                                >
                                    Hosted by
                                    <span
                                        class="mt-0.5 block text-base font-semibold text-white"
                                        >{{ event.hostName }}</span
                                    >
                                </p>
                            </div>

                            <div
                                v-if="event.canManage"
                                class="flex flex-wrap items-center gap-1 rounded-3xl bg-black/65 p-1 shadow-lg ring-1 ring-white/15"
                            >
                                <button
                                    type="button"
                                    :class="heroActionClasses"
                                    class="hover:bg-white/10"
                                    @click="editing = true"
                                >
                                    <i
                                        class="ti ti-pencil text-base"
                                        aria-hidden="true"
                                    />
                                    Edit event
                                </button>
                                <button
                                    type="button"
                                    :class="heroActionClasses"
                                    class="hover:bg-white/10"
                                    @click="openManageInvitations"
                                >
                                    <i
                                        class="ti ti-users text-base"
                                        aria-hidden="true"
                                    />
                                    Manage invitations
                                </button>
                                <span
                                    class="mx-0.5 hidden h-5 w-px bg-white/20 sm:block"
                                    aria-hidden="true"
                                />
                                <button
                                    type="button"
                                    :class="heroActionClasses"
                                    class="text-red-300 hover:bg-red-500/20"
                                    @click="confirmCancelEvent"
                                >
                                    <i
                                        class="ti ti-ban text-base"
                                        aria-hidden="true"
                                    />
                                    Cancel event
                                </button>
                            </div>
                        </div>
                    </div>
                </header>

                <section
                    class="relative z-10 mx-3 -mt-12 grid grid-cols-1 overflow-hidden rounded-3xl bg-gradient-to-br from-neutral-900 to-neutral-950 shadow-2xl ring-1 shadow-black/70 ring-emerald-400/25 sm:mx-8 md:grid-cols-2"
                >
                    <div class="flex items-center gap-4 p-5 sm:px-7 sm:py-6">
                        <div
                            class="flex size-16 shrink-0 flex-col items-center justify-center rounded-2xl bg-gradient-to-br from-emerald-500 to-brand text-white shadow-lg shadow-brand/40"
                            aria-hidden="true"
                        >
                            <span
                                class="text-[11px] font-semibold tracking-widest uppercase"
                                >{{ dateTile.month }}</span
                            >
                            <span class="text-2xl leading-7 font-bold">{{
                                dateTile.day
                            }}</span>
                        </div>
                        <div class="min-w-0">
                            <p
                                class="text-lg leading-snug font-semibold text-white"
                            >
                                {{ formatDate(event.startsAt) }}
                            </p>
                            <p
                                class="mt-1 flex items-center gap-1.5 text-sm text-neutral-300"
                            >
                                <i
                                    class="ti ti-clock text-base text-emerald-300"
                                    aria-hidden="true"
                                />
                                {{ shortTime(event.startsAt) }} –
                                {{ shortTime(event.endsAt) }}
                                <span
                                    v-if="dayOffset > 0"
                                    class="rounded-full bg-emerald-400/15 px-1.5 py-0.5 text-xs font-semibold text-emerald-300"
                                    :title="formatDate(event.endsAt)"
                                    >+{{ dayOffset }}</span
                                >
                            </p>
                        </div>
                    </div>

                    <div
                        class="flex items-center gap-4 border-t border-dashed border-white/15 p-5 sm:px-7 sm:py-6 md:border-t-0 md:border-l"
                    >
                        <div
                            class="flex size-16 shrink-0 items-center justify-center rounded-2xl bg-emerald-400/10 text-emerald-300 ring-1 ring-emerald-300/25"
                            aria-hidden="true"
                        >
                            <i class="ti ti-map-pin text-3xl" />
                        </div>
                        <div class="min-w-0">
                            <p
                                class="text-lg leading-snug font-semibold break-words text-white"
                            >
                                {{ locationTitle }}
                            </p>
                            <p
                                v-if="locationSubtitle"
                                class="mt-0.5 text-sm break-words text-neutral-400"
                            >
                                {{ locationSubtitle }}
                            </p>

                            <p
                                v-if="isCustomLocation"
                                class="mt-1 inline-flex items-center gap-1 text-sm text-neutral-400"
                            >
                                <i class="ti ti-lock" aria-hidden="true" />
                                Private location, no address shared
                            </p>
                            <a
                                v-else
                                href="#getting-there"
                                class="group/map mt-1 inline-flex items-center gap-1 text-sm font-medium text-emerald-300 transition-colors hover:text-emerald-200"
                            >
                                Map &amp; directions
                                <i
                                    class="ti ti-arrow-down text-base transition-transform group-hover/map:translate-y-0.5 motion-reduce:transition-none"
                                    aria-hidden="true"
                                />
                            </a>
                        </div>
                    </div>
                </section>

                <div
                    class="mt-6 grid grid-cols-1 items-start gap-6 lg:grid-cols-[minmax(0,1fr)_21rem]"
                >
                    <div class="min-w-0 space-y-6">
                        <section
                            v-if="event.description"
                            :class="panelClasses"
                            class="relative overflow-hidden p-6 sm:p-8"
                        >
                            <div
                                class="absolute inset-y-8 left-0 w-1 rounded-r-full bg-gradient-to-b from-emerald-400 to-brand"
                            />
                            <h2
                                class="text-xs font-semibold tracking-[0.2em] text-emerald-300 uppercase"
                            >
                                About this event
                            </h2>
                            <p
                                class="mt-3 max-w-prose text-lg leading-8 whitespace-pre-line text-neutral-100"
                            >
                                {{ event.description }}
                            </p>
                        </section>

                        <section :class="panelClasses" class="overflow-hidden">
                            <div
                                class="flex items-center justify-between gap-3 border-b border-white/10 bg-white/[0.02] px-6 py-4"
                            >
                                <div class="flex items-center gap-3">
                                    <div
                                        class="flex size-10 items-center justify-center rounded-full bg-emerald-400/10 text-emerald-300 ring-1 ring-emerald-300/25"
                                        aria-hidden="true"
                                    >
                                        <i class="ti ti-messages text-xl" />
                                    </div>
                                    <h2
                                        class="text-lg font-semibold text-white"
                                    >
                                        Event chat
                                    </h2>
                                </div>
                                <span
                                    class="flex items-center gap-1.5 text-xs text-neutral-300"
                                >
                                    <span
                                        class="size-2 rounded-full"
                                        :class="
                                            isChatLive
                                                ? 'bg-emerald-400 motion-safe:animate-pulse'
                                                : 'bg-amber-400'
                                        "
                                        aria-hidden="true"
                                    />
                                    {{
                                        isChatLive
                                            ? 'Live'
                                            : 'Checking for messages'
                                    }}
                                </span>
                            </div>

                            <div
                                ref="chatLog"
                                class="max-h-[28rem] overflow-y-auto px-4 py-5 sm:px-6"
                            >
                                <p
                                    v-if="messages.length === 0"
                                    class="py-8 text-center text-sm text-neutral-400"
                                >
                                    No messages yet.
                                </p>
                                <template
                                    v-for="(message, index) in messages"
                                    :key="message.id"
                                >
                                    <div
                                        v-if="message.type === 'system'"
                                        class="flex items-center gap-3"
                                        :class="index > 0 ? 'mt-4' : ''"
                                    >
                                        <span
                                            class="h-px flex-1 bg-gradient-to-r from-transparent to-white/15"
                                            aria-hidden="true"
                                        />
                                        <p
                                            class="flex items-center gap-1.5 text-center text-xs text-neutral-300"
                                        >
                                            <i
                                                class="ti ti-sparkles text-sm text-emerald-300"
                                                aria-hidden="true"
                                            />
                                            {{ message.body }}
                                        </p>
                                        <span
                                            class="h-px flex-1 bg-gradient-to-l from-transparent to-white/15"
                                            aria-hidden="true"
                                        />
                                    </div>
                                    <div
                                        v-else
                                        class="flex gap-2.5"
                                        :class="[
                                            isOwnMessage(message)
                                                ? 'flex-row-reverse'
                                                : '',
                                            isContinuation(index)
                                                ? 'mt-1'
                                                : index > 0
                                                  ? 'mt-4'
                                                  : '',
                                        ]"
                                    >
                                        <div
                                            v-if="
                                                !isOwnMessage(message) &&
                                                !isContinuation(index)
                                            "
                                            class="flex size-9 shrink-0 items-center justify-center rounded-full bg-gradient-to-br text-xs font-semibold text-white"
                                            :class="
                                                avatarGradient(
                                                    message.userId ?? 0,
                                                )
                                            "
                                        >
                                            {{
                                                message.userName
                                                    ?.split(' ')
                                                    .map((part) =>
                                                        part.charAt(0),
                                                    )
                                                    .join('')
                                            }}
                                        </div>
                                        <div
                                            v-else-if="!isOwnMessage(message)"
                                            class="w-9 shrink-0"
                                            aria-hidden="true"
                                        />
                                        <div
                                            class="flex max-w-[80%] min-w-0 flex-col"
                                            :class="
                                                isOwnMessage(message)
                                                    ? 'items-end'
                                                    : 'items-start'
                                            "
                                        >
                                            <p
                                                v-if="!isContinuation(index)"
                                                class="mb-1 flex flex-wrap items-center gap-1.5 text-xs text-neutral-400"
                                            >
                                                <span
                                                    class="font-semibold text-white"
                                                    >{{
                                                        isOwnMessage(message)
                                                            ? 'You'
                                                            : message.userName
                                                    }}</span
                                                >
                                                <span
                                                    v-if="
                                                        message.userId ===
                                                        event.hostId
                                                    "
                                                    class="rounded-full bg-emerald-400/15 px-1.5 py-px text-[10px] font-medium text-emerald-300"
                                                    >Host</span
                                                >
                                                <span>{{
                                                    shortTime(message.createdAt)
                                                }}</span>
                                            </p>
                                            <p
                                                class="rounded-2xl px-3.5 py-2 text-sm leading-relaxed break-words"
                                                :class="
                                                    isOwnMessage(message)
                                                        ? 'rounded-tr-md bg-brand text-white'
                                                        : 'rounded-tl-md bg-white/[0.08] text-neutral-100'
                                                "
                                            >
                                                {{ message.body }}
                                            </p>
                                        </div>
                                    </div>
                                </template>
                            </div>

                            <form
                                v-if="event.canChat"
                                class="border-t border-white/10 p-4"
                                @submit.prevent="postMessage"
                            >
                                <div
                                    class="flex items-center gap-2 rounded-full bg-white/5 py-1.5 pr-1.5 pl-4 ring-1 ring-white/15 transition-shadow focus-within:ring-2 focus-within:ring-emerald-400"
                                >
                                    <input
                                        v-model="messageForm.body"
                                        type="text"
                                        placeholder="Message the group"
                                        aria-label="Message the group"
                                        class="min-w-0 flex-1 bg-transparent text-sm text-white placeholder-neutral-400 focus:outline-none"
                                    />
                                    <button
                                        type="submit"
                                        :disabled="
                                            messageForm.processing ||
                                            messageForm.body.trim() === ''
                                        "
                                        class="inline-flex shrink-0 items-center gap-1.5 rounded-full bg-brand px-4 py-2 text-sm font-semibold text-white transition-all hover:bg-brand-hover active:scale-95 disabled:opacity-50 disabled:active:scale-100 motion-reduce:transition-none"
                                    >
                                        Send
                                        <i
                                            class="ti ti-send text-base"
                                            aria-hidden="true"
                                        />
                                    </button>
                                </div>
                            </form>
                            <p
                                v-else
                                class="border-t border-white/10 px-6 py-4 text-center text-xs text-neutral-400"
                            >
                                This chat is read-only.
                            </p>
                            <p
                                v-if="messageForm.errors.body"
                                class="px-6 pb-4 text-xs text-red-400"
                            >
                                {{ messageForm.errors.body }}
                            </p>
                        </section>
                    </div>

                    <aside class="order-first min-w-0 space-y-6 lg:order-none">
                        <section
                            v-if="!event.isHost && invitation"
                            class="rounded-3xl bg-gradient-to-b from-[#0b3f32] to-neutral-950 p-6 shadow-xl ring-1 shadow-black/40 ring-emerald-400/30"
                        >
                            <template v-if="invitation.status === 'invited'">
                                <p class="mb-4 font-semibold text-white">
                                    You're invited to this event.
                                </p>
                                <div
                                    v-if="invitation.canRespond"
                                    class="grid grid-cols-2 gap-2"
                                >
                                    <Form
                                        v-bind="
                                            invitationRoutes.accept.form(
                                                event.id,
                                            )
                                        "
                                        #default="{ processing }"
                                    >
                                        <button
                                            type="submit"
                                            :disabled="processing"
                                            class="w-full rounded-full bg-emerald-500 px-3 py-2.5 text-sm font-bold text-black transition-colors hover:bg-emerald-400 disabled:opacity-60"
                                        >
                                            Accept
                                        </button>
                                    </Form>
                                    <Form
                                        v-bind="
                                            invitationRoutes.decline.form(
                                                event.id,
                                            )
                                        "
                                        #default="{ processing }"
                                    >
                                        <button
                                            type="submit"
                                            :disabled="processing"
                                            class="w-full rounded-full px-3 py-2.5 text-sm font-semibold text-white ring-1 ring-white/25 transition-colors hover:bg-white/10 disabled:opacity-60"
                                        >
                                            Decline
                                        </button>
                                    </Form>
                                </div>
                                <p v-else class="text-sm text-neutral-300">
                                    {{ rsvpClosedNote }}
                                </p>
                            </template>

                            <template v-else-if="invitation.status === 'going'">
                                <p
                                    class="mb-4 flex items-center gap-2.5 text-lg font-semibold text-white"
                                >
                                    <i
                                        class="ti ti-circle-check text-2xl text-emerald-300"
                                        aria-hidden="true"
                                    />
                                    You're going
                                </p>
                                <button
                                    v-if="invitation.canWithdraw"
                                    type="button"
                                    class="w-full rounded-full px-3 py-2.5 text-sm font-semibold text-white ring-1 ring-white/25 transition-colors hover:bg-white/10"
                                    @click="confirmLeave"
                                >
                                    Leave event
                                </button>
                                <p v-else class="text-sm text-neutral-300">
                                    {{ rsvpClosedNote }}
                                </p>
                            </template>

                            <template
                                v-else-if="invitation.status === 'waitlisted'"
                            >
                                <p
                                    class="mb-4 flex items-center gap-2.5 text-lg font-semibold text-amber-300"
                                >
                                    <i
                                        class="ti ti-hourglass text-2xl"
                                        aria-hidden="true"
                                    />
                                    <span>
                                        You're on the waitlist
                                        <template v-if="invitation.position"
                                            >&middot; #{{
                                                invitation.position
                                            }}</template
                                        >
                                    </span>
                                </p>
                                <button
                                    type="button"
                                    class="w-full rounded-full px-3 py-2.5 text-sm font-semibold text-white ring-1 ring-white/25 transition-colors hover:bg-white/10"
                                    @click="confirmLeave"
                                >
                                    Leave event
                                </button>
                            </template>

                            <template
                                v-else-if="invitation.status === 'declined'"
                            >
                                <p class="text-sm text-neutral-200">
                                    You declined this event.
                                </p>
                            </template>

                            <template
                                v-else-if="invitation.status === 'cancelled'"
                            >
                                <p class="text-sm text-neutral-200">
                                    You left this event.
                                </p>
                            </template>
                        </section>
                        <section
                            v-if="!isCustomLocation"
                            id="getting-there"
                            :class="panelClasses"
                            class="scroll-mt-4 overflow-hidden"
                        >
                            <iframe
                                v-if="mapUrl"
                                :src="mapUrl"
                                :title="`Map of ${event.location}`"
                                class="block h-52 w-full border-0 border-b border-white/10"
                                loading="lazy"
                                referrerpolicy="no-referrer-when-downgrade"
                                allowfullscreen
                            />

                            <div
                                v-else-if="!event.placeId"
                                class="flex h-40 flex-col items-center justify-center gap-1.5 border-b border-white/10 bg-white/[0.03] px-6 text-center"
                            >
                                <i
                                    class="ti ti-map-pin-off text-3xl text-neutral-500"
                                    aria-hidden="true"
                                />
                                <p class="text-sm font-medium text-neutral-200">
                                    This location isn't on the map.
                                </p>
                                <p
                                    v-if="event.canManage"
                                    class="text-xs text-neutral-500"
                                >
                                    Edit the event and pick a suggestion from
                                    the location list to add a map.
                                </p>
                                <p
                                    v-else-if="!event.isHost"
                                    class="text-xs text-neutral-500"
                                >
                                    Ask {{ event.hostName }} for the exact
                                    address.
                                </p>
                            </div>

                            <div class="p-6">
                                <h2
                                    class="text-xs font-semibold tracking-[0.2em] text-emerald-300 uppercase"
                                >
                                    Getting there
                                </h2>
                                <p
                                    class="mt-3 font-semibold break-words text-white"
                                >
                                    {{ locationTitle }}
                                </p>
                                <p
                                    v-if="locationSubtitle"
                                    class="mt-0.5 text-sm break-words text-neutral-400"
                                >
                                    {{ locationSubtitle }}
                                </p>
                                <a
                                    v-if="directionsUrl"
                                    :href="directionsUrl"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="mt-4 flex w-full items-center justify-center gap-1.5 rounded-full bg-emerald-500 px-4 py-2.5 text-sm font-semibold text-neutral-950 transition-colors hover:bg-emerald-400"
                                >
                                    <i
                                        class="ti ti-navigation text-base"
                                        aria-hidden="true"
                                    />
                                    Get directions
                                </a>
                            </div>
                        </section>

                        <section :class="panelClasses" class="p-6">
                            <div
                                class="flex items-center justify-between gap-2"
                            >
                                <h2
                                    class="text-xs font-semibold tracking-[0.2em] text-emerald-300 uppercase"
                                >
                                    Who's going
                                </h2>
                                <span
                                    v-if="spotsLeft !== null && spotsLeft > 0"
                                    class="rounded-full bg-emerald-400/10 px-2.5 py-0.5 text-xs font-medium text-emerald-300"
                                >
                                    {{ spotsLeft }}
                                    {{ spotsLeft === 1 ? 'spot' : 'spots' }}
                                    left
                                </span>
                                <span
                                    v-else-if="isFull"
                                    class="rounded-full bg-amber-400/10 px-2.5 py-0.5 text-xs font-medium text-amber-300"
                                >
                                    Full
                                </span>
                            </div>

                            <p
                                class="mt-3 flex items-baseline gap-2 text-white"
                            >
                                <span
                                    class="text-5xl leading-none font-bold tracking-tight tabular-nums"
                                    >{{ event.goingCount }}</span
                                >
                                <span class="text-lg text-neutral-400">
                                    <template v-if="event.capacity !== null"
                                        >of {{ event.capacity }} going</template
                                    >
                                    <template v-else>going</template>
                                </span>
                            </p>

                            <div
                                v-if="attendanceRatio !== null"
                                class="mt-4 h-2 overflow-hidden rounded-full bg-white/10"
                            >
                                <div
                                    class="h-full rounded-full bg-gradient-to-r from-brand to-emerald-400 shadow-[0_0_12px] shadow-emerald-400/50 transition-[width] duration-700 motion-reduce:transition-none"
                                    :style="{ width: `${attendanceRatio}%` }"
                                />
                            </div>

                            <template v-if="attendees.length > 0">
                                <div class="mt-5 flex items-center -space-x-2">
                                    <div
                                        v-for="attendee in attendees"
                                        :key="attendee.id"
                                        class="relative flex size-11 items-center justify-center rounded-full bg-gradient-to-br text-sm font-semibold text-white ring-3 ring-neutral-950 transition-transform duration-200 hover:z-10 hover:-translate-y-1 motion-reduce:transition-none"
                                        :class="avatarGradient(attendee.id)"
                                        :title="`${attendee.firstName} ${attendee.lastName}`"
                                    >
                                        {{
                                            initials(
                                                attendee.firstName,
                                                attendee.lastName,
                                            )
                                        }}
                                    </div>
                                    <div
                                        v-if="otherAttendeesCount > 0"
                                        class="relative flex size-11 items-center justify-center rounded-full bg-neutral-800 text-sm font-semibold text-white ring-3 ring-neutral-950"
                                    >
                                        +{{ otherAttendeesCount }}
                                    </div>
                                </div>

                                <button
                                    type="button"
                                    :disabled="loadingEveryone"
                                    class="group/all mt-5 flex w-full items-center justify-center gap-1.5 rounded-full bg-white/5 px-4 py-2.5 text-sm font-semibold text-white ring-1 ring-white/15 transition-all hover:bg-white/10 hover:ring-emerald-400/50 active:scale-[0.98] disabled:opacity-60 motion-reduce:transition-none"
                                    @click="openEveryone"
                                >
                                    {{
                                        loadingEveryone
                                            ? 'Loading…'
                                            : 'See everyone'
                                    }}
                                    <i
                                        class="ti ti-arrow-right text-base transition-transform group-hover/all:translate-x-0.5 motion-reduce:transition-none"
                                        aria-hidden="true"
                                    />
                                </button>
                            </template>
                            <p v-else class="mt-4 text-sm text-neutral-400">
                                No one's confirmed yet.
                            </p>
                        </section>
                    </aside>
                </div>
            </div>
        </div>

        <div
            v-if="showingEveryone && everyoneGoing"
            class="fixed inset-0 z-20 flex items-center justify-center bg-black/70 p-4"
            @click.self="showingEveryone = false"
        >
            <div
                role="dialog"
                aria-modal="true"
                aria-labelledby="everyone-going-title"
                class="flex max-h-[80vh] w-full max-w-md flex-col overflow-hidden rounded-3xl bg-gradient-to-b from-neutral-900 to-neutral-950 shadow-2xl ring-1 shadow-black ring-white/15"
            >
                <div
                    class="flex items-center justify-between gap-3 border-b border-white/10 px-6 py-4"
                >
                    <h2
                        id="everyone-going-title"
                        class="text-lg font-semibold text-white"
                    >
                        Everyone going
                        <span class="ml-1 font-normal text-neutral-400">{{
                            everyoneGoing.length
                        }}</span>
                    </h2>
                    <button
                        type="button"
                        aria-label="Close"
                        class="flex size-9 items-center justify-center rounded-full text-neutral-300 transition-colors hover:bg-white/10 hover:text-white"
                        @click="showingEveryone = false"
                    >
                        <i class="ti ti-x text-lg" aria-hidden="true" />
                    </button>
                </div>

                <ul class="overflow-y-auto p-3">
                    <li
                        v-for="person in everyoneGoing"
                        :key="person.id"
                        class="flex items-center gap-3 rounded-2xl px-3 py-2 transition-colors hover:bg-white/5"
                    >
                        <div
                            class="flex size-10 shrink-0 items-center justify-center rounded-full bg-gradient-to-br text-sm font-semibold text-white"
                            :class="avatarGradient(person.id)"
                            aria-hidden="true"
                        >
                            {{ initials(person.firstName, person.lastName) }}
                        </div>
                        <span class="min-w-0 truncate text-white"
                            >{{ person.firstName }} {{ person.lastName }}</span
                        >
                    </li>
                </ul>
            </div>
        </div>

        <EditEventModal
            v-if="editing"
            :event="event"
            :cover-presets="coverPresets"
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

<style scoped>
.backdrop-enter-active,
.backdrop-leave-active {
    transition: opacity 900ms ease;
}

.backdrop-enter-from,
.backdrop-leave-to {
    opacity: 0;
}

@media (prefers-reduced-motion: reduce) {
    .backdrop-enter-active,
    .backdrop-leave-active {
        transition: none;
    }
}
</style>
