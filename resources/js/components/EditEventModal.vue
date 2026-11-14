<script setup lang="ts">
import { addMinutesToDateTime } from '@/lib/utils';
import { update } from '@/routes/events';
import type { EventCoverPreset, EventDetail } from '@/types';
import { useForm } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import EventCoverPicker from '@/components/EventCoverPicker.vue';
import EventLocationField from '@/components/EventLocationField.vue';

const props = defineProps<{
    event: EventDetail;
    coverPresets: EventCoverPreset[];
}>();

const emit = defineEmits<{
    close: [];
}>();

const inputClasses =
    'w-full rounded-md border border-neutral-700 bg-neutral-950 px-3 py-2 text-sm text-white placeholder-neutral-500 focus:border-brand focus:ring-1 focus:ring-brand focus:outline-none';

const durationInputClasses =
    'w-full rounded-md border border-neutral-700 bg-neutral-950 py-2 pl-3 pr-16 text-sm text-white focus:border-brand focus:ring-1 focus:ring-brand focus:outline-none';

const reminderOptions = [
    { label: '15 minutes before', minutes: 15 },
    { label: '1 hour before', minutes: 60 },
    { label: '1 day before', minutes: 1440 },
    { label: '1 week before', minutes: 10080 },
];

function datePart(iso: string): string {
    return iso.slice(0, 10);
}

function timePart(iso: string): string {
    return iso.slice(11, 16);
}

const form = useForm({
    name: props.event.name,
    description: props.event.description ?? '',
    location: props.event.location,
    location_type: props.event.locationType,
    place_id: props.event.placeId ?? '',
    formatted_address: props.event.formattedAddress ?? '',
    latitude: props.event.latitude,
    longitude: props.event.longitude,
    cover_image: null as File | null,
    cover_preset: props.event.coverPreset ?? '',
    date: datePart(props.event.startsAt),
    start_time: timePart(props.event.startsAt),
    end_date: datePart(props.event.endsAt),
    end_time: timePart(props.event.endsAt),
    starts_at: '',
    ends_at: '',
    limit_capacity: props.event.capacity !== null,
    capacity: props.event.capacity,
    reminder_offset: props.event.reminderOffset,
});

const endMode = ref<'time' | 'duration'>('time');
const existingGapMinutes = Math.round(
    (new Date(props.event.endsAt).getTime() -
        new Date(props.event.startsAt).getTime()) /
        60000,
);
const durationHours = ref(Math.floor(existingGapMinutes / 60));
const durationMinutes = ref(existingGapMinutes % 60);

// Keep the end date following the start date by default, for the common
// same-day case, until the host picks a different end date themselves.
watch(
    () => form.date,
    (newDate, oldDate) => {
        if (form.end_date === oldDate || form.end_date === '') {
            form.end_date = newDate;
        }
    },
);

function submit() {
    // PHP only parses uploaded files on POST, so the update is sent as a
    // POST that Laravel treats as a PATCH.
    form.transform((data) => {
        const endsAt =
            endMode.value === 'duration'
                ? (() => {
                      const { date, time } = addMinutesToDateTime(
                          data.date,
                          data.start_time,
                          durationHours.value * 60 + durationMinutes.value,
                      );

                      return `${date} ${time}`;
                  })()
                : `${data.end_date} ${data.end_time}`;

        return {
            ...data,
            _method: 'patch',
            starts_at: `${data.date} ${data.start_time}`,
            ends_at: endsAt,
            capacity: data.limit_capacity ? data.capacity : null,
        };
    }).post(update.url(props.event.id), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => emit('close'),
    });
}
</script>

