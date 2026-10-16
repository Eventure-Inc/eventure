<script setup lang="ts">
import { eventBadges } from '@/lib/eventBadges';
import { initials } from '@/lib/utils';
import { destroy, store } from '@/routes/events/invitations';
import type {
    EventDetail,
    EventInvitationStatus,
    EventInviteeRow,
    InviteableConnection,
} from '@/types';
import { router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps<{
    event: EventDetail;
    invitees: EventInviteeRow[];
    inviteableConnections: InviteableConnection[];
}>();

const emit = defineEmits<{
    close: [];
}>();

const inputClasses =
    'w-full rounded-md border border-neutral-700 bg-neutral-950 px-3 py-2 text-sm text-white placeholder-neutral-500 focus:border-brand focus:ring-1 focus:ring-brand focus:outline-none';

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
        class="fixed inset-0 z-20 flex items-start justify-center overflow-y-auto bg-black/60 p-4"
        @click.self="emit('close')"
    >
        <div class="my-8 w-full max-w-2xl space-y-3">
            <h2 class="text-xl font-semibold text-white">Manage invitations</h2>

            <section
                class="rounded-xl border border-neutral-800 bg-neutral-900 p-4"
            >
                <h3 class="mb-2 text-sm font-medium text-white">
                    Who's invited
                </h3>

                <p
                    v-if="sortedInvitees.length === 0"
                    class="text-sm text-neutral-500"
                >
                    Nobody's been invited yet.
                </p>
                <div
                    v-else
                    class="max-h-72 overflow-y-auto rounded-lg border border-neutral-800"
                >
                    <div
                        v-for="row in sortedInvitees"
                        :key="row.userId"
                        class="flex items-center gap-3 border-b border-neutral-800 px-3 py-2 last:border-b-0"
                    >
                        <span
                            class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-neutral-800 text-xs text-neutral-300"
                        >
                            {{ initials(row.firstName, row.lastName) }}
                        </span>
                        <span class="flex-1 truncate text-sm text-white"
                            >{{ row.firstName }} {{ row.lastName }}</span
                        >
                        <span
                            class="shrink-0 rounded-md px-2 py-0.5 text-xs"
                            :class="eventBadges[row.status].classes"
                        >
                            {{ eventBadges[row.status].label }}
                            <template v-if="row.status === 'waitlisted'">
                                · #{{ row.position }}
                            </template>
                        </span>
                        <button
                            v-if="row.status === 'invited'"
                            type="button"
                            class="shrink-0 text-xs text-neutral-400 hover:text-neutral-200"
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
                            class="shrink-0 text-xs text-red-400 hover:text-red-300"
                            @click="confirmRemove(row)"
                        >
                            Remove
                        </button>
                    </div>
                </div>
            </section>

            <section
                class="rounded-xl border border-neutral-800 bg-neutral-900 p-4"
            >
                <div class="mb-2 flex items-center justify-between">
                    <h3 class="text-sm font-medium text-white">
                        Invite more people
                    </h3>
                    <span class="text-xs text-neutral-500">
                        {{ inviteForm.invitee_ids.length }} of
                        {{ inviteableConnections.length }} selected
                    </span>
                </div>

                <p
                    v-if="inviteableConnections.length === 0"
                    class="text-sm text-neutral-500"
                >
                    Everyone you can invite is already on the list.
                </p>

                <template v-else>
                    <input
                        v-model="search"
                        type="search"
                        placeholder="Filter your connections"
                        :class="inputClasses"
                    />
                    <div
                        class="mt-2 max-h-72 overflow-y-auto rounded-lg border border-neutral-800"
                    >
                        <label
                            v-for="person in visibleConnections"
                            :key="person.id"
                            class="flex cursor-pointer items-center gap-3 border-b border-neutral-800 px-3 py-2 last:border-b-0"
                            :class="
                                inviteForm.invitee_ids.includes(person.id)
                                    ? 'bg-blue-950/50'
                                    : ''
                            "
                        >
                            <input
                                v-model="inviteForm.invitee_ids"
                                type="checkbox"
                                :value="person.id"
                            />
                            <span
                                class="flex h-7 w-7 items-center justify-center rounded-full bg-neutral-800 text-xs text-neutral-300"
                            >
                                {{
                                    initials(person.firstName, person.lastName)
                                }}
                            </span>
                            <span class="text-sm text-white">{{
                                fullName(person)
                            }}</span>
                        </label>
                    </div>
                </template>
                <p
                    v-if="inviteForm.errors.invitee_ids"
                    class="mt-1 text-xs text-red-400"
                >
                    {{ inviteForm.errors.invitee_ids }}
                </p>

                <div class="mt-3 flex justify-end">
                    <button
                        type="button"
                        :disabled="
                            inviteForm.processing ||
                            inviteForm.invitee_ids.length === 0
                        "
                        class="rounded-md bg-brand px-4 py-2 text-sm font-medium text-white transition-colors hover:bg-brand-hover disabled:opacity-60"
                        @click="submitInvite"
                    >
                        Send invitations
                    </button>
                </div>
            </section>

            <div class="flex justify-end">
                <button
                    type="button"
                    class="text-sm text-neutral-400 hover:text-white"
                    @click="emit('close')"
                >
                    Close
                </button>
            </div>
        </div>
    </div>

    <Teleport to="body">
        <div
            v-if="confirming"
            class="fixed inset-0 z-30 flex items-center justify-center bg-black/60 p-4"
            @click.self="cancelConfirm"
        >
            <div
                class="w-full max-w-md rounded-xl border border-neutral-800 bg-neutral-900 p-6"
            >
                <h2 class="mb-2 text-base font-medium text-white">
                    {{
                        confirming.kind === 'revoke'
                            ? 'Revoke invitation'
                            : 'Remove from event'
                    }}
                </h2>
                <p class="mb-4 text-sm text-neutral-400">
                    <template v-if="confirming.kind === 'revoke'">
                        Revoke {{ confirming.row.firstName }}
                        {{ confirming.row.lastName }}'s invitation to this
                        event? They'll be notified, and you can invite them
                        again later if you change your mind.
                    </template>
                    <template v-else>
                        Remove {{ confirming.row.firstName }}
                        {{ confirming.row.lastName }} from this event? If
                        there's a waitlist, their spot will go to the next
                        person in line.
                    </template>
                </p>

                <div class="flex justify-end gap-3">
                    <button
                        type="button"
                        class="rounded-md border border-neutral-700 px-4 py-2 text-sm font-medium text-neutral-300 transition-colors hover:bg-neutral-800"
                        @click="cancelConfirm"
                    >
                        Never mind
                    </button>
                    <button
                        type="button"
                        :disabled="removeForm.processing"
                        class="rounded-md bg-red-700 px-4 py-2 text-sm font-medium text-white transition-colors hover:bg-red-600 disabled:opacity-60"
                        @click="performConfirmedAction"
                    >
                        {{
                            removeForm.processing
                                ? confirming.kind === 'revoke'
                                    ? 'Revoking…'
                                    : 'Removing…'
                                : confirming.kind === 'revoke'
                                  ? 'Revoke'
                                  : 'Remove'
                        }}
                    </button>
                </div>
            </div>
        </div>
    </Teleport>
</template>
