<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import { Head } from '@inertiajs/vue3';
</script>

<template>
    <Head title="Home" />

    <AppLayout>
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
                        disabled
                        title="Event creation is coming soon"
                        class="cursor-not-allowed rounded-md border border-neutral-700 px-2.5 py-1.5 text-xs text-neutral-500"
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
