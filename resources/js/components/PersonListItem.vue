<script setup lang="ts">
import UserAvatar from '@/components/UserAvatar.vue';
import { computed } from 'vue';

const props = defineProps<{
    firstName: string;
    lastName: string;
    displayName?: string | null;
    subtitle?: string | null;
    /** Highlights the row, e.g. for an incoming request. */
    tinted?: boolean;
    /** A stable number (e.g. the connection id) used to pick an avatar color. */
    seed?: number;
    /** Shown as a standalone card in a grid, rather than a list row. */
    card?: boolean;
}>();

const displayedName = computed(
    () => props.displayName ?? `${props.firstName} ${props.lastName}`,
);
</script>

<template>
    <div
        class="group/person flex items-center gap-3 rounded-2xl transition"
        :class="[
            card ? 'p-3.5' : 'px-3 py-2.5',
            tinted
                ? 'bg-emerald-400/[0.07] ring-1 ring-emerald-300/20'
                : card
                  ? 'bg-graphite-900/85 ring-1 ring-white/[0.07] hover:-translate-y-px hover:bg-graphite-850 hover:ring-white/15'
                  : 'hover:bg-white/[0.04]',
        ]"
    >
        <UserAvatar
            :first-name="firstName"
            :last-name="lastName"
            :seed="seed"
            :size="card ? 'lg' : 'md'"
            class="transition-transform group-hover/person:scale-105"
        />

        <div class="min-w-0 flex-1">
            <p class="truncate text-sm font-semibold text-white">
                {{ displayedName }}
            </p>
            <p
                v-if="subtitle"
                class="truncate text-xs"
                :class="tinted ? 'text-emerald-300' : 'text-neutral-500'"
            >
                {{ subtitle }}
            </p>
        </div>

        <div class="flex shrink-0 items-center gap-1.5">
            <slot name="actions" />
        </div>
    </div>
</template>
