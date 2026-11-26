<script setup lang="ts">
import { addMinutesToDateTime } from '@/lib/utils';
import { update } from '@/routes/events';
import type { EventCoverPreset, EventDetail } from '@/types';
import { useForm } from '@inertiajs/vue3';
import { onMounted, onUnmounted, ref, watch } from 'vue';
import EventCoverPicker from '@/components/EventCoverPicker.vue';
import EventLocationField from '@/components/EventLocationField.vue';

const props = defineProps<{
    event: EventDetail;
    coverPresets: EventCoverPreset[];
}>();

const emit = defineEmits<{
    close: [];
}>();

const sectionClasses = 'surface p-5 sm:p-6';
const sectionHeadingClasses =
    'mb-3 flex items-center gap-2 text-sm font-semibold text-white';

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

/**
 * Escape closes the dialog, except while typing in a field, where Escape
 * may be dismissing a browser picker or place suggestions, and closing
 * would throw away unsaved edits.
 */
function onKeydown(event: KeyboardEvent) {
    const target = event.target as HTMLElement | null;
    const isTyping =
        target !== null &&
        ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName);

    if (event.key === 'Escape' && !isTyping && !event.defaultPrevented) {
        emit('close');
    }
}

onMounted(() => document.addEventListener('keydown', onKeydown));
onUnmounted(() => document.removeEventListener('keydown', onKeydown));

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
        class="fixed inset-0 z-30 flex items-start justify-center overflow-y-auto bg-black/75 p-3 backdrop-blur-sm sm:p-4"
        @click.self="emit('close')"
    >
        <form
            role="dialog"
            aria-modal="true"
            aria-labelledby="edit-event-title"
            class="my-6 w-full max-w-2xl animate-rise space-y-3 sm:my-10"
            @submit.prevent="submit"
        >
            <header class="flex items-start justify-between gap-4 px-1 pb-1">
                <div class="min-w-0">
                    <p class="eyebrow">Edit event</p>
                    <h2
                        id="edit-event-title"
                        class="mt-1.5 truncate text-2xl font-bold tracking-tight text-white"
                    >
                        {{ event.name }}
                    </h2>
                </div>
                <button
                    type="button"
                    class="flex size-9 shrink-0 items-center justify-center rounded-full text-neutral-400 transition-colors hover:bg-white/10 hover:text-white focus-visible:outline-2 focus-visible:outline-emerald-300"
                    aria-label="Close"
                    @click="emit('close')"
                >
                    <i class="ti ti-x text-xl" aria-hidden="true" />
                </button>
            </header>

            <EventCoverPicker
                v-model:file="form.cover_image"
                v-model:preset="form.cover_preset"
                :presets="coverPresets"
                :current-url="event.coverUrl"
                :error="form.errors.cover_image"
            />

            <section :class="sectionClasses">
                <label
                    for="edit-event-name"
                    class="mb-1.5 block text-xs text-neutral-400"
                    >Event name</label
                >
                <input
                    id="edit-event-name"
                    v-model="form.name"
                    required
                    placeholder="Friday board game night"
                    class="field"
                />
                <p v-if="form.errors.name" class="mt-1 text-xs text-red-400">
                    {{ form.errors.name }}
                </p>

                <label
                    for="edit-event-description"
                    class="mt-4 mb-1.5 block text-xs text-neutral-400"
                    >Description</label
                >
                <textarea
                    id="edit-event-description"
                    v-model="form.description"
                    rows="3"
                    placeholder="Bring a game if you have one. Snacks provided."
                    class="field resize-y"
                />
                <p
                    v-if="form.errors.description"
                    class="mt-1 text-xs text-red-400"
                >
                    {{ form.errors.description }}
                </p>
            </section>

            <section :class="sectionClasses">
                <h3 :class="sectionHeadingClasses">
                    <i
                        class="ti ti-calendar-event text-emerald-300"
                        aria-hidden="true"
                    />
                    When
                </h3>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label
                            for="edit-event-date"
                            class="mb-1.5 block text-xs text-neutral-400"
                            >Date</label
                        >
                        <input
                            id="edit-event-date"
                            v-model="form.date"
                            type="date"
                            required
                            class="field"
                        />
                    </div>
                    <div>
                        <label
                            for="edit-event-start"
                            class="mb-1.5 block text-xs text-neutral-400"
                            >Starts</label
                        >
                        <input
                            id="edit-event-start"
                            v-model="form.start_time"
                            type="time"
                            required
                            class="field"
                        />
                    </div>
                </div>

                <div class="mt-4">
                    <div class="mb-1.5 flex items-center justify-between">
                        <span class="text-xs text-neutral-400">{{
                            endMode === 'time' ? 'Ends' : 'Duration'
                        }}</span>
                        <div
                            class="inline-flex gap-0.5 rounded-full bg-white/[0.04] p-0.5 text-xs ring-1 ring-white/10"
                            role="group"
                            aria-label="Set the end by"
                        >
                            <button
                                v-for="mode in ['time', 'duration'] as const"
                                :key="mode"
                                type="button"
                                class="rounded-full px-2.5 py-1 font-medium capitalize transition-colors focus-visible:outline-2 focus-visible:outline-emerald-300"
                                :class="
                                    endMode === mode
                                        ? 'bg-emerald-400/15 text-emerald-200 ring-1 ring-emerald-300/30'
                                        : 'text-neutral-400 hover:text-white'
                                "
                                :aria-pressed="endMode === mode"
                                @click="endMode = mode"
                            >
                                {{ mode }}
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
                            aria-label="End date"
                            class="field"
                        />
                        <input
                            v-model="form.end_time"
                            type="time"
                            required
                            aria-label="End time"
                            class="field"
                        />
                    </div>
                    <div v-else class="grid grid-cols-2 gap-3">
                        <div class="relative">
                            <input
                                v-model.number="durationHours"
                                type="number"
                                min="0"
                                aria-label="Duration hours"
                                class="field pr-16"
                            />
                            <span
                                class="pointer-events-none absolute inset-y-0 right-3.5 flex items-center text-xs text-neutral-500"
                                >hours</span
                            >
                        </div>
                        <div class="relative">
                            <input
                                v-model.number="durationMinutes"
                                type="number"
                                min="0"
                                max="59"
                                aria-label="Duration minutes"
                                class="field pr-16"
                            />
                            <span
                                class="pointer-events-none absolute inset-y-0 right-3.5 flex items-center text-xs text-neutral-500"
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

            <section :class="sectionClasses">
                <h3 :class="sectionHeadingClasses">
                    <i
                        class="ti ti-map-pin text-emerald-300"
                        aria-hidden="true"
                    />
                    Where
                </h3>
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

            <section :class="sectionClasses">
                <h3 :class="sectionHeadingClasses">
                    <i
                        class="ti ti-adjustments-horizontal text-emerald-300"
                        aria-hidden="true"
                    />
                    Options
                </h3>
                <div class="flex items-center justify-between gap-3">
                    <label
                        class="flex items-center gap-2.5 text-sm text-neutral-200"
                    >
                        <input
                            v-model="form.limit_capacity"
                            type="checkbox"
                            class="size-4 rounded accent-emerald-400"
                        />
                        Limit how many people can come
                    </label>
                    <input
                        v-model.number="form.capacity"
                        type="number"
                        min="1"
                        aria-label="Capacity"
                        :disabled="!form.limit_capacity"
                        :placeholder="
                            form.limit_capacity ? 'How many?' : 'No limit'
                        "
                        class="field w-28 shrink-0"
                    />
                </div>
                <p class="mt-2 text-xs text-neutral-500">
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
                    class="mt-4 flex flex-col gap-2 border-t border-white/[0.07] pt-4 sm:flex-row sm:items-center sm:justify-between"
                >
                    <label
                        for="edit-event-reminder"
                        class="text-sm text-neutral-200"
                        >Remind everyone</label
                    >
                    <select
                        id="edit-event-reminder"
                        v-model.number="form.reminder_offset"
                        class="field sm:w-auto"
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

            <div
                class="flex flex-col gap-4 surface p-5 sm:flex-row sm:items-center sm:justify-between sm:p-6"
            >
                <p class="flex items-start gap-2 text-xs text-neutral-500">
                    <i
                        class="ti ti-bell mt-px text-sm text-neutral-400"
                        aria-hidden="true"
                    />
                    Attendees and waitlisted invitees will be notified of any
                    changes a few minutes after you're done editing.
                </p>
                <div class="flex shrink-0 flex-col-reverse gap-2 sm:flex-row">
                    <button
                        type="button"
                        class="btn btn-secondary"
                        @click="emit('close')"
                    >
                        Cancel
                    </button>
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="btn btn-primary"
                    >
                        <i
                            v-if="form.processing"
                            class="ti ti-loader-2 animate-spin"
                            aria-hidden="true"
                        />
                        {{ form.processing ? 'Saving…' : 'Save changes' }}
                    </button>
                </div>
            </div>
        </form>
    </div>
</template>
