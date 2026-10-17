<script setup lang="ts">
import PersonListItem from '@/components/PersonListItem.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { accept, cancel, decline, destroy, store } from '@/routes/connections';
import { invites } from '@/routes/people';
import type { ConnectionPerson, PeoplePageProps } from '@/types';
import { Form, Head, Link, useForm, usePoll } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref } from 'vue';

const props = defineProps<PeoplePageProps>();

/**
 * Pick up connection requests, responses, and removals made by other
 * people without a page refresh. Stand-in until these are pushed over
 * Reverb.
 */
usePoll(20_000, {
    only: [
        'incoming',
        'outgoing',
        'connections',
        'counts',
        'unacceptedInviteCount',
    ],
});

const inputClasses =
    'w-full rounded-md border border-neutral-700 bg-neutral-950 px-3 py-2 text-sm text-white placeholder-neutral-500 focus:border-brand focus:ring-brand focus:outline-none focus:ring-1';

const search = ref('');

function matchesSearch(person: ConnectionPerson): boolean {
    const term = search.value.trim().toLowerCase();

    if (term === '') {
        return true;
    }

    const haystack = [person.firstName, person.lastName, person.displayName]
        .filter(Boolean)
        .join(' ')
        .toLowerCase();

    return haystack.includes(term);
}

const filteredIncoming = computed(() => props.incoming.filter(matchesSearch));
const filteredOutgoing = computed(() => props.outgoing.filter(matchesSearch));
const filteredConnections = computed(() =>
    props.connections.filter(matchesSearch),
);

function shortDate(iso: string): string {
    return new Date(iso).toLocaleDateString(undefined, {
        month: 'short',
        day: 'numeric',
    });
}

function incomingSubtitle(person: ConnectionPerson): string {
    return person.source === 'personal_link'
        ? 'Joined with your invite link'
        : 'Wants to connect';
}

function outgoingSubtitle(person: ConnectionPerson): string {
    return `Request sent ${shortDate(person.requestedAt)}`;
}

const copied = ref(false);

async function copyInviteLink() {
    try {
        await navigator.clipboard.writeText(props.inviteLink);
        copied.value = true;
        setTimeout(() => (copied.value = false), 2000);
    } catch {
        // Clipboard access can be denied; the link is still shown in the input.
    }
}

const openMenuId = ref<number | null>(null);
const removingConnectionId = ref<number | null>(null);
const removeForm = useForm({});

const removingConnection = computed(() =>
    props.connections.find(
        (c) => c.connectionId === removingConnectionId.value,
    ),
);

function confirmRemoval(connectionId: number) {
    openMenuId.value = null;
    removingConnectionId.value = connectionId;
}

function cancelRemoval() {
    removingConnectionId.value = null;
}

function closeMenuOnOutsideClick(event: MouseEvent) {
    if (openMenuId.value === null) {
        return;
    }

    if (!(event.target as HTMLElement).closest('[data-person-menu]')) {
        openMenuId.value = null;
    }
}

onMounted(() => document.addEventListener('click', closeMenuOnOutsideClick));
onUnmounted(() =>
    document.removeEventListener('click', closeMenuOnOutsideClick),
);

function removeConnection() {
    if (removingConnectionId.value === null) {
        return;
    }

    removeForm.delete(destroy.url(removingConnectionId.value), {
        preserveScroll: true,
        onSuccess: () => (removingConnectionId.value = null),
    });
}
</script>

