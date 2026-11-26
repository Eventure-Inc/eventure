<script setup lang="ts">
import { nextTick, onUnmounted, ref, useId, watch } from 'vue';

/**
 * A small confirmation dialog: title, message (default slot), and a
 * cancel/confirm pair. Closes on Escape or a click outside.
 */
const props = withDefaults(
    defineProps<{
        open: boolean;
        title: string;
        confirmLabel: string;
        cancelLabel?: string;
        processingLabel?: string;
        processing?: boolean;
        tone?: 'danger' | 'warning' | 'brand';
        icon?: string;
    }>(),
    {
        cancelLabel: 'Cancel',
        processingLabel: undefined,
        processing: false,
        tone: 'danger',
        icon: undefined,
    },
);

const emit = defineEmits<{
    confirm: [];
    cancel: [];
}>();

const titleId = useId();
const cancelButton = ref<HTMLButtonElement | null>(null);

const toneStyles = {
    danger: {
        button: 'btn-danger',
        badge: 'bg-red-500/15 text-red-300 ring-red-400/25',
        icon: 'alert-triangle',
    },
    warning: {
        button: 'btn-warning',
        badge: 'bg-amber-400/15 text-amber-300 ring-amber-300/25',
        icon: 'lock',
    },
    brand: {
        button: 'btn-primary',
        badge: 'bg-emerald-400/15 text-emerald-300 ring-emerald-300/25',
        icon: 'info-circle',
    },
};

function onKeydown(event: KeyboardEvent) {
    if (event.key === 'Escape') {
        emit('cancel');
    }
}

watch(
    () => props.open,
    (open) => {
        if (open) {
            document.addEventListener('keydown', onKeydown);
            nextTick(() => cancelButton.value?.focus());
        } else {
            document.removeEventListener('keydown', onKeydown);
        }
    },
    { immediate: true },
);

onUnmounted(() => document.removeEventListener('keydown', onKeydown));
</script>

<template>
    <Teleport to="body">
        <Transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="opacity-0"
            leave-active-class="transition duration-150 ease-in"
            leave-to-class="opacity-0"
        >
            <div
                v-if="open"
                class="fixed inset-0 z-30 flex items-end justify-center bg-black/70 p-3 backdrop-blur-sm sm:items-center sm:p-4"
                @click.self="emit('cancel')"
            >
                <div
                    role="alertdialog"
                    aria-modal="true"
                    :aria-labelledby="titleId"
                    class="w-full max-w-md animate-rise rounded-3xl bg-graphite-900 p-6 shadow-2xl ring-1 shadow-black/60 ring-white/10"
                >
                    <div class="flex items-start gap-4">
                        <span
                            class="flex size-11 shrink-0 items-center justify-center rounded-2xl ring-1"
                            :class="toneStyles[tone].badge"
                            aria-hidden="true"
                        >
                            <i
                                :class="[
                                    'ti text-xl',
                                    `ti-${icon ?? toneStyles[tone].icon}`,
                                ]"
                            />
                        </span>
                        <div class="min-w-0">
                            <h2
                                :id="titleId"
                                class="text-lg font-semibold text-white"
                            >
                                {{ title }}
                            </h2>
                            <div class="mt-1.5 text-sm text-neutral-400">
                                <slot />
                            </div>
                        </div>
                    </div>

                    <div
                        class="mt-6 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end"
                    >
                        <button
                            ref="cancelButton"
                            type="button"
                            class="btn btn-secondary"
                            @click="emit('cancel')"
                        >
                            {{ cancelLabel }}
                        </button>
                        <button
                            type="button"
                            :disabled="processing"
                            class="btn"
                            :class="toneStyles[tone].button"
                            @click="emit('confirm')"
                        >
                            <i
                                v-if="processing"
                                class="ti ti-loader-2 animate-spin"
                                aria-hidden="true"
                            />
                            {{
                                processing && processingLabel
                                    ? processingLabel
                                    : confirmLabel
                            }}
                        </button>
                    </div>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>
