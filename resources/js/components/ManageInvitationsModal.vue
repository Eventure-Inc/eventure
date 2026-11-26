<script setup lang="ts">
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import UserAvatar from '@/components/UserAvatar.vue';
import { eventBadges } from '@/lib/eventBadges';
import { destroy, store } from '@/routes/events/invitations';
import type {
    EventDetail,
    EventInvitationStatus,
    EventInviteeRow,
    InviteableConnection,
} from '@/types';
import { router, useForm } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref } from 'vue';

const props = defineProps<{
    event: EventDetail;
    invitees: EventInviteeRow[];
    inviteableConnections: InviteableConnection[];
}>();

const emit = defineEmits<{
    close: [];
}>();

const sectionClasses = 'surface p-5 sm:p-6';
const sectionHeadingClasses =
    'flex items-center gap-2 text-sm font-semibold text-white';

/**
 * Escape closes the dialog, unless a confirmation is open (it handles
 * its own Escape) or focus is in the search field, where Escape clears it.
 */
function onKeydown(event: KeyboardEvent) {
    const target = event.target as HTMLElement | null;
    const isTyping = target !== null && target.tagName === 'INPUT';

    if (
        event.key === 'Escape' &&
        confirming.value === null &&
        !isTyping &&
        !event.defaultPrevented
    ) {
        emit('close');
    }
}

onMounted(() => document.addEventListener('keydown', onKeydown));
onUnmounted(() => document.removeEventListener('keydown', onKeydown));

function refreshRoster() {
    router.reload({
        only: ['invitees', 'inviteableConnections'],
    });
}

const statusOrder: Record<EventInvitationStatus, number> = {
    going: 0,
    waitlisted: 1,
    invited: 2,
    declined: 3,
    cancelled: 4,
};

const sortedInvitees = computed(() =>
    [...props.invitees].sort((a, b) => {
        const order = statusOrder[a.status] - statusOrder[b.status];

        return order !== 0
            ? order
            : `${a.firstName} ${a.lastName}`.localeCompare(
                  `${b.firstName} ${b.lastName}`,
              );
    }),
);

type PendingAction = { row: EventInviteeRow; kind: 'revoke' | 'remove' };

const removeForm = useForm({});
const confirming = ref<PendingAction | null>(null);

function confirmRevoke(row: EventInviteeRow) {
    confirming.value = { row, kind: 'revoke' };
}

function confirmRemove(row: EventInviteeRow) {
    confirming.value = { row, kind: 'remove' };
}

function cancelConfirm() {
    confirming.value = null;
}

function performConfirmedAction() {
    if (confirming.value === null) {
        return;
    }

    removeForm.delete(
        destroy.url([props.event.id, confirming.value.row.userId]),
        {
            preserveScroll: true,
            onSuccess: () => {
                confirming.value = null;
                refreshRoster();
            },
        },
    );
}

const inviteForm = useForm({
    invitee_ids: [] as number[],
});

const search = ref('');

function fullName(person: InviteableConnection): string {
    return person.displayName ?? `${person.firstName} ${person.lastName}`;
}

const visibleConnections = computed(() => {
    const term = search.value.trim().toLowerCase();

    return props.inviteableConnections
        .filter((person) => fullName(person).toLowerCase().includes(term))
        .sort(
            (a, b) =>
                Number(inviteForm.invitee_ids.includes(b.id)) -
                Number(inviteForm.invitee_ids.includes(a.id)),
        );
});

function submitInvite() {
    inviteForm.post(store.url(props.event.id), {
        preserveScroll: true,
        onSuccess: () => {
            inviteForm.reset();
            refreshRoster();
        },
    });
}
</script>

