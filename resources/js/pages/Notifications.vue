<script setup lang="ts">
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { show as showEvent } from '@/routes/events';
import { index as peopleIndex } from '@/routes/people';
import type { NotificationsPageProps } from '@/types';
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps<NotificationsPageProps>();

const isEmpty = computed(
    () =>
        props.connectionRequests.length === 0 && props.invitations.length === 0,
);

const sectionHeadingClasses =
    'mb-3 flex items-center gap-2 text-xl font-semibold tracking-tight text-white';
const rowClasses =
    'group/row flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm text-neutral-200 transition-colors hover:bg-white/[0.05] hover:text-white focus-visible:outline-2 focus-visible:outline-emerald-300';
const badgeClasses =
    'flex size-9 shrink-0 items-center justify-center rounded-xl bg-emerald-400/10 text-emerald-300 ring-1 ring-emerald-300/20';
</script>

<template>
    <Head title="Notifications" />

    <AppLayout>
        <div class="shell pt-8 pb-16 sm:pt-12">
            <PageHeader
                class="mx-auto max-w-2xl"
                eyebrow="Inbox"
                title="Notification log"
                subtitle="Things you dismissed from the bell that are still waiting on you."
            />

            <div class="mx-auto mt-8 max-w-2xl space-y-10 sm:mt-10">
                <EmptyState
                    v-if="isEmpty"
                    icon="bell-check"
                    title="You're all caught up"
                    description="Anything you dismiss from the bell that still needs a reply will wait here."
                    class="animate-rise"
                />

                <template v-else>
                    <section aria-labelledby="requests-heading">
                        <h2
                            id="requests-heading"
                            :class="sectionHeadingClasses"
                        >
                            Connection requests
                            <span
                                v-if="connectionRequests.length > 0"
                                class="rounded-full bg-emerald-400/15 px-2 text-xs font-semibold text-emerald-200 tabular-nums"
                                >{{ connectionRequests.length }}</span
                            >
                        </h2>
                        <p
                            v-if="connectionRequests.length === 0"
                            class="animate-rise surface px-5 py-4 text-sm text-neutral-500"
                        >
                            Nothing dismissed here.
                        </p>
                        <ul
                            v-else
                            class="animate-rise space-y-0.5 surface p-1.5"
                        >
                            <li
                                v-for="request in connectionRequests"
                                :key="request.id"
                            >
                                <Link :href="peopleIndex()" :class="rowClasses">
                                    <span
                                        :class="badgeClasses"
                                        aria-hidden="true"
                                    >
                                        <i class="ti ti-user-plus text-lg" />
                                    </span>
                                    <span class="min-w-0 flex-1 truncate">
                                        <span
                                            class="font-semibold text-white"
                                            >{{ request.name }}</span
                                        >
                                        wants to connect
                                    </span>
                                    <i
                                        class="ti ti-chevron-right text-neutral-600 transition-transform group-hover/row:translate-x-0.5 group-hover/row:text-neutral-300"
                                        aria-hidden="true"
                                    />
                                </Link>
                            </li>
                        </ul>
                    </section>

                    <section aria-labelledby="invitations-heading">
                        <h2
                            id="invitations-heading"
                            :class="sectionHeadingClasses"
                        >
                            Event invitations
                            <span
                                v-if="invitations.length > 0"
                                class="rounded-full bg-emerald-400/15 px-2 text-xs font-semibold text-emerald-200 tabular-nums"
                                >{{ invitations.length }}</span
                            >
                        </h2>
                        <p
                            v-if="invitations.length === 0"
                            class="animate-rise surface px-5 py-4 text-sm text-neutral-500 [animation-delay:60ms]"
                        >
                            Nothing dismissed here.
                        </p>
                        <ul
                            v-else
                            class="animate-rise space-y-0.5 surface p-1.5 [animation-delay:60ms]"
                        >
                            <li
                                v-for="invitation in invitations"
                                :key="invitation.eventId"
                            >
                                <Link
                                    :href="showEvent(invitation.eventId)"
                                    :class="rowClasses"
                                >
                                    <span
                                        :class="badgeClasses"
                                        aria-hidden="true"
                                    >
                                        <i class="ti ti-mail text-lg" />
                                    </span>
                                    <span class="min-w-0 flex-1 truncate">
                                        Invited to
                                        <span
                                            class="font-semibold text-white"
                                            >{{ invitation.eventName }}</span
                                        >
                                    </span>
                                    <i
                                        class="ti ti-chevron-right text-neutral-600 transition-transform group-hover/row:translate-x-0.5 group-hover/row:text-neutral-300"
                                        aria-hidden="true"
                                    />
                                </Link>
                            </li>
                        </ul>
                    </section>
                </template>
            </div>
        </div>
    </AppLayout>
</template>
