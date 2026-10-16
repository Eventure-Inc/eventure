<script setup lang="ts">
import { show as showEvent } from '@/routes/events';
import type { EventCardData } from '@/types';
import { Link } from '@inertiajs/vue3';

defineProps<{
    event: EventCardData;
}>();
</script>

<template>
    <div class="rounded-xl border border-neutral-800 bg-neutral-900 p-4">
        <div class="flex items-start justify-between gap-3">
            <h3 class="font-medium text-white">
                <Link :href="showEvent(event.id)" class="hover:underline">{{
                    event.name
                }}</Link>
            </h3>
            <slot name="badge" />
        </div>
        <p class="mt-1 text-sm text-neutral-300">
            {{ event.startsAt }} · {{ event.location }}
        </p>
        <slot />
    </div>
</template>
