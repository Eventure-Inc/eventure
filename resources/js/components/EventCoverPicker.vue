<script setup lang="ts">
import {
    COVER_IMAGE_TYPES,
    CoverImageError,
    formatMegabytes,
    prepareCoverImage,
} from '@/lib/coverImage';
import type { EventCoverPreset, PlannerCover } from '@/types';
import { usePage } from '@inertiajs/vue3';
import { computed, onUnmounted, ref } from 'vue';

const props = defineProps<{
    presets: EventCoverPreset[];
    currentUrl?: string;
    error?: string;
    /** A cover the AI planner painted for this event, once it's ready. */
    generated?: PlannerCover | null;
    generating?: boolean;
    generationError?: string | null;
    /** Offer a button to paint a cover with AI from the event's details. */
    canGenerate?: boolean;
}>();

const emit = defineEmits<{
    regenerate: [];
    generate: [];
}>();

const file = defineModel<File | null>('file', { required: true });
const preset = defineModel<string>('preset', { required: true });
const useGenerated = defineModel<boolean>('useGenerated', { default: false });

const showsAiOption = computed(
    () =>
        props.generating ||
        Boolean(props.generated) ||
        Boolean(props.generationError),
);

const aiSelected = computed(
    () => !file.value && useGenerated.value && Boolean(props.generated),
);

const uploadedUrl = ref<string | null>(null);

const previewUrl = computed(
    () =>
        uploadedUrl.value ??
        (aiSelected.value ? props.generated?.url : undefined) ??
        props.presets.find((option) => option.key === preset.value)?.url ??
        props.currentUrl,
);

function setUpload(upload: File | null) {
    if (uploadedUrl.value) {
        URL.revokeObjectURL(uploadedUrl.value);
    }

    file.value = upload;
    uploadedUrl.value = upload ? URL.createObjectURL(upload) : null;
}

/** The largest photo the server can receive right now. */
const page = usePage();
const maxBytes = computed(() => page.props.uploads.coverImageMaxBytes);

/** A problem with the chosen photo, found before it's sent. */
const uploadError = ref<string | null>(null);
const preparing = ref(false);

async function chooseFile(event: Event) {
    const input = event.target as HTMLInputElement;
    const chosen = input.files?.[0] ?? null;

    input.value = '';
    uploadError.value = null;

    if (!chosen) {
        return;
    }

    preparing.value = true;

    try {
        setUpload(await prepareCoverImage(chosen, maxBytes.value));
    } catch (caught) {
        // Keep whatever cover was chosen before, so nothing else is lost.
        uploadError.value =
            caught instanceof CoverImageError
                ? caught.message
                : "This photo couldn't be used. Try another one.";
    } finally {
        preparing.value = false;
    }
}

function choosePreset(key: string) {
    uploadError.value = null;
    setUpload(null);
    useGenerated.value = false;
    preset.value = key;
}

function chooseGenerated() {
    if (!props.generated) {
        return;
    }

    setUpload(null);
    useGenerated.value = true;
}

onUnmounted(() => {
    if (uploadedUrl.value) {
        URL.revokeObjectURL(uploadedUrl.value);
    }
});
</script>

