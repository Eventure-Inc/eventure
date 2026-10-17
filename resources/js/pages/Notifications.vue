<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import { show as showEvent } from '@/routes/events';
import { index as peopleIndex } from '@/routes/people';
import type { NotificationsPageProps } from '@/types';
import { Head, Link } from '@inertiajs/vue3';

defineProps<NotificationsPageProps>();
</script>

<template>
    <Head title="Notifications" />

    <AppLayout>
        <div class="mx-auto max-w-2xl space-y-4 p-4">
            <h1 class="text-xl font-semibold text-white">Notification log</h1>
            <p class="text-sm text-neutral-400">
                Things you dismissed from the bell that are still waiting on
                you.
            </p>

            <section
                class="rounded-xl border border-neutral-800 bg-neutral-900 p-4"
            >
                <h2 class="mb-2 text-sm font-medium text-white">
                    Connection requests
                </h2>
                <p
                    v-if="connectionRequests.length === 0"
                    class="text-sm text-neutral-500"
                >
                    Nothing dismissed here.
                </p>
                <div v-else class="space-y-2">
                    <Link
                        v-for="request in connectionRequests"
                        :key="request.id"
                        :href="peopleIndex()"
                        class="block rounded-md border border-neutral-800 px-3 py-2 text-sm text-white hover:bg-neutral-800"
                    >
                        {{ request.name }} wants to connect
                    </Link>
                </div>
            </section>

            <section
                class="rounded-xl border border-neutral-800 bg-neutral-900 p-4"
            >
                <h2 class="mb-2 text-sm font-medium text-white">
                    Event invitations
                </h2>
                <p
                    v-if="invitations.length === 0"
                    class="text-sm text-neutral-500"
                >
                    Nothing dismissed here.
                </p>
                <div v-else class="space-y-2">
                    <Link
                        v-for="invitation in invitations"
                        :key="invitation.eventId"
                        :href="showEvent(invitation.eventId)"
                        class="block rounded-md border border-neutral-800 px-3 py-2 text-sm text-white hover:bg-neutral-800"
                    >
                        Invited to {{ invitation.eventName }}
                    </Link>
                </div>
            </section>
        </div>
    </AppLayout>
</template>
