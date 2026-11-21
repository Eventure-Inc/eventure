<script setup lang="ts">
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { destroy } from '@/routes/email-invites';
import { index as peopleIndex } from '@/routes/people';
import type { PeopleInvitesPageProps } from '@/types';
import { Form, Head, Link } from '@inertiajs/vue3';

defineProps<PeopleInvitesPageProps>();

function formatDate(iso: string): string {
    return new Date(iso).toLocaleDateString(undefined, {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    });
}
</script>

<template>
    <Head title="Email invites" />

    <AppLayout>
        <div class="mx-auto max-w-2xl px-4 pt-8 sm:px-6 sm:pt-10">
            <Link
                :href="peopleIndex()"
                class="group/back mb-4 inline-flex items-center gap-1.5 text-sm font-medium text-neutral-400 transition-colors hover:text-white"
            >
                <i
                    class="ti ti-arrow-left transition-transform group-hover/back:-translate-x-0.5"
                    aria-hidden="true"
                />
                People
            </Link>

            <PageHeader
                eyebrow="Your circle"
                title="Email invites"
                subtitle="Invites sent to people who don't have an account yet. Links expire after 7 days."
            />

            <EmptyState
                v-if="invites.length === 0"
                class="mt-8"
                icon="mail-check"
                title="No open invites"
                description="Everyone you've invited by email has joined."
            />

            <div v-else class="mt-8 space-y-0.5 surface p-1.5">
                <div
                    v-for="invite in invites"
                    :key="invite.id"
                    class="flex items-center gap-3 rounded-2xl px-3 py-2.5 transition-colors hover:bg-white/[0.04]"
                >
                    <span
                        class="flex size-10 shrink-0 items-center justify-center rounded-full bg-white/[0.06] text-neutral-400 ring-1 ring-white/10"
                        aria-hidden="true"
                    >
                        <i class="ti ti-mail text-lg" />
                    </span>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-semibold text-white">
                            {{ invite.email }}
                        </p>
                        <p class="text-xs text-neutral-500">
                            Sent {{ formatDate(invite.sentAt) }}
                        </p>
                    </div>
                    <span
                        class="hidden shrink-0 rounded-full px-2 py-0.5 text-[11px] font-medium sm:inline-flex"
                        :class="
                            invite.isExpired
                                ? 'bg-red-500/10 text-red-300 ring-1 ring-red-400/20'
                                : 'bg-white/5 text-neutral-400'
                        "
                    >
                        {{
                            invite.isExpired
                                ? 'Expired'
                                : `Expires ${formatDate(invite.expiresAt)}`
                        }}
                    </span>
                    <Form
                        v-bind="destroy.form(invite.id)"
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
                </div>
            </div>
        </div>
    </AppLayout>
</template>
