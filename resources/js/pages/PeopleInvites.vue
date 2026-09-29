<script setup lang="ts">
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
        <div class="mx-auto max-w-xl p-4">
            <Link
                :href="peopleIndex()"
                class="text-sm text-blue-400 hover:text-blue-300"
                >&larr; People</Link
            >

            <h1 class="mt-2 mb-4 text-xl font-semibold text-white">
                Email invites
            </h1>

            <div
                v-if="invites.length === 0"
                class="rounded-xl border border-neutral-800 bg-neutral-900 p-6 text-center text-sm text-neutral-500"
            >
                You don't have any unaccepted email invites.
            </div>

            <div
                v-else
                class="overflow-hidden rounded-xl border border-neutral-800 bg-neutral-900"
            >
                <div
                    v-for="invite in invites"
                    :key="invite.id"
                    class="flex items-center justify-between gap-3 border-b border-neutral-800 px-4 py-3 last:border-b-0"
                >
                    <div class="min-w-0">
                        <p class="truncate text-sm font-medium text-white">
                            {{ invite.email }}
                        </p>
                        <p class="text-xs text-neutral-500">
                            Sent {{ formatDate(invite.sentAt) }}
                        </p>
                    </div>
                    <div class="flex shrink-0 items-center gap-3">
                        <span
                            class="text-xs"
                            :class="
                                invite.isExpired
                                    ? 'text-red-400'
                                    : 'text-neutral-500'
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
                                class="text-sm text-neutral-400 hover:text-neutral-200 disabled:opacity-60"
                            >
                                Cancel
                            </button>
                        </Form>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
