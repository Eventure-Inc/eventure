<script setup lang="ts">
import { initials } from '@/lib/utils';
import { computed } from 'vue';

const props = defineProps<{
    firstName: string;
    lastName: string;
    displayName?: string | null;
    subtitle?: string | null;
    tinted?: boolean;
    /** A stable number (e.g. the connection id) used to pick an avatar color. */
    seed?: number;
}>();

const displayedName = computed(
    () => props.displayName ?? `${props.firstName} ${props.lastName}`,
);

const personInitials = computed(() =>
    initials(props.firstName, props.lastName),
);

const avatarPalette = [
    'bg-blue-950 text-blue-300',
    'bg-orange-950 text-orange-300',
    'bg-purple-950 text-purple-300',
    'bg-emerald-950 text-emerald-300',
    'bg-neutral-800 text-neutral-300',
];

const avatarClasses = computed(() => {
    const seed = props.seed ?? props.firstName.charCodeAt(0);

    return avatarPalette[seed % avatarPalette.length];
});
</script>

<template>
    <div
        class="flex items-center gap-3 border-b border-neutral-800 px-4 py-3 first:rounded-t-xl last:rounded-b-xl last:border-b-0"
        :class="tinted ? 'bg-blue-950/30' : ''"
    >
        <div
            class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-xs font-medium"
            :class="avatarClasses"
        >
            {{ personInitials }}
        </div>

        <div class="min-w-0 flex-1">
            <p class="truncate text-sm font-medium text-white">
                {{ displayedName }}
            </p>
            <p v-if="subtitle" class="truncate text-xs text-blue-300">
                {{ subtitle }}
            </p>
        </div>

        <div class="flex shrink-0 items-center gap-2">
            <slot name="actions" />
        </div>
    </div>
</template>
