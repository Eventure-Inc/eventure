<script setup lang="ts">
import type { EventCoverPreset } from '@/types';
import { computed, onUnmounted, ref } from 'vue';

const props = defineProps<{
    presets: EventCoverPreset[];
    currentUrl?: string;
    error?: string;
}>();

const file = defineModel<File | null>('file', { required: true });
const preset = defineModel<string>('preset', { required: true });

const uploadedUrl = ref<string | null>(null);

const previewUrl = computed(
    () =>
        uploadedUrl.value ??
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

function chooseFile(event: Event) {
    const input = event.target as HTMLInputElement;

    setUpload(input.files?.[0] ?? null);
    input.value = '';
}

function choosePreset(key: string) {
    setUpload(null);
    preset.value = key;
}

onUnmounted(() => {
    if (uploadedUrl.value) {
        URL.revokeObjectURL(uploadedUrl.value);
    }
});
</script>

<template>
    <section class="rounded-xl border border-neutral-800 bg-neutral-900 p-4">
        <h3 class="mb-2 text-sm font-medium text-white">Cover photo</h3>
        <img
            :src="previewUrl"
            alt=""
            class="h-40 w-full rounded-lg object-cover"
        />
        <div class="mt-3 grid grid-cols-3 gap-2 sm:grid-cols-6">
            <button
                v-for="option in presets"
                :key="option.key"
                type="button"
                :aria-label="option.label"
                :aria-pressed="!file && preset === option.key"
                :title="option.label"
                class="overflow-hidden rounded-md border-2 transition-colors"
                :class="
                    !file && preset === option.key
                        ? 'border-card-accent'
                        : 'border-transparent hover:border-neutral-500'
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
            <label
                class="cursor-pointer rounded-md border border-neutral-700 px-3 py-1.5 text-sm text-white transition-colors hover:bg-neutral-800"
            >
                Upload your own
                <input
                    type="file"
                    accept="image/jpeg,image/png,image/webp"
                    class="sr-only"
                    @change="chooseFile"
                />
            </label>
            <template v-if="file">
                <span class="min-w-0 truncate text-sm text-neutral-300">{{
                    file.name
                }}</span>
                <button
                    type="button"
                    class="text-sm text-neutral-400 hover:text-white"
                    @click="setUpload(null)"
                >
                    Remove
                </button>
            </template>
            <span v-else class="text-xs text-neutral-500"
                >JPG, PNG or WebP, up to 5 MB</span
            >
        </div>
        <p v-if="error" class="mt-1 text-xs text-red-400">
            {{ error }}
        </p>
    </section>
</template>
