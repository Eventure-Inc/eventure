<script setup lang="ts" generic="T extends string">
defineProps<{
    options: { value: T; label: string; count?: number }[];
    label: string;
}>();

const model = defineModel<T>({ required: true });
</script>

<template>
    <div
        role="tablist"
        :aria-label="label"
        class="inline-flex items-center gap-1 rounded-full bg-white/[0.04] p-1 ring-1 ring-white/10"
    >
        <button
            v-for="option in options"
            :key="option.value"
            type="button"
            role="tab"
            :aria-selected="model === option.value"
            class="inline-flex items-center gap-1.5 rounded-full px-3.5 py-1.5 text-sm font-medium transition-colors focus-visible:outline-2 focus-visible:outline-emerald-300"
            :class="
                model === option.value
                    ? 'bg-white/10 text-white shadow-sm ring-1 ring-white/10'
                    : 'text-neutral-400 hover:text-white'
            "
            @click="model = option.value"
        >
            {{ option.label }}
            <span
                v-if="option.count !== undefined && option.count > 0"
                class="rounded-full px-1.5 text-[11px] font-semibold tabular-nums"
                :class="
                    model === option.value
                        ? 'bg-emerald-400/20 text-emerald-200'
                        : 'bg-white/5 text-neutral-400'
                "
                >{{ option.count }}</span
            >
        </button>
    </div>
</template>
