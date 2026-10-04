<script setup lang="ts">
import CreateEventModal from '@/components/CreateEventModal.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head } from '@inertiajs/vue3';
import { ref } from 'vue';
import type { EventCardData, HomePageProps } from '@/types';

const props = defineProps<HomePageProps>();

const badges = {
    hosting: { label: 'Hosting', classes: 'bg-blue-950 text-blue-300' },
    going: { label: 'Going', classes: 'bg-emerald-950 text-emerald-400' },
    waitlisted: { label: 'Waitlist', classes: 'bg-amber-950 text-amber-400' },
};

function attendance(event: EventCardData): string {
    return event.capacity === null
        ? `${event.goingCount} going`
        : `${event.goingCount} of ${event.capacity} going`;
}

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
                    v-if="props.upcomingEvents.length === 0"
                    class="rounded-xl border border-neutral-800 bg-neutral-900 p-6 text-center text-sm text-neutral-500"
                >
                    No upcoming events yet.
                </div>
                <div v-else class="space-y-3">
                    <div
                        v-for="event in props.upcomingEvents"
                        :key="event.id"
                        class="rounded-xl border border-neutral-800 bg-neutral-900 p-4"
                    >
                        <div class="flex items-start justify-between gap-3">
                            <h3 class="font-medium text-white">
                                {{ event.name }}
                            </h3>
                            <span
                                class="shrink-0 rounded-md px-2 py-0.5 text-xs"
                                :class="badges[event.role].classes"
                            >
                                {{ badges[event.role].label }}
                                <template v-if="event.role === 'waitlisted'">
                                    · #{{ event.waitlistPosition }}
                                </template>
                            </span>
                        </div>
                        <p class="mt-1 text-sm text-neutral-300">
                            {{ event.startsAt }} · {{ event.location }}
                        </p>
                        <p
                            class="mt-3 border-t border-neutral-800 pt-3 text-sm text-neutral-500"
                        >
                            {{ event.hostName }} · {{ attendance(event) }}
                        </p>
                    </div>
                </div>
            </section>

            <section>
                <h2 class="mb-3 text-base font-medium text-white">
                    Awaiting your reply
                    <span class="ml-1 text-sm text-neutral-500">{{
                        props.awaitingReply.length
                    }}</span>
                </h2>

                <div
                    v-if="props.awaitingReply.length === 0"
                    class="rounded-xl border border-neutral-800 bg-neutral-900 p-6 text-center text-sm text-neutral-500"
                >
                    No invitations awaiting your reply.
                </div>
                <div v-else class="space-y-3">
                    <div
                        v-for="event in props.awaitingReply"
                        :key="event.id"
                        class="rounded-xl border border-neutral-800 bg-neutral-900 p-4"
                    >
                        <h3 class="font-medium text-white">{{ event.name }}</h3>
                        <p class="mt-1 text-sm text-neutral-300">
                            {{ event.startsAt }}
                        </p>
                        <p class="text-sm text-neutral-500">
                            {{ event.hostName }} · {{ attendance(event) }}
                        </p>
                    </div>
                </div>
            </section>
        </div>
    </AppLayout>
</template>
