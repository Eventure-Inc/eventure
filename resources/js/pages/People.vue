<script setup lang="ts">
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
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

const nothingMatches = computed(
    () =>
        filteredIncoming.value.length === 0 &&
        filteredOutgoing.value.length === 0 &&
        filteredConnections.value.length === 0,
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

/** The invite link without its scheme, for display. */
const displayedInviteLink = computed(() =>
    props.inviteLink.replace(/^https?:\/\//, ''),
);

const copied = ref(false);

async function copyInviteLink() {
    try {
        await navigator.clipboard.writeText(props.inviteLink);
        copied.value = true;
        setTimeout(() => (copied.value = false), 2000);
    } catch {
        // Clipboard access can be denied; the link is still shown on the page.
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
        <div class="shell pt-8 sm:pt-12">
            <PageHeader eyebrow="Your circle" title="People">
                <template #subtitle>
                    <span class="text-white tabular-nums">{{
                        counts.connections
                    }}</span>
                    {{
                        counts.connections === 1 ? 'connection' : 'connections'
                    }}
                    <template v-if="counts.incomingRequests > 0">
                        ·
                        <span class="text-emerald-300 tabular-nums"
                            >{{ counts.incomingRequests }}
                            {{
                                counts.incomingRequests === 1
                                    ? 'request'
                                    : 'requests'
                            }}
                            waiting</span
                        >
                    </template>
                </template>
            </PageHeader>

            <div
                v-if="status"
                class="mt-6 flex items-center gap-2 rounded-2xl bg-emerald-400/10 px-4 py-3 text-sm text-emerald-200 ring-1 ring-emerald-300/20"
                role="status"
            >
                <i class="ti ti-circle-check text-lg" aria-hidden="true" />
                {{ status }}
            </div>

            <div
                class="mt-8 grid grid-cols-1 gap-8 lg:grid-cols-[22rem_minmax(0,1fr)] xl:gap-10 2xl:grid-cols-[24rem_minmax(0,1fr)]"
            >
                <aside class="lg:sticky lg:top-24 lg:self-start">
                    <div class="relative overflow-hidden surface p-5">
                        <div
                            class="pointer-events-none absolute -top-20 -right-16 size-48 rounded-full bg-emerald-500/15 blur-3xl"
                            aria-hidden="true"
                        />

                        <div class="relative">
                            <span
                                class="flex size-11 items-center justify-center rounded-2xl bg-gradient-to-br from-emerald-300 to-teal-600 text-neutral-950 shadow-lg shadow-emerald-500/20"
                                aria-hidden="true"
                            >
                                <i class="ti ti-user-plus text-xl" />
                            </span>
                            <h2 class="mt-4 text-lg font-semibold text-white">
                                Grow your circle
                            </h2>
                            <p class="mt-1 text-sm text-neutral-400">
                                Connections are who you can invite to events.
                            </p>

                            <Form
                                v-bind="store.form()"
                                reset-on-success
                                #default="{ errors, processing }"
                                class="mt-5"
                            >
                                <label
                                    for="connect-email"
                                    class="mb-1.5 block text-xs font-medium text-neutral-400"
                                    >Add someone by email</label
                                >
                                <div class="flex gap-2">
                                    <input
                                        id="connect-email"
                                        type="email"
                                        name="email"
                                        required
                                        placeholder="name@example.com"
                                        autocomplete="off"
                                        class="field"
                                    />
                                    <button
                                        type="submit"
                                        :disabled="processing"
                                        class="btn shrink-0 btn-primary px-3.5"
                                        aria-label="Send"
                                    >
                                        <i
                                            :class="[
                                                'ti text-lg',
                                                processing
                                                    ? 'ti-loader-2 animate-spin'
                                                    : 'ti-send',
                                            ]"
                                            aria-hidden="true"
                                        />
                                    </button>
                                </div>
                                <p
                                    v-if="errors.email"
                                    class="mt-1.5 text-xs text-red-400"
                                >
                                    {{ errors.email }}
                                </p>
                                <p class="mt-2 text-xs text-neutral-500">
                                    If they have an account, they get a
                                    connection request. If not, they get an
                                    invite to join.
                                </p>
                            </Form>

                            <div class="mt-5 border-t border-white/[0.06] pt-5">
                                <p
                                    class="mb-1.5 text-xs font-medium text-neutral-400"
                                >
                                    Or share your invite link
                                </p>
                                <button
                                    type="button"
                                    class="group/link flex w-full items-center gap-2 rounded-xl bg-black/35 px-3.5 py-2.5 text-left ring-1 ring-white/10 transition hover:ring-emerald-300/40 focus-visible:outline-2 focus-visible:outline-emerald-300"
                                    :aria-label="
                                        copied
                                            ? 'Invite link copied'
                                            : 'Copy your invite link'
                                    "
                                    @click="copyInviteLink"
                                >
                                    <i
                                        class="ti ti-link text-neutral-500"
                                        aria-hidden="true"
                                    />
                                    <span
                                        class="min-w-0 flex-1 truncate font-mono text-xs text-neutral-200"
                                        >{{ displayedInviteLink }}</span
                                    >
                                    <span
                                        class="inline-flex shrink-0 items-center gap-1 text-xs font-semibold transition-colors"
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
                                        {{ copied ? 'Copied' : 'Copy' }}
                                    </span>
                                </button>
                                <p class="mt-2 text-xs text-neutral-500">
                                    Anyone who signs up with your link arrives
                                    as a connection request.
                                </p>
                            </div>

                            <Link
                                v-if="unacceptedInviteCount > 0"
                                :href="invites()"
                                class="mt-5 flex items-center justify-between gap-3 rounded-xl bg-white/[0.03] px-3.5 py-3 text-sm ring-1 ring-white/[0.08] transition hover:bg-white/[0.06]"
                            >
                                <span class="flex items-center gap-2">
                                    <i
                                        class="ti ti-mail-forward text-neutral-500"
                                        aria-hidden="true"
                                    />
                                    <span class="text-neutral-300">
                                        {{ unacceptedInviteCount }}
                                        {{
                                            unacceptedInviteCount === 1
                                                ? "email invite hasn't"
                                                : "email invites haven't"
                                        }}
                                        been accepted
                                    </span>
                                </span>
                                <i
                                    class="ti ti-chevron-right text-neutral-500"
                                    aria-hidden="true"
                                />
                            </Link>
                        </div>
                    </div>
                </aside>

                <section aria-label="Your people">
                    <div class="relative">
                        <i
                            class="ti ti-search pointer-events-none absolute top-1/2 left-3.5 -translate-y-1/2 text-lg text-neutral-500"
                            aria-hidden="true"
                        />
                        <input
                            v-model="search"
                            type="search"
                            placeholder="Search your people"
                            aria-label="Search your people"
                            class="field py-3 pl-10"
                        />
                    </div>

                    <EmptyState
                        v-if="nothingMatches"
                        class="mt-6"
                        :icon="search ? 'search-off' : 'users-group'"
                        :title="
                            search
                                ? 'No one matches your search'
                                : 'Your circle starts here'
                        "
                        :description="
                            search
                                ? 'Try a different name.'
                                : 'Add someone by email or share your invite link to start connecting.'
                        "
                    />

                    <template v-else>
                        <div v-if="filteredIncoming.length > 0" class="mt-6">
                            <h3
                                class="mb-2 flex items-center gap-2 px-1 text-xs font-semibold tracking-wider text-neutral-500 uppercase"
                            >
                                Requests
                                <span
                                    class="rounded-full bg-emerald-400/15 px-1.5 text-emerald-200 tabular-nums"
                                    >{{ filteredIncoming.length }}</span
                                >
                            </h3>
                            <div class="grid grid-cols-1 gap-3 xl:grid-cols-2">
                                <PersonListItem
                                    v-for="person in filteredIncoming"
                                    :key="`incoming-${person.connectionId}`"
                                    v-bind="person"
                                    tinted
                                    card
                                    :subtitle="incomingSubtitle(person)"
                                    :seed="person.connectionId"
                                >
                                    <template #actions>
                                        <Form
                                            v-bind="
                                                accept.form(person.connectionId)
                                            "
                                            #default="{ processing }"
                                        >
                                            <button
                                                type="submit"
                                                :disabled="processing"
                                                class="btn btn-primary px-3 py-1.5"
                                            >
                                                <i
                                                    class="ti ti-check"
                                                    aria-hidden="true"
                                                />
                                                Accept
                                            </button>
                                        </Form>
                                        <Form
                                            v-bind="
                                                decline.form(
                                                    person.connectionId,
                                                )
                                            "
                                            #default="{ processing }"
                                        >
                                            <button
                                                type="submit"
                                                :disabled="processing"
                                                class="btn btn-ghost px-3 py-1.5"
                                            >
                                                Decline
                                            </button>
                                        </Form>
                                    </template>
                                </PersonListItem>
                            </div>
                        </div>

                        <div v-if="filteredOutgoing.length > 0" class="mt-6">
                            <h3
                                class="mb-2 flex items-center gap-2 px-1 text-xs font-semibold tracking-wider text-neutral-500 uppercase"
                            >
                                Sent
                                <span
                                    class="rounded-full bg-white/5 px-1.5 text-neutral-400 tabular-nums"
                                    >{{ filteredOutgoing.length }}</span
                                >
                            </h3>
                            <div class="space-y-0.5 surface p-1.5">
                                <PersonListItem
                                    v-for="person in filteredOutgoing"
                                    :key="`outgoing-${person.connectionId}`"
                                    v-bind="person"
                                    :subtitle="outgoingSubtitle(person)"
                                    :seed="person.connectionId"
                                >
                                    <template #actions>
                                        <span
                                            class="hidden items-center gap-1 rounded-full bg-white/5 px-2 py-0.5 text-[11px] text-neutral-400 sm:inline-flex"
                                        >
                                            <i
                                                class="ti ti-clock"
                                                aria-hidden="true"
                                            />
                                            Pending
                                        </span>
                                        <Form
                                            v-bind="
                                                cancel.form(person.connectionId)
                                            "
                                            #default="{ processing }"
                                        >
                                            <button
                                                type="submit"
                                                :disabled="processing"
                                                class="btn btn-ghost px-3 py-1.5"
                                            >
                                                Cancel
                                            </button>
                                        </Form>
                                    </template>
                                </PersonListItem>
                            </div>
                        </div>

                        <div v-if="filteredConnections.length > 0" class="mt-6">
                            <h3
                                class="mb-2 flex items-center gap-2 px-1 text-xs font-semibold tracking-wider text-neutral-500 uppercase"
                            >
                                Connections
                                <span
                                    class="rounded-full bg-white/5 px-1.5 text-neutral-400 tabular-nums"
                                    >{{ filteredConnections.length }}</span
                                >
                            </h3>
                            <div
                                class="grid grid-cols-1 gap-3 sm:grid-cols-2 2xl:grid-cols-3"
                            >
                                <PersonListItem
                                    v-for="person in filteredConnections"
                                    :key="`connection-${person.connectionId}`"
                                    v-bind="person"
                                    :seed="person.connectionId"
                                    card
                                >
                                    <template #actions>
                                        <div class="relative" data-person-menu>
                                            <button
                                                type="button"
                                                class="flex size-9 items-center justify-center rounded-full text-neutral-500 transition-colors hover:bg-white/[0.08] hover:text-white focus-visible:outline-2 focus-visible:outline-emerald-300"
                                                :class="{
                                                    'bg-white/[0.08] text-white':
                                                        openMenuId ===
                                                        person.connectionId,
                                                }"
                                                :aria-label="`Options for ${person.firstName}`"
                                                :aria-expanded="
                                                    openMenuId ===
                                                    person.connectionId
                                                "
                                                @click="
                                                    openMenuId =
                                                        openMenuId ===
                                                        person.connectionId
                                                            ? null
                                                            : person.connectionId
                                                "
                                            >
                                                <i
                                                    class="ti ti-dots text-lg"
                                                    aria-hidden="true"
                                                />
                                            </button>
                                            <div
                                                v-if="
                                                    openMenuId ===
                                                    person.connectionId
                                                "
                                                class="absolute top-full right-0 z-10 mt-1 w-52 animate-pop rounded-2xl bg-graphite-900/95 p-1.5 shadow-2xl ring-1 shadow-black/60 ring-white/10 backdrop-blur-xl"
                                            >
                                                <button
                                                    type="button"
                                                    class="flex w-full items-center gap-2.5 rounded-xl px-2.5 py-2 text-left text-sm text-red-300 transition-colors hover:bg-red-500/10"
                                                    @click="
                                                        confirmRemoval(
                                                            person.connectionId,
                                                        )
                                                    "
                                                >
                                                    <i
                                                        class="ti ti-user-minus"
                                                        aria-hidden="true"
                                                    />
                                                    Remove connection
                                                </button>
                                            </div>
                                        </div>
                                    </template>
                                </PersonListItem>
                            </div>
                        </div>
                    </template>
                </section>
            </div>
        </div>

        <ConfirmDialog
            :open="removingConnection !== undefined"
            title="Remove connection?"
            confirm-label="Remove connection"
            processing-label="Removing…"
            :processing="removeForm.processing"
            icon="user-minus"
            @confirm="removeConnection"
            @cancel="cancelRemoval"
        >
            Remove
            <span class="font-semibold">{{
                removingConnection?.firstName
            }}</span
            >? This won't affect any events you've already scheduled together.
        </ConfirmDialog>
    </AppLayout>
</template>
