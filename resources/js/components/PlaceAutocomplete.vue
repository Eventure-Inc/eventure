<script setup lang="ts">
import { importLibrary, setOptions } from '@googlemaps/js-api-loader';
import { onBeforeUnmount, onMounted, ref } from 'vue';

const props = defineProps<{
    modelValue: string;
    placeId: string;
    formattedAddress: string;
}>();

const emit = defineEmits<{
    'update:modelValue': [value: string];
    'update:placeId': [value: string];
    'update:formattedAddress': [value: string];
    'update:coordinates': [
        value: { latitude: number; longitude: number } | null,
    ];
}>();

const autocompleteHost = ref<HTMLDivElement | null>(null);
const googleLoaded = ref(false);

const apiKey = import.meta.env.VITE_GOOGLE_MAPS_API_KEY;

if (apiKey) {
    setOptions({
        key: apiKey,
        v: 'weekly',
    });
}

onMounted(async () => {
    if (!apiKey || !autocompleteHost.value) {
        return;
    }

    const { PlaceAutocompleteElement } = await importLibrary('places');

    const autocomplete = new PlaceAutocompleteElement({
        value: props.modelValue,
        placeholder: 'Address or place name',
    });
    let lastWidgetValue = autocomplete.value;
    let selectedFromGoogle = false;

    autocomplete.classList.add('place-autocomplete');

    autocomplete.addEventListener(
        'gmp-select',
        async ({
            placePrediction,
        }: google.maps.places.PlacePredictionSelectEvent) => {
            selectedFromGoogle = true;

            emit('update:placeId', placePrediction.placeId);

            lastWidgetValue = autocomplete.value;

            const place = placePrediction.toPlace();

            await place.fetchFields({
                fields: ['displayName', 'formattedAddress', 'location'],
            });

            emit(
                'update:modelValue',
                place.displayName ?? place.formattedAddress ?? '',
            );
            emit('update:formattedAddress', place.formattedAddress ?? '');
            emit(
                'update:coordinates',
                place.location
                    ? {
                          latitude: place.location.lat(),
                          longitude: place.location.lng(),
                      }
                    : null,
            );
        },
    );

    autocomplete.addEventListener('focusout', () => {
        setTimeout(() => {
            if (selectedFromGoogle) {
                selectedFromGoogle = false;
                lastWidgetValue = autocomplete.value;
                return;
            }

            const value = autocomplete.value.trim();

            if (value === lastWidgetValue) {
                return;
            }

            emit('update:modelValue', value);
            emit('update:placeId', '');
            emit('update:formattedAddress', '');
            emit('update:coordinates', null);

            lastWidgetValue = value;
        }, 100);
    });

    autocompleteHost.value.appendChild(autocomplete);
    googleLoaded.value = true;
});

function updateFallbackLocation(event: Event) {
    const value = (event.target as HTMLInputElement).value;

    emit('update:modelValue', value);
    emit('update:placeId', '');
    emit('update:formattedAddress', '');
    emit('update:coordinates', null);
}

onBeforeUnmount(() => {
    autocompleteHost.value?.replaceChildren();
});
</script>

<template>
    <div>
        <div ref="autocompleteHost"></div>

        <input
            v-if="!googleLoaded"
            :value="modelValue"
            required
            placeholder="Address or place name"
            class="field"
            @input="updateFallbackLocation"
        />
    </div>
</template>

<style>
.place-autocomplete {
    display: block;
    width: 100%;
    background-color: rgb(0 0 0 / 0.35);
    border: 1px solid rgb(255 255 255 / 0.1);
    border-radius: 0.75rem;
    color: white;
    font-size: 0.875rem;
    color-scheme: dark;
}
</style>
