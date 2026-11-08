<script setup lang="ts">
import { addMinutesToDateTime, initials } from '@/lib/utils';
import { store } from '@/routes/events';
import type { EventCoverPreset, InviteableConnection } from '@/types';
import { Link, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { index as peopleIndex } from '@/routes/people';
import EventCoverPicker from '@/components/EventCoverPicker.vue';
import PlaceAutocomplete from '@/components/PlaceAutocomplete.vue';

const props = defineProps<{
    connections: InviteableConnection[];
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

const form = useForm({
    name: '',
    description: '',
    location: '',
    place_id: '',
    formatted_address: '',
    cover_image: null as File | null,
    cover_preset: props.coverPresets[0]?.key ?? '',
    date: '',
    start_time: '',
    end_date: '',
    end_time: '',
    starts_at: '',
    ends_at: '',
    limit_capacity: false,
    capacity: null as number | null,
    reminder_offset: 1440,
    invitee_ids: [] as number[],
});

const search = ref('');
const endMode = ref<'time' | 'duration'>('time');
const durationHours = ref(1);
const durationMinutes = ref(0);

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

function fullName(person: InviteableConnection): string {
    return person.displayName ?? `${person.firstName} ${person.lastName}`;
}

const visibleConnections = computed(() => {
    const term = search.value.trim().toLowerCase();

    return props.connections
        .filter((person) => fullName(person).toLowerCase().includes(term))
        .sort(
            (a, b) =>
                Number(form.invitee_ids.includes(b.id)) -
                Number(form.invitee_ids.includes(a.id)),
        );
});

function submit() {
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
            starts_at: `${data.date} ${data.start_time}`,
            ends_at: endsAt,
            capacity: data.limit_capacity ? data.capacity : null,
        };
    }).post(store.url(), {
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
            <h2 class="text-xl font-semibold text-white">New event</h2>

            <EventCoverPicker
                v-model:file="form.cover_image"
                v-model:preset="form.cover_preset"
                :presets="coverPresets"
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

                <PlaceAutocomplete
                    v-model="form.location"
                    v-model:place-id="form.place_id"
                    v-model:formatted-address="form.formatted_address"
                />

                <p
                    v-if="form.errors.location"
                    class="mt-1 text-xs text-red-400"
                >
                    {{ form.errors.location }}
                </p>
            </section>

            <section
                class="rounded-xl border border-neutral-800 bg-neutral-900 p-4"
            >
                <div class="mb-2 flex items-center justify-between">
                    <h3 class="text-sm font-medium text-white">
                        Who's invited
                    </h3>
                    <span class="text-xs text-neutral-500">
                        {{ form.invitee_ids.length }} of
                        {{ connections.length }} selected
                    </span>
                </div>

                <p
                    v-if="connections.length === 0"
                    class="text-sm text-neutral-500"
                >
                    You need at least one connection to create an event.
                    <Link
                        :href="peopleIndex()"
                        class="font-medium text-blue-400 hover:text-blue-300"
                        >Add people on the People page</Link
                    >
                    first.
                </p>

                <template v-else>
                    <input
                        v-model="search"
                        type="search"
                        placeholder="Filter your connections"
                        :class="inputClasses"
                    />
                    <div
                        class="mt-2 max-h-72 overflow-y-auto rounded-lg border border-neutral-800"
                    >
                        <label
                            v-for="person in visibleConnections"
                            :key="person.id"
                            class="flex cursor-pointer items-center gap-3 border-b border-neutral-800 px-3 py-2 last:border-b-0"
                            :class="
                                form.invitee_ids.includes(person.id)
                                    ? 'bg-blue-950/50'
                                    : ''
                            "
                        >
                            <input
                                v-model="form.invitee_ids"
                                type="checkbox"
                                :value="person.id"
                            />
                            <span
                                class="flex h-7 w-7 items-center justify-center rounded-full bg-neutral-800 text-xs text-neutral-300"
                            >
                                {{
                                    initials(person.firstName, person.lastName)
                                }}
                            </span>
                            <span class="text-sm text-white">{{
                                fullName(person)
                            }}</span>
                        </label>
                    </div>
                </template>
                <p
                    v-if="form.errors.invitee_ids"
                    class="mt-1 text-xs text-red-400"
                >
                    {{ form.errors.invitee_ids }}
                </p>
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
                    With a limit set, anyone who accepts after it fills joins a
                    waitlist.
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
                    :disabled="form.processing || connections.length === 0"
                    class="rounded-md bg-brand px-4 py-2 text-sm font-medium text-white transition-colors hover:bg-brand-hover disabled:opacity-60"
                >
                    Create and invite
                </button>
            </div>
        </form>
    </div>
</template>