<template>
    <Head title="People" />

    <AppLayout>
        <div class="mx-auto max-w-2xl p-4">
            <div
                v-if="status"
                class="mb-4 rounded-md bg-brand/10 px-3 py-2 text-sm text-emerald-400"
            >
                {{ status }}
            </div>

            <h1 class="text-xl font-semibold text-white">People</h1>
            <p class="mt-1 mb-6 text-sm text-neutral-400">
                {{ counts.connections }} connections ·
                {{ counts.incomingRequests }} requests waiting
            </p>

            <div
                class="rounded-xl border border-neutral-800 bg-neutral-900 p-5"
            >
                <h2 class="mb-3 text-sm font-medium text-white">
                    Add someone by email
                </h2>

                <Form
                    v-bind="store.form()"
                    reset-on-success
                    #default="{ errors, processing }"
                    class="flex items-start gap-2"
                >
                    <div class="flex-1">
                        <input
                            type="email"
                            name="email"
                            required
                            placeholder="name@example.com"
                            :class="inputClasses"
                        />
                        <p
                            v-if="errors.email"
                            class="mt-1 text-xs text-red-400"
                        >
                            {{ errors.email }}
                        </p>
                    </div>
                    <button
                        type="submit"
                        :disabled="processing"
                        class="rounded-md bg-brand px-4 py-2 text-sm font-medium text-white transition-colors hover:bg-brand-hover disabled:opacity-60"
                    >
                        Send
                    </button>
                </Form>
                <p class="mt-2 text-xs text-neutral-500">
                    If they have an account, they get a connection request. If
                    not, they get an invite to join.
                </p>

                <div class="mt-4 border-t border-neutral-800 pt-4">
                    <p class="mb-1.5 text-xs text-neutral-500">
                        Or share your invite link
                    </p>
                    <div class="flex items-center justify-between gap-3">
                        <span class="truncate text-sm text-neutral-300">{{
                            inviteLink
                        }}</span>
                        <button
                            type="button"
                            class="shrink-0 text-sm font-medium text-blue-400 hover:text-blue-300"
                            @click="copyInviteLink"
                        >
                            {{ copied ? 'Copied!' : 'Copy link' }}
                        </button>
                    </div>
                    <p class="mt-1 text-xs text-neutral-500">
                        Anyone who signs up with your link arrives as a
                        connection request.
                    </p>
                </div>

                <div
                    v-if="unacceptedInviteCount > 0"
                    class="mt-4 flex items-center justify-between border-t border-neutral-800 pt-4"
                >
                    <p class="text-xs text-neutral-500">
                        {{ unacceptedInviteCount }}
                        {{
                            unacceptedInviteCount === 1
                                ? "email invite hasn't"
                                : "email invites haven't"
                        }}
                        been accepted yet
                    </p>
                    <Link
                        :href="invites()"
                        class="shrink-0 text-sm font-medium text-blue-400 hover:text-blue-300"
                        >View</Link
                    >
                </div>
            </div>

            <div class="mt-4">
                <input
                    v-model="search"
                    type="search"
                    placeholder="Search your people"
                    :class="inputClasses"
                />
            </div>

            <div
                v-if="
                    filteredIncoming.length === 0 &&
                    filteredOutgoing.length === 0 &&
                    filteredConnections.length === 0
                "
                class="mt-4 rounded-xl border border-neutral-800 bg-neutral-900 p-6 text-center text-sm text-neutral-500"
            >
                <template v-if="search">No one matches your search.</template>
                <template v-else
                    >Add someone by email above to start connecting.</template
                >
            </div>

            <div
                v-else
                class="mt-4 rounded-xl border border-neutral-800 bg-neutral-900"
            >
                <PersonListItem
                    v-for="person in filteredIncoming"
                    :key="`incoming-${person.connectionId}`"
                    v-bind="person"
                    tinted
                    :subtitle="incomingSubtitle(person)"
                    :seed="person.connectionId"
                >
                    <template #actions>
                        <Form
                            v-bind="accept.form(person.connectionId)"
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
                            v-bind="decline.form(person.connectionId)"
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
                    </template>
                </PersonListItem>

                <PersonListItem
                    v-for="person in filteredOutgoing"
                    :key="`outgoing-${person.connectionId}`"
                    v-bind="person"
                    :subtitle="outgoingSubtitle(person)"
                    :seed="person.connectionId"
                >
                    <template #actions>
                        <Form
                            v-bind="cancel.form(person.connectionId)"
                            #default="{ processing }"
                        >
                            <button
                                type="submit"
                                :disabled="processing"
                                class="px-2 py-1.5 text-sm text-neutral-400 hover:text-neutral-200 disabled:opacity-60"
                            >
                                Cancel
                            </button>
                        </Form>
                    </template>
                </PersonListItem>

                <PersonListItem
                    v-for="person in filteredConnections"
                    :key="`connection-${person.connectionId}`"
                    v-bind="person"
                    :seed="person.connectionId"
                >
                    <template #actions>
                        <div class="relative" data-person-menu>
                            <button
                                type="button"
                                class="px-2 py-1.5 text-sm text-neutral-400 hover:text-neutral-200"
                                @click="
                                    openMenuId =
                                        openMenuId === person.connectionId
                                            ? null
                                            : person.connectionId
                                "
                            >
                                &hellip;
                            </button>
                            <div
                                v-if="openMenuId === person.connectionId"
                                class="absolute top-full right-0 z-10 mt-1 w-44 rounded-md border border-neutral-800 bg-neutral-900 py-1 shadow-lg"
                            >
                                <button
                                    type="button"
                                    class="block w-full px-3 py-2 text-left text-sm text-red-400 hover:bg-neutral-800"
                                    @click="confirmRemoval(person.connectionId)"
                                >
                                    Remove connection
                                </button>
                            </div>
                        </div>
                    </template>
                </PersonListItem>
            </div>
        </div>

        <Teleport to="body">
            <div
                v-if="removingConnection"
                class="fixed inset-0 z-20 flex items-center justify-center bg-black/60 p-4"
                @click.self="cancelRemoval"
            >
                <div
                    class="w-full max-w-md rounded-xl border border-neutral-800 bg-neutral-900 p-6"
                >
                    <h2 class="mb-2 text-base font-medium text-white">
                        Remove connection
                    </h2>
                    <p class="mb-4 text-sm text-neutral-400">
                        Remove {{ removingConnection.firstName }}? This won't
                        affect any events you've already scheduled together.
                    </p>

                    <div class="flex justify-end gap-3">
                        <button
                            type="button"
                            class="rounded-md border border-neutral-700 px-4 py-2 text-sm font-medium text-neutral-300 transition-colors hover:bg-neutral-800"
                            @click="cancelRemoval"
                        >
                            Cancel
                        </button>
                        <button
                            type="button"
                            :disabled="removeForm.processing"
                            class="rounded-md bg-red-700 px-4 py-2 text-sm font-medium text-white transition-colors hover:bg-red-600 disabled:opacity-60"
                            @click="removeConnection"
                        >
                            {{
                                removeForm.processing
                                    ? 'Removing…'
                                    : 'Remove connection'
                            }}
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>
    </AppLayout>
</template>