<template>
    <div
        class="fixed inset-0 z-20 flex items-start justify-center overflow-y-auto bg-black/60 p-4"
        @click.self="emit('close')"
    >
        <form class="my-8 w-full max-w-2xl space-y-3" @submit.prevent="submit">
            <h2 class="text-xl font-semibold text-white">Edit event</h2>

            <EventCoverPicker
                v-model:file="form.cover_image"
                v-model:preset="form.cover_preset"
                :presets="coverPresets"
                :current-url="event.coverUrl"
                :error="form.errors.cover_image"
            />

            <section
                class="rounded-xl border border-neutral-800 bg-neutral-900 p-4"
            >
                <label class="mb-1 block text-xs text-neutral-400"
                    >Event name</label
                >
                <input
                    v-model="form.name"
                    required
                    placeholder="Friday board game night"
                    :class="inputClasses"
                />
                <p v-if="form.errors.name" class="mt-1 text-xs text-red-400">
                    {{ form.errors.name }}
                </p>

                <label class="mt-3 mb-1 block text-xs text-neutral-400"
                    >Description</label
                >
                <textarea
                    v-model="form.description"
                    rows="3"
                    placeholder="Bring a game if you have one. Snacks provided."
                    :class="inputClasses"
                />
            </section>

            <section
                class="rounded-xl border border-neutral-800 bg-neutral-900 p-4"
            >
                <h3 class="mb-2 text-sm font-medium text-white">When</h3>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-xs text-neutral-400"
                            >Date</label
                        >
                        <input
                            v-model="form.date"
                            type="date"
                            required
                            :class="inputClasses"
                        />
                    </div>
                    <div>
                        <label class="mb-1 block text-xs text-neutral-400"
                            >Starts</label
                        >
                        <input
                            v-model="form.start_time"
                            type="time"
                            required
                            :class="inputClasses"
                        />
                    </div>
                </div>

                <div class="mt-3">
                    <div class="mb-1 flex items-center justify-between">
                        <label class="block text-xs text-neutral-400">{{
                            endMode === 'time' ? 'Ends' : 'Duration'
                        }}</label>
                        <div
                            class="flex overflow-hidden rounded-md border border-neutral-700 text-xs"
                        >
                            <button
                                type="button"
                                class="px-2 py-0.5"
                                :class="
                                    endMode === 'time'
                                        ? 'bg-brand text-white'
                                        : 'text-neutral-400 hover:text-white'
                                "
                                @click="endMode = 'time'"
                            >
                                Time
                            </button>
                            <button
                                type="button"
                                class="px-2 py-0.5"
                                :class="
                                    endMode === 'duration'
                                        ? 'bg-brand text-white'
                                        : 'text-neutral-400 hover:text-white'
                                "
                                @click="endMode = 'duration'"
                            >
                                Duration
                            </button>
                        </div>
                    </div>

                    <div
                        v-if="endMode === 'time'"
                        class="grid grid-cols-2 gap-3"
                    >
                        <input
                            v-model="form.end_date"
                            type="date"
                            required
                            :class="inputClasses"
                        />
                        <input
                            v-model="form.end_time"
                            type="time"
                            required
                            :class="inputClasses"
                        />
                    </div>
                    <div v-else class="grid grid-cols-2 gap-3">
                        <div class="relative">
                            <input
                                v-model.number="durationHours"
                                type="number"
                                min="0"
                                :class="durationInputClasses"
                            />
                            <span
                                class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-xs text-neutral-500"
                                >hours</span
                            >
                        </div>
                        <div class="relative">
                            <input
                                v-model.number="durationMinutes"
                                type="number"
                                min="0"
                                max="59"
                                :class="durationInputClasses"
                            />
                            <span
                                class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-xs text-neutral-500"
                                >minutes</span
                            >
                        </div>
                    </div>
                </div>

                <p
                    v-if="form.errors.starts_at || form.errors.ends_at"
                    class="mt-1 text-xs text-red-400"
                >
                    {{ form.errors.starts_at ?? form.errors.ends_at }}
                </p>
            </section>

            <section
                class="rounded-xl border border-neutral-800 bg-neutral-900 p-4"
            >
                <h3 class="mb-2 text-sm font-medium text-white">Where</h3>
                <EventLocationField
                    v-model:location="form.location"
                    v-model:location-type="form.location_type"
                    v-model:place-id="form.place_id"
                    v-model:formatted-address="form.formatted_address"
                    v-model:latitude="form.latitude"
                    v-model:longitude="form.longitude"
                    :error="form.errors.location"
                />
            </section>

            <section
                class="rounded-xl border border-neutral-800 bg-neutral-900 p-4"
            >
                <h3 class="mb-2 text-sm font-medium text-white">Options</h3>
                <div class="flex items-center justify-between gap-3">
                    <label class="flex items-center gap-2 text-sm text-white">
                        <input v-model="form.limit_capacity" type="checkbox" />
                        Limit how many people can come
                    </label>
                    <input
                        v-model.number="form.capacity"
                        type="number"
                        min="1"
                        :disabled="!form.limit_capacity"
                        :placeholder="
                            form.limit_capacity ? 'How many?' : 'No limit'
                        "
                        class="w-28 rounded-md border border-neutral-700 bg-neutral-950 px-3 py-2 text-sm text-white placeholder-neutral-500 disabled:opacity-50"
                    />
                </div>
                <p class="mt-1 text-xs text-neutral-500">
                    Lowering the limit below how many are already going moves
                    the most recently confirmed people to the waitlist.
                </p>
                <p
                    v-if="form.errors.capacity"
                    class="mt-1 text-xs text-red-400"
                >
                    {{ form.errors.capacity }}
                </p>

                <div
                    class="mt-3 flex items-center justify-between border-t border-neutral-800 pt-3"
                >
                    <label class="text-sm text-white">Remind everyone</label>
                    <select
                        v-model.number="form.reminder_offset"
                        class="rounded-md border border-neutral-700 bg-neutral-950 px-3 py-2 text-sm text-white"
                    >
                        <option
                            v-for="option in reminderOptions"
                            :key="option.minutes"
                            :value="option.minutes"
                        >
                            {{ option.label }}
                        </option>
                    </select>
                </div>
            </section>

            <p class="text-xs text-neutral-500">
                Attendees and waitlisted invitees will be notified of any
                changes a few minutes after you're done editing.
            </p>

            <div class="flex items-center justify-between">
                <button
                    type="button"
                    class="text-sm text-neutral-400 hover:text-white"
                    @click="emit('close')"
                >
                    Cancel
                </button>
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="rounded-md bg-brand px-4 py-2 text-sm font-medium text-white transition-colors hover:bg-brand-hover disabled:opacity-60"
                >
                    Save changes
                </button>
            </div>
        </form>
    </div>
</template>