<template>
    <section class="surface p-5 sm:p-6">
        <h3
            class="mb-3 flex items-center gap-2 text-sm font-semibold text-white"
        >
            <i class="ti ti-photo text-emerald-300" aria-hidden="true" />
            Cover photo
        </h3>
        <div class="relative overflow-hidden rounded-xl ring-1 ring-white/10">
            <img
                :src="previewUrl"
                alt=""
                class="h-40 w-full object-cover transition-opacity duration-300"
                :class="generating && useGenerated && !file ? 'opacity-40' : ''"
            />
            <div
                v-if="generating && useGenerated && !file"
                class="absolute inset-0 flex flex-col items-center justify-center gap-2 bg-gradient-to-br from-emerald-500/10 via-transparent to-teal-500/10 text-sm text-emerald-100"
                role="status"
            >
                <i
                    class="ti ti-sparkles animate-pulse text-3xl text-emerald-300"
                    aria-hidden="true"
                />
                Painting a cover for your event…
            </div>
            <span
                v-if="aiSelected"
                class="absolute top-2 left-2 inline-flex items-center gap-1 rounded-full bg-neutral-950/75 px-2 py-0.5 text-[11px] font-medium text-emerald-200 backdrop-blur"
            >
                <i class="ti ti-sparkles" aria-hidden="true" />
                AI-generated
            </span>
        </div>
        <p
            v-if="generationError && showsAiOption"
            class="mt-2 flex items-start gap-1.5 text-xs text-amber-200"
        >
            <i class="ti ti-info-circle mt-px" aria-hidden="true" />
            <span>
                {{ generationError }} We picked a matching stock cover instead.
                <button
                    type="button"
                    class="font-medium underline underline-offset-2 hover:text-white"
                    @click="emit('regenerate')"
                >
                    Try again
                </button>
            </span>
        </p>
        <div class="mt-3 grid grid-cols-3 gap-2 sm:grid-cols-6">
            <button
                v-if="showsAiOption && (generated || generating)"
                type="button"
                aria-label="AI-generated cover"
                :aria-pressed="aiSelected"
                title="AI-generated"
                :disabled="!generated"
                class="relative overflow-hidden rounded-lg ring-2 transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-300"
                :class="
                    aiSelected
                        ? 'ring-emerald-300'
                        : 'ring-transparent hover:ring-white/30'
                "
                @click="chooseGenerated"
            >
                <img
                    v-if="generated"
                    :src="generated.url"
                    alt=""
                    class="h-12 w-full object-cover"
                />
                <span
                    v-else
                    class="flex h-12 w-full animate-pulse items-center justify-center bg-emerald-400/10"
                />
                <i
                    class="ti ti-sparkles absolute right-1 bottom-1 rounded-full bg-neutral-950/80 p-0.5 text-[11px] text-emerald-300"
                    aria-hidden="true"
                />
            </button>
            <button
                v-for="option in presets"
                :key="option.key"
                type="button"
                :aria-label="option.label"
                :aria-pressed="!file && !aiSelected && preset === option.key"
                :title="option.label"
                class="overflow-hidden rounded-lg ring-2 transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-300"
                :class="
                    !file && !aiSelected && preset === option.key
                        ? 'ring-emerald-300'
                        : 'ring-transparent hover:ring-white/30'
                "
                @click="choosePreset(option.key)"
            >
                <img
                    :src="option.url"
                    alt=""
                    class="h-12 w-full object-cover"
                />
            </button>
        </div>
        <div class="mt-3 flex flex-wrap items-center gap-3">
            <label class="btn cursor-pointer btn-secondary px-3 py-1.5">
                <i
                    v-if="preparing"
                    class="ti ti-loader-2 animate-spin"
                    aria-hidden="true"
                />
                {{ preparing ? 'Preparing photo…' : 'Upload your own' }}
                <input
                    type="file"
                    :accept="COVER_IMAGE_TYPES.join(',')"
                    class="sr-only"
                    :disabled="preparing"
                    @change="chooseFile"
                />
            </label>
            <button
                v-if="canGenerate && !generated && !generating"
                type="button"
                class="btn btn-primary px-3 py-1.5"
                @click="emit('generate')"
            >
                <i class="ti ti-sparkles" aria-hidden="true" />
                Create with AI
            </button>
            <button
                v-if="generated && !generating"
                type="button"
                class="btn btn-ghost px-2.5 py-1.5"
                @click="emit('regenerate')"
            >
                <i class="ti ti-refresh" aria-hidden="true" />
                New AI cover
            </button>
            <template v-if="file">
                <span class="min-w-0 truncate text-sm text-neutral-300">{{
                    file.name
                }}</span>
                <button
                    type="button"
                    class="btn btn-ghost px-2.5 py-1.5"
                    @click="setUpload(null)"
                >
                    Remove
                </button>
            </template>
            <span v-else class="text-xs text-neutral-500"
                >JPG, PNG or WebP, up to {{ formatMegabytes(maxBytes) }}. Larger
                photos are resized to fit.</span
            >
        </div>
        <p
            v-if="uploadError || error"
            class="mt-1 text-xs text-red-400"
            role="alert"
        >
            {{ uploadError ?? error }}
        </p>
    </section>
</template>
