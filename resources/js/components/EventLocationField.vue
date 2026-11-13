<script setup lang="ts">
import PlaceAutocomplete from '@/components/PlaceAutocomplete.vue';
import type { EventLocationType } from '@/types';
import { ref } from 'vue';

defineProps<{
    error?: string;
}>();

const location = defineModel<string>('location', { required: true });
const locationType = defineModel<EventLocationType>('locationType', {
    required: true,
});
const placeId = defineModel<string>('placeId', { required: true });
const formattedAddress = defineModel<string>('formattedAddress', {
    required: true,
});
const latitude = defineModel<number | null>('latitude', { required: true });
const longitude = defineModel<number | null>('longitude', { required: true });

const inputClasses =
    'w-full rounded-md border border-neutral-700 bg-neutral-950 px-3 py-2 text-sm text-white placeholder-neutral-500 focus:border-brand focus:ring-1 focus:ring-brand focus:outline-none';

/**
 * What each mode last held, so flipping between them doesn't lose what
 * the host already typed.
 */
const remembered = ref<Record<'address' | 'custom', string>>({
    address: locationType.value === 'custom' ? '' : location.value,
    custom: locationType.value === 'custom' ? location.value : '',
});

const mode = ref<'address' | 'custom'>(
    locationType.value === 'custom' ? 'custom' : 'address',
);

function chooseMode(next: 'address' | 'custom') {
    if (next === mode.value) {
        return;
    }

    remembered.value[mode.value] = location.value;
    mode.value = next;
    location.value = remembered.value[next];

    if (next === 'custom') {
        locationType.value = 'custom';
        placeId.value = '';
        formattedAddress.value = '';
        latitude.value = null;
        longitude.value = null;
    } else {
        locationType.value = 'address';
    }
}

function updatePlaceId(value: string) {
    placeId.value = value;
    locationType.value = 'address';
}

function updateCoordinates(
    value: { latitude: number; longitude: number } | null,
) {
    latitude.value = value?.latitude ?? null;
    longitude.value = value?.longitude ?? null;
}
</script>

<template>
    <div>
        <div
            role="radiogroup"
            aria-label="Location type"
            class="mb-3 grid grid-cols-2 gap-1 rounded-lg bg-neutral-950 p-1 ring-1 ring-neutral-800"
        >
            <button
                type="button"
                role="radio"
                :aria-checked="mode === 'address'"
                class="flex items-center justify-center gap-1.5 rounded-md px-3 py-1.5 text-sm transition-colors"
                :class="
                    mode === 'address'
                        ? 'bg-brand text-white'
                        : 'text-neutral-400 hover:text-white'
                "
                @click="chooseMode('address')"
            >
                <i class="ti ti-map-pin" aria-hidden="true" />
                Address or venue
            </button>
            <button
                type="button"
                role="radio"
                :aria-checked="mode === 'custom'"
                class="flex items-center justify-center gap-1.5 rounded-md px-3 py-1.5 text-sm transition-colors"
                :class="
                    mode === 'custom'
                        ? 'bg-brand text-white'
                        : 'text-neutral-400 hover:text-white'
                "
                @click="chooseMode('custom')"
            >
                <i class="ti ti-home-heart" aria-hidden="true" />
                Custom place name
            </button>
        </div>

        <PlaceAutocomplete
            v-if="mode === 'address'"
            v-model="location"
            :place-id="placeId"
            v-model:formatted-address="formattedAddress"
            @update:place-id="updatePlaceId"
            @update:coordinates="updateCoordinates"
        />

        <template v-else>
            <input
                v-model="location"
                required
                maxlength="255"
                placeholder="Tyler's House"
                :class="inputClasses"
            />
            <p class="mt-1.5 flex items-start gap-1.5 text-xs text-neutral-500">
                <i class="ti ti-lock mt-px" aria-hidden="true" />
                Guests see exactly this name. No address, map, or directions are
                shared.
            </p>
        </template>

        <p v-if="error" class="mt-1 text-xs text-red-400">
            {{ error }}
        </p>
    </div>
</template>
