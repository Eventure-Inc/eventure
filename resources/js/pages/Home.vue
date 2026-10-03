<script setup lang="ts">
import CreateEventModal from '@/components/CreateEventModal.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { HomePageProps } from '@/types';
import { Head } from '@inertiajs/vue3';
import { ref } from 'vue';

defineProps<HomePageProps>();

const creatingEvent = ref(false);
</script>

<template>
    <Head title="Home" />

    <CreateEventModal
        v-if="creatingEvent"
        :connections="inviteableConnections"
        @close="creatingEvent = false"
    />

    <AppLayout>
        <div v-if="status" class="mx-auto mt-4 max-w-6xl px-4">
            <div
                class="rounded-md bg-brand/10 px-3 py-2 text-sm text-emerald-400"
            >
                {{ status }}
            </div>
        </div>

        <div
            class="mx-auto grid max-w-6xl grid-cols-1 gap-4 p-4 lg:grid-cols-[2fr_1fr]"
        >
            <section>
                <div class="mb-3 flex items-center justify-between">
                    <h1 class="text-base font-medium text-white">
                        Upcoming events
                    </h1>
                    <button
                        type="button"
                        class="rounded-md border border-neutral-700 px-2.5 py-1.5 text-xs text-white hover:border-neutral-500"
                        @click="creatingEvent = true"
                    >
                        + Create event
                    </button>
                </div>
                <div
                    class="rounded-xl border border-neutral-800 bg-neutral-900 p-6 text-center text-sm text-neutral-500"
                >
                    No upcoming events yet.
                </div>
            </section>

            <section>
                <h2 class="mb-3 text-base font-medium text-white">
                    Awaiting your reply
                </h2>
                <div
                    class="rounded-xl border border-neutral-800 bg-neutral-900 p-6 text-center text-sm text-neutral-500"
                >
                    No invitations awaiting your reply.
                </div>
            </section>
        </div>
    </AppLayout>
</template>