<template>
    <div
        class="fixed inset-0 z-20 flex items-start justify-center overflow-y-auto bg-black/75 p-3 backdrop-blur-sm sm:p-4"
        @click.self="emit('close')"
    >
        <div
            role="dialog"
            aria-modal="true"
            aria-labelledby="manage-invitations-title"
            class="my-6 w-full max-w-2xl animate-rise space-y-3 sm:my-10"
        >
            <header class="flex items-start justify-between gap-4 px-1 pb-1">
                <div class="min-w-0">
                    <p class="eyebrow">Manage invitations</p>
                    <h2
                        id="manage-invitations-title"
                        class="mt-1.5 truncate text-2xl font-bold tracking-tight text-white"
                    >
                        {{ event.name }}
                    </h2>
                </div>
                <button
                    type="button"
                    class="flex size-9 shrink-0 items-center justify-center rounded-full text-neutral-400 transition-colors hover:bg-white/10 hover:text-white focus-visible:outline-2 focus-visible:outline-emerald-300"
                    aria-label="Close"
                    @click="emit('close')"
                >
                    <i class="ti ti-x text-xl" aria-hidden="true" />
                </button>
            </header>

            <section :class="sectionClasses">
                <div class="mb-3 flex items-center justify-between gap-3">
                    <h3 :class="sectionHeadingClasses">
                        <i
                            class="ti ti-users text-emerald-300"
                            aria-hidden="true"
                        />
                        Who's invited
                    </h3>
                    <span
                        v-if="sortedInvitees.length > 0"
                        class="text-xs text-neutral-500 tabular-nums"
                        >{{ sortedInvitees.length }}
                        {{
                            sortedInvitees.length === 1 ? 'person' : 'people'
                        }}</span
                    >
                </div>

                <p
                    v-if="sortedInvitees.length === 0"
                    class="rounded-xl bg-white/[0.03] px-4 py-6 text-center text-sm text-neutral-500 ring-1 ring-white/[0.06] ring-inset"
                >
                    Nobody's been invited yet.
                </p>
                <ul
                    v-else
                    class="max-h-72 space-y-0.5 overflow-y-auto rounded-xl bg-black/20 p-1.5 ring-1 ring-white/[0.06] ring-inset"
                >
                    <li
                        v-for="row in sortedInvitees"
                        :key="row.userId"
                        class="flex items-center gap-3 rounded-lg px-2.5 py-2 transition-colors hover:bg-white/[0.04]"
                    >
                        <UserAvatar
                            :first-name="row.firstName"
                            :last-name="row.lastName"
                            :seed="row.userId"
                            size="sm"
                        />
                        <span class="flex-1 truncate text-sm text-white"
                            >{{ row.firstName }} {{ row.lastName }}</span
                        >
                        <span
                            class="inline-flex shrink-0 items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium"
                            :class="eventBadges[row.status].classes"
                        >
                            <i
                                :class="`ti ti-${eventBadges[row.status].icon}`"
                                aria-hidden="true"
                            />
                            {{ eventBadges[row.status].label }}
                            <template v-if="row.status === 'waitlisted'">
                                · #{{ row.position }}
                            </template>
                        </span>
                        <button
                            v-if="row.status === 'invited'"
                            type="button"
                            class="btn shrink-0 btn-ghost px-2.5 py-1 text-xs"
                            @click="confirmRevoke(row)"
                        >
                            Revoke
                        </button>
                        <button
                            v-else-if="
                                row.status === 'going' ||
                                row.status === 'waitlisted'
                            "
                            type="button"
                            class="btn shrink-0 px-2.5 py-1 text-xs text-red-300 hover:bg-red-500/10 hover:text-red-200"
                            @click="confirmRemove(row)"
                        >
                            Remove
                        </button>
                    </li>
                </ul>
            </section>

            <section :class="sectionClasses">
                <div class="mb-3 flex items-center justify-between gap-3">
                    <h3 :class="sectionHeadingClasses">
                        <i
                            class="ti ti-user-plus text-emerald-300"
                            aria-hidden="true"
                        />
                        Invite more people
                    </h3>
                    <span
                        v-if="inviteableConnections.length > 0"
                        class="text-xs text-neutral-500 tabular-nums"
                    >
                        {{ inviteForm.invitee_ids.length }} of
                        {{ inviteableConnections.length }} selected
                    </span>
                </div>

                <p
                    v-if="inviteableConnections.length === 0"
                    class="rounded-xl bg-white/[0.03] px-4 py-6 text-center text-sm text-neutral-500 ring-1 ring-white/[0.06] ring-inset"
                >
                    Everyone you can invite is already on the list.
                </p>

                <template v-else>
                    <div class="relative">
                        <i
                            class="ti ti-search pointer-events-none absolute inset-y-0 left-3.5 flex items-center text-neutral-500"
                            aria-hidden="true"
                        />
                        <input
                            v-model="search"
                            type="search"
                            placeholder="Filter your connections"
                            aria-label="Filter your connections"
                            class="field pl-10"
                        />
                    </div>
                    <div
                        class="mt-2 max-h-72 space-y-0.5 overflow-y-auto rounded-xl bg-black/20 p-1.5 ring-1 ring-white/[0.06] ring-inset"
                    >
                        <label
                            v-for="person in visibleConnections"
                            :key="person.id"
                            class="flex cursor-pointer items-center gap-3 rounded-lg px-2.5 py-2 transition-colors"
                            :class="
                                inviteForm.invitee_ids.includes(person.id)
                                    ? 'bg-emerald-400/10 ring-1 ring-emerald-300/25 ring-inset'
                                    : 'hover:bg-white/[0.04]'
                            "
                        >
                            <input
                                v-model="inviteForm.invitee_ids"
                                type="checkbox"
                                :value="person.id"
                                class="size-4 rounded accent-emerald-400"
                            />
                            <UserAvatar
                                :first-name="person.firstName"
                                :last-name="person.lastName"
                                :seed="person.id"
                                size="sm"
                            />
                            <span class="truncate text-sm text-white">{{
                                fullName(person)
                            }}</span>
                        </label>
                        <p
                            v-if="visibleConnections.length === 0"
                            class="px-2.5 py-3 text-center text-sm text-neutral-500"
                        >
                            No connections match “{{ search }}”.
                        </p>
                    </div>
                </template>
                <p
                    v-if="inviteForm.errors.invitee_ids"
                    class="mt-1 text-xs text-red-400"
                >
                    {{ inviteForm.errors.invitee_ids }}
                </p>

                <div
                    v-if="inviteableConnections.length > 0"
                    class="mt-4 flex justify-end"
                >
                    <button
                        type="button"
                        :disabled="
                            inviteForm.processing ||
                            inviteForm.invitee_ids.length === 0
                        "
                        class="btn btn-primary"
                        @click="submitInvite"
                    >
                        <i
                            :class="
                                inviteForm.processing
                                    ? 'ti ti-loader-2 animate-spin'
                                    : 'ti ti-send'
                            "
                            aria-hidden="true"
                        />
                        {{
                            inviteForm.processing
                                ? 'Sending…'
                                : inviteForm.invitee_ids.length > 1
                                  ? `Send ${inviteForm.invitee_ids.length} invitations`
                                  : 'Send invitation'
                        }}
                    </button>
                </div>
            </section>

            <div class="flex justify-end px-1">
                <button
                    type="button"
                    class="btn btn-secondary"
                    @click="emit('close')"
                >
                    Done
                </button>
            </div>
        </div>
    </div>

    <ConfirmDialog
        :open="confirming !== null"
        :title="
            confirming?.kind === 'revoke'
                ? 'Revoke this invitation?'
                : 'Remove from this event?'
        "
        :confirm-label="
            confirming?.kind === 'revoke' ? 'Revoke invitation' : 'Remove'
        "
        :processing-label="
            confirming?.kind === 'revoke' ? 'Revoking…' : 'Removing…'
        "
        :processing="removeForm.processing"
        :icon="confirming?.kind === 'revoke' ? 'mail-x' : 'user-minus'"
        @confirm="performConfirmedAction"
        @cancel="cancelConfirm"
    >
        <template v-if="confirming?.kind === 'revoke'">
            Revoke
            <span class="font-semibold"
                >{{ confirming.row.firstName }}
                {{ confirming.row.lastName }}</span
            >'s invitation? They'll be notified, and you can invite them again
            later if you change your mind.
        </template>
        <template v-else-if="confirming">
            Remove
            <span class="font-semibold"
                >{{ confirming.row.firstName }}
                {{ confirming.row.lastName }}</span
            >
            from this event? If there's a waitlist, their spot will go to the
            next person in line.
        </template>
    </ConfirmDialog>
</template>
