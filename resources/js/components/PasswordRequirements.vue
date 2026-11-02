<script setup lang="ts">
import { computed } from 'vue';

const props = defineProps<{
    password: string;
}>();

/**
 * A live checklist of the password rules, shown while the user types.
 * These mirror Password::defaults() in AppServiceProvider — keep the two
 * in sync. The server still enforces the real rules (plus a breach check
 * in production that can't be done in the browser); this is only a guide.
 * The patterns match the ones Laravel's Password rule uses.
 */
const requirements = computed(() => [
    {
        label: 'At least 12 characters',
        met: [...props.password].length >= 12,
    },
    {
        label: 'Upper- and lowercase letters',
        met: /\p{Lu}/u.test(props.password) && /\p{Ll}/u.test(props.password),
    },
    {
        label: 'A number',
        met: /\p{N}/u.test(props.password),
    },
    {
        label: 'A symbol',
        met: /[\p{Z}\p{S}\p{P}]/u.test(props.password),
    },
]);
</script>

<template>
    <ul class="mt-2 space-y-1 text-xs">
        <li
            v-for="requirement in requirements"
            :key="requirement.label"
            :class="requirement.met ? 'text-emerald-400' : 'text-neutral-500'"
        >
            <span aria-hidden="true">{{ requirement.met ? '✓' : '•' }}</span>
            {{ requirement.label }}
            <span class="sr-only">{{
                requirement.met ? '(met)' : '(not met)'
            }}</span>
        </li>
    </ul>
</template>
