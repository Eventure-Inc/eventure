<script setup lang="ts">
import CreateEventModal from '@/components/CreateEventModal.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { show as showEvent } from '@/routes/events';
import invitation from '@/routes/events/invitation';
import { Form, Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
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

const leavingEventId = ref<number | null>(null);
const leaveForm = useForm({});

const leavingEvent = computed(() =>
    props.upcomingEvents.find((event) => event.id === leavingEventId.value),
);

function confirmLeave(eventId: number) {
    leavingEventId.value = eventId;
}

function cancelLeave() {
    leavingEventId.value = null;
}

function leaveEvent() {
    if (leavingEventId.value === null) {
        return;
    }

    leaveForm.delete(invitation.cancel.url(leavingEventId.value), {
        preserveScroll: true,
        onSuccess: () => (leavingEventId.value = null),
    });
}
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
                                <Link
                                    :href="showEvent(event.id)"
                                    class="hover:underline"
                                    >{{ event.name }}</Link
                                >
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
                            class="mt-3 flex items-center justify-between border-t border-neutral-800 pt-3 text-sm text-neutral-500"
                        >
                            <span
                                >{{ event.hostName }} ·
                                {{ attendance(event) }}</span
                            >
                            <button
                                v-if="event.role !== 'hosting'"
                                type="button"
                                class="shrink-0 text-sm text-neutral-400 hover:text-neutral-200"
                                @click="confirmLeave(event.id)"
                            >
                                Leave event
                            </button>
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
                        <h3 class="font-medium text-white">
                            <Link
                                :href="showEvent(event.id)"
                                class="hover:underline"
                                >{{ event.name }}</Link
                            >
                        </h3>
                        <p class="mt-1 text-sm text-neutral-300">
                            {{ event.startsAt }}
                        </p>
                        <p class="text-sm text-neutral-500">
                            {{ event.hostName }} · {{ attendance(event) }}
                        </p>
                        <div
                            class="mt-3 flex gap-2 border-t border-neutral-800 pt-3"
                        >
                            <Form
                                v-bind="invitation.accept.form(event.id)"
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
                                v-bind="invitation.decline.form(event.id)"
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
                        </div>
                    </div>
                </div>
            </section>
        </div>

        <Teleport to="body">
            <div
                v-if="leavingEvent"
                class="fixed inset-0 z-20 flex items-center justify-center bg-black/60 p-4"
                @click.self="cancelLeave"
            >
                <div
                    class="w-full max-w-md rounded-xl border border-neutral-800 bg-neutral-900 p-6"
                >
                    <h2 class="mb-2 text-base font-medium text-white">
                        Leave event
                    </h2>
                    <p class="mb-4 text-sm text-neutral-400">
                        Leave {{ leavingEvent.name }}? If there's a waitlist,
                        your spot will go to the next person in line.
                    </p>

                    <div class="flex justify-end gap-3">
                        <button
                            type="button"
                            class="rounded-md border border-neutral-700 px-4 py-2 text-sm font-medium text-neutral-300 transition-colors hover:bg-neutral-800"
                            @click="cancelLeave"
                        >
                            Cancel
                        </button>
                        <button
                            type="button"
                            :disabled="leaveForm.processing"
                            class="rounded-md bg-red-700 px-4 py-2 text-sm font-medium text-white transition-colors hover:bg-red-600 disabled:opacity-60"
                            @click="leaveEvent"
                        >
                            {{
                                leaveForm.processing
                                    ? 'Leaving…'
                                    : 'Leave event'
                            }}
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>
    </AppLayout>
</template>
