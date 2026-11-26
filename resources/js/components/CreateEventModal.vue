<script setup lang="ts">
import { addMinutesToDateTime } from '@/lib/utils';
import { store } from '@/routes/events';
import { cover as coverRoute } from '@/routes/event-planner';
import type {
    EventCoverPreset,
    EventLocationType,
    InviteableConnection,
    PlannerCover,
    PlannerResult,
    PlannerTheme,
    PlannerVenue,
} from '@/types';
import { HttpResponseError } from '@inertiajs/core';
import { Link, useForm, useHttp } from '@inertiajs/vue3';
import { computed, nextTick, ref, watch } from 'vue';
import { index as peopleIndex } from '@/routes/people';
import AiEventPlanner from '@/components/AiEventPlanner.vue';
import EventCoverPicker from '@/components/EventCoverPicker.vue';
import EventLocationField from '@/components/EventLocationField.vue';
import UserAvatar from '@/components/UserAvatar.vue';

const props = defineProps<{
    connections: InviteableConnection[];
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

/**
 * choose: pick AI or manual. planner: the AI conversation. details: the
 * event form both routes finish in.
 */
type Step = 'choose' | 'planner' | 'details';

const step = ref<Step>('choose');
const plannerOpened = ref(false);

/** The venue picked in the AI planner, while the form still uses it. */
const plannerVenue = ref<PlannerVenue | null>(null);

const form = useForm({
    name: '',
    description: '',
    location: '',
    location_type: 'address' as EventLocationType,
    place_id: '',
    formatted_address: '',
    latitude: null as number | null,
    longitude: null as number | null,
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
    theme: '',
    /**
     * Paint an AI backdrop for the event page. Only ever at the host's
     * request: on for the AI planner route, off for manual events, so a
     * manual event never calls Gemini.
     */
    ai_background: false,
});

/** The theme card picked in the AI planner, if any. */
const plannerTheme = ref<PlannerTheme | null>(null);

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

/*
 * AI suggestions. The host's own words always win: a new suggestion only
 * replaces the field when it's empty or still holds the previous
 * suggestion, otherwise it's offered as a one-click option.
 */
const suggestedTitle = ref<string | null>(null);
const suggestedDescription = ref<string | null>(null);

const titleIsSuggestion = computed(
    () => suggestedTitle.value !== null && form.name === suggestedTitle.value,
);
const descriptionIsSuggestion = computed(
    () =>
        suggestedDescription.value !== null &&
        suggestedDescription.value !== '' &&
        form.description === suggestedDescription.value,
);

function offerSuggestions(title: string, description: string) {
    if (form.name.trim() === '' || form.name === suggestedTitle.value) {
        form.name = title;
    }

    if (
        form.description.trim() === '' ||
        form.description === suggestedDescription.value
    ) {
        form.description = description;
    }

    suggestedTitle.value = title;
    suggestedDescription.value = description;
}

/* AI cover generation. */
const aiCover = ref<PlannerCover | null>(null);
const useAiCover = ref(false);
const coverError = ref<string | null>(null);
const coverTheme = ref<string | null>(null);
const coverRequest = useHttp<{ theme: string; fresh: boolean }, PlannerCover>({
    theme: '',
    fresh: false,
});

async function generateCover(theme: string, fresh = false) {
    if (!fresh && theme === coverTheme.value && aiCover.value) {
        return;
    }

    coverRequest.cancel();
    coverTheme.value = theme;
    coverError.value = null;
    coverRequest.theme = theme;
    coverRequest.fresh = fresh;

    if (!form.cover_image) {
        useAiCover.value = true;
    }

    try {
        aiCover.value = await coverRequest.post(coverRoute.url());
    } catch (caught) {
        if (coverRequest.theme !== theme) {
            return;
        }

        useAiCover.value = false;
        coverError.value =
            caught instanceof HttpResponseError &&
            caught.response.status === 503
                ? "AI covers aren't available right now."
                : "We couldn't paint a cover this time.";
    }
}

function regenerateCover() {
    // Manual covers follow the latest name and description.
    const theme =
        (plannerTheme.value ? '' : manualCoverTheme.value) || coverTheme.value;

    if (theme) {
        generateCover(theme, true);
    }
}

/**
 * The manual route's "Create with AI": paint a cover from what the host
 * has written so far.
 */
const manualCoverTheme = computed(() =>
    [form.name.trim(), form.description.trim()]
        .filter(Boolean)
        .join('. ')
        .slice(0, 150),
);

function generateManualCover() {
    if (manualCoverTheme.value !== '') {
        generateCover(manualCoverTheme.value, true);
    }
}

/* Moving between steps. */
const planner = ref<InstanceType<typeof AiEventPlanner> | null>(null);

function openPlanner() {
    plannerOpened.value = true;
    step.value = 'planner';
    nextTick(() => planner.value?.focus());
}

function openManual() {
    usePlannerVenue(null);
    step.value = 'details';
}

function usePlannerVenue(venue: PlannerVenue | null) {
    plannerVenue.value = venue;

    if (venue) {
        form.location = venue.name;
        form.location_type = 'google_place';
        form.place_id = venue.placeId;
        form.formatted_address = venue.address ?? '';
        form.latitude = venue.latitude;
        form.longitude = venue.longitude;
    } else if (form.location_type === 'google_place') {
        form.location = '';
        form.location_type = 'address';
        form.place_id = '';
        form.formatted_address = '';
        form.latitude = null;
        form.longitude = null;
    }
}

function completePlanner(result: PlannerResult) {
    usePlannerVenue(result.venue);
    form.ai_background = true;
    plannerTheme.value = result.theme;
    form.theme = result.theme
        ? `${result.theme.imageSubject}, ${result.theme.description}`
        : (result.details?.coverTheme ?? '');

    if (result.details) {
        offerSuggestions(result.details.title, result.details.description);

        if (!form.cover_image && !useAiCover.value) {
            form.cover_preset = result.details.coverPreset;
        }

        generateCover(result.details.coverTheme);
    }

    step.value = 'details';
}

function backFromDetails() {
    step.value = plannerOpened.value ? 'planner' : 'choose';
}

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
            ai_cover:
                useAiCover.value && aiCover.value && !data.cover_image
                    ? aiCover.value.name
                    : null,
        };
    }).post(store.url(), {
        preserveScroll: true,
        onSuccess: () => emit('close'),
    });
}
</script>

<template>
    <div
        class="fixed inset-0 z-20 flex items-start justify-center overflow-y-auto bg-black/75 p-3 backdrop-blur-sm"
        @click.self="emit('close')"
    >
        <Transition name="step" mode="out-in">
            <section
                v-if="step === 'choose'"
                key="choose"
                class="relative my-8 w-full max-w-2xl overflow-hidden rounded-2xl border border-white/10 bg-neutral-900 p-6 shadow-2xl shadow-black/50 sm:p-8"
                aria-labelledby="create-event-title"
            >
                <div
                    class="pointer-events-none absolute -top-32 left-1/2 size-80 -translate-x-1/2 rounded-full bg-emerald-500/10 blur-3xl"
                    aria-hidden="true"
                />
                <button
                    type="button"
                    class="absolute top-4 right-4 z-10 flex size-9 items-center justify-center rounded-full text-neutral-400 transition-colors hover:bg-white/5 hover:text-white"
                    aria-label="Close"
                    @click="emit('close')"
                >
                    <i class="ti ti-x text-xl" aria-hidden="true" />
                </button>

                <div class="relative text-center">
                    <p
                        class="text-xs font-semibold tracking-[0.2em] text-emerald-300 uppercase"
                    >
                        New event
                    </p>
                    <h2
                        id="create-event-title"
                        class="mt-2 text-2xl font-semibold text-white"
                    >
                        How do you want to start?
                    </h2>
                </div>

                <div
                    class="relative mt-7 grid grid-cols-1 gap-4 sm:grid-cols-2"
                >
                    <button
                        type="button"
                        class="group/option relative flex flex-col items-start overflow-hidden rounded-2xl bg-gradient-to-br from-emerald-500/20 via-emerald-500/5 to-transparent p-5 text-left ring-1 ring-emerald-300/30 transition duration-200 hover:-translate-y-0.5 hover:shadow-xl hover:shadow-emerald-500/10 hover:ring-emerald-300/60 focus-visible:ring-2 focus-visible:ring-emerald-300 focus-visible:outline-none motion-reduce:transition-none"
                        @click="openPlanner"
                    >
                        <span
                            class="flex size-12 items-center justify-center rounded-xl bg-gradient-to-br from-emerald-400 to-teal-600 text-neutral-950 shadow-lg shadow-emerald-500/25 transition-transform group-hover/option:scale-105"
                            aria-hidden="true"
                        >
                            <i class="ti ti-sparkles text-2xl" />
                        </span>
                        <span
                            class="mt-4 flex items-center gap-2 text-lg font-semibold text-white"
                        >
                            Help me choose
                            <span
                                class="rounded-full bg-emerald-400/15 px-2 py-0.5 text-[10px] font-semibold tracking-wider text-emerald-200 uppercase"
                                >AI</span
                            >
                        </span>
                        <span class="mt-1 text-sm text-neutral-300">
                            Let AI help you discover the perfect event theme and
                            venue.
                        </span>
                        <span
                            class="mt-4 inline-flex items-center gap-1 text-sm font-medium text-emerald-300"
                        >
                            Start planning
                            <i
                                class="ti ti-arrow-right transition-transform group-hover/option:translate-x-0.5"
                                aria-hidden="true"
                            />
                        </span>
                    </button>

                    <button
                        type="button"
                        class="group/option relative flex flex-col items-start rounded-2xl bg-white/[0.03] p-5 text-left ring-1 ring-white/10 transition duration-200 hover:-translate-y-0.5 hover:bg-white/[0.05] hover:ring-white/25 focus-visible:ring-2 focus-visible:ring-emerald-300 focus-visible:outline-none motion-reduce:transition-none"
                        @click="openManual"
                    >
                        <span
                            class="flex size-12 items-center justify-center rounded-xl bg-white/5 text-emerald-300 ring-1 ring-white/10 transition-transform group-hover/option:scale-105"
                            aria-hidden="true"
                        >
                            <i class="ti ti-map-pin text-2xl" />
                        </span>
                        <span class="mt-4 text-lg font-semibold text-white">
                            Enter location manually
                        </span>
                        <span class="mt-1 text-sm text-neutral-300">
                            Already know where you're hosting? Enter an address
                            or custom location.
                        </span>
                        <span
                            class="mt-4 inline-flex items-center gap-1 text-sm font-medium text-neutral-300 group-hover/option:text-white"
                        >
                            Fill in details
                            <i
                                class="ti ti-arrow-right transition-transform group-hover/option:translate-x-0.5"
                                aria-hidden="true"
                            />
                        </span>
                    </button>
                </div>
            </section>
        </Transition>

        <div
            v-if="plannerOpened"
            v-show="step === 'planner'"
            class="w-full max-w-6xl"
        >
            <AiEventPlanner
                ref="planner"
                @back="step = 'choose'"
                @manual="openManual"
                @complete="completePlanner"
            />
        </div>

        <form
            v-if="step === 'details'"
            class="my-6 w-full max-w-2xl animate-rise space-y-3 sm:my-10"
            @submit.prevent="submit"
        >
            <div class="flex items-center gap-2 px-1 pb-1">
                <button
                    type="button"
                    class="-ml-2 flex size-9 items-center justify-center rounded-full text-neutral-400 transition-colors hover:bg-white/5 hover:text-white"
                    :aria-label="
                        plannerOpened ? 'Back to the AI planner' : 'Back'
                    "
                    @click="backFromDetails"
                >
                    <i class="ti ti-arrow-left text-xl" aria-hidden="true" />
                </button>
                <div class="min-w-0 flex-1">
                    <p class="eyebrow">New event</p>
                    <h2
                        class="mt-1.5 text-2xl font-bold tracking-tight text-white"
                    >
                        Event details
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
            </div>

            <EventCoverPicker
                v-model:file="form.cover_image"
                v-model:preset="form.cover_preset"
                v-model:use-generated="useAiCover"
                :presets="coverPresets"
                :error="form.errors.cover_image"
                :generated="aiCover"
                :generating="coverRequest.processing"
                :generation-error="coverError"
                :can-generate="manualCoverTheme !== ''"
                @regenerate="regenerateCover"
                @generate="generateManualCover"
            />

            <label
                class="flex cursor-pointer items-start gap-2.5 rounded-2xl bg-emerald-400/[0.07] px-4 py-3.5 text-xs text-emerald-100/80 ring-1 ring-emerald-300/20 ring-inset"
            >
                <input
                    v-model="form.ai_background"
                    type="checkbox"
                    class="mt-0.5 size-4 shrink-0 rounded accent-emerald-400"
                />
                <i
                    :class="[
                        'ti mt-px text-base text-emerald-300',
                        plannerTheme
                            ? `ti-${plannerTheme.icon}`
                            : 'ti-sparkles',
                    ]"
                    aria-hidden="true"
                />
                <span>
                    <template v-if="plannerTheme">
                        Theme:
                        <span class="font-semibold text-white">{{
                            plannerTheme.title
                        }}</span
                        >. Paint an AI background for the event page to match.
                    </template>
                    <template v-else>
                        Paint an AI background for the event page from its name
                        and description.
                    </template>
                    <span class="block text-emerald-100/50"
                        >Optional. Your event is created either way.</span
                    >
                </span>
            </label>

            <section :class="sectionClasses">
                <div class="mb-1.5 flex items-center justify-between gap-2">
                    <label
                        for="create-event-name"
                        class="block text-xs text-neutral-400"
                        >Event name</label
                    >
                    <span
                        v-if="titleIsSuggestion"
                        class="inline-flex items-center gap-2 text-xs"
                    >
                        <span
                            class="inline-flex items-center gap-1 text-emerald-300"
                        >
                            <i class="ti ti-sparkles" aria-hidden="true" />
                            AI suggestion. Edit it freely.
                        </span>
                        <button
                            type="button"
                            class="text-neutral-400 underline-offset-2 hover:text-white hover:underline"
                            @click="form.name = ''"
                        >
                            Write my own
                        </button>
                    </span>
                    <button
                        v-else-if="suggestedTitle"
                        type="button"
                        class="inline-flex max-w-[60%] items-center gap-1 truncate text-xs text-emerald-300 hover:text-emerald-200"
                        @click="form.name = suggestedTitle"
                    >
                        <i class="ti ti-sparkles" aria-hidden="true" />
                        Use “{{ suggestedTitle }}”
                    </button>
                </div>
                <input
                    id="create-event-name"
                    v-model="form.name"
                    required
                    placeholder="Friday board game night"
                    class="field"
                />
                <p v-if="form.errors.name" class="mt-1 text-xs text-red-400">
                    {{ form.errors.name }}
                </p>

                <div
                    class="mt-4 mb-1.5 flex items-center justify-between gap-2"
                >
                    <label
                        for="create-event-description"
                        class="block text-xs text-neutral-400"
                        >Description
                        <span class="text-neutral-600">(optional)</span></label
                    >
                    <span
                        v-if="descriptionIsSuggestion"
                        class="inline-flex items-center gap-2 text-xs"
                    >
                        <span
                            class="inline-flex items-center gap-1 text-emerald-300"
                        >
                            <i class="ti ti-sparkles" aria-hidden="true" />
                            AI suggestion
                        </span>
                        <button
                            type="button"
                            class="text-neutral-400 underline-offset-2 hover:text-white hover:underline"
                            @click="form.description = ''"
                        >
                            Skip it
                        </button>
                    </span>
                    <button
                        v-else-if="suggestedDescription"
                        type="button"
                        class="inline-flex items-center gap-1 text-xs text-emerald-300 hover:text-emerald-200"
                        @click="form.description = suggestedDescription"
                    >
                        <i class="ti ti-sparkles" aria-hidden="true" />
                        Use the AI description
                    </button>
                </div>
                <textarea
                    id="create-event-description"
                    v-model="form.description"
                    rows="3"
                    placeholder="Bring a game if you have one. Snacks provided."
                    class="field"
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
                        <label class="mb-1.5 block text-xs text-neutral-400"
                            >Date</label
                        >
                        <input
                            v-model="form.date"
                            type="date"
                            required
                            class="field"
                        />
                    </div>
                    <div>
                        <label class="mb-1.5 block text-xs text-neutral-400"
                            >Starts</label
                        >
                        <input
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
                            class="field"
                        />
                        <input
                            v-model="form.end_time"
                            type="time"
                            required
                            class="field"
                        />
                    </div>
                    <div v-else class="grid grid-cols-2 gap-3">
                        <div class="relative">
                            <input
                                v-model.number="durationHours"
                                type="number"
                                min="0"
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

                <template v-if="plannerVenue">
                    <div
                        class="flex items-center gap-3 rounded-xl bg-emerald-400/10 p-2.5 ring-1 ring-emerald-300/25 ring-inset"
                    >
                        <img
                            v-if="plannerVenue.photoUrl"
                            :src="plannerVenue.photoUrl"
                            alt=""
                            class="size-14 shrink-0 rounded-md object-cover"
                        />
                        <span
                            v-else
                            class="flex size-14 shrink-0 items-center justify-center rounded-md bg-white/5 text-emerald-300"
                            aria-hidden="true"
                        >
                            <i class="ti ti-map-pin text-2xl" />
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="font-semibold text-white">
                                {{ plannerVenue.name }}
                            </p>
                            <p
                                v-if="plannerVenue.address"
                                class="text-xs text-neutral-300"
                            >
                                {{ plannerVenue.address }}
                            </p>
                            <p
                                class="mt-0.5 inline-flex items-center gap-1 text-[11px] text-emerald-300"
                            >
                                <i class="ti ti-sparkles" aria-hidden="true" />
                                Picked with the AI planner
                            </p>
                        </div>
                    </div>
                    <div class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs">
                        <button
                            type="button"
                            class="font-medium text-emerald-300 hover:text-emerald-200"
                            @click="step = 'planner'"
                        >
                            Change venue
                        </button>
                        <button
                            type="button"
                            class="text-neutral-400 hover:text-white"
                            @click="usePlannerVenue(null)"
                        >
                            Enter a location manually instead
                        </button>
                    </div>
                </template>

                <EventLocationField
                    v-else
                    v-model:location="form.location"
                    v-model:location-type="form.location_type"
                    v-model:place-id="form.place_id"
                    v-model:formatted-address="form.formatted_address"
                    v-model:latitude="form.latitude"
                    v-model:longitude="form.longitude"
                    :error="form.errors.location"
                />

                <p
                    v-if="plannerVenue && form.errors.location"
                    class="mt-1 text-xs text-red-400"
                >
                    {{ form.errors.location }}
                </p>
            </section>

            <section :class="sectionClasses">
                <div class="mb-3 flex items-center justify-between gap-3">
                    <h3
                        class="flex items-center gap-2 text-sm font-semibold text-white"
                    >
                        <i
                            class="ti ti-users text-emerald-300"
                            aria-hidden="true"
                        />
                        Who's invited
                    </h3>
                    <span class="text-xs text-neutral-500 tabular-nums">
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
                        class="font-medium text-emerald-300 transition-colors hover:text-emerald-200"
                        >Add people on the People page</Link
                    >
                    first.
                </p>

                <template v-else>
                    <div class="relative">
                        <i
                            class="ti ti-search pointer-events-none absolute inset-y-0 left-3.5 flex items-center text-neutral-500"
                            aria-hidden="true"
                        />
                        <input
                            v-model="search"
                            type="search"
                            placeholder="Filter your connections"
                            aria-label="Filter your connections"
                            class="field pl-10"
                        />
                    </div>
                    <div
                        class="mt-2 max-h-72 space-y-0.5 overflow-y-auto rounded-xl bg-black/20 p-1.5 ring-1 ring-white/[0.06] ring-inset"
                    >
                        <label
                            v-for="person in visibleConnections"
                            :key="person.id"
                            class="flex cursor-pointer items-center gap-3 rounded-lg px-2.5 py-2 transition-colors"
                            :class="
                                form.invitee_ids.includes(person.id)
                                    ? 'bg-emerald-400/10 ring-1 ring-emerald-300/25 ring-inset'
                                    : 'hover:bg-white/[0.04]'
                            "
                        >
                            <input
                                v-model="form.invitee_ids"
                                type="checkbox"
                                :value="person.id"
                                class="size-4 rounded accent-emerald-400"
                            />
                            <UserAvatar
                                :first-name="person.firstName"
                                :last-name="person.lastName"
                                :seed="person.id"
                                size="sm"
                            />
                            <span class="truncate text-sm text-white">{{
                                fullName(person)
                            }}</span>
                        </label>
                        <p
                            v-if="visibleConnections.length === 0"
                            class="px-2.5 py-3 text-center text-sm text-neutral-500"
                        >
                            No connections match “{{ search }}”.
                        </p>
                    </div>
                </template>
                <p
                    v-if="form.errors.invitee_ids"
                    class="mt-1 text-xs text-red-400"
                >
                    {{ form.errors.invitee_ids }}
                </p>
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
                        :disabled="!form.limit_capacity"
                        :placeholder="
                            form.limit_capacity ? 'How many?' : 'No limit'
                        "
                        aria-label="Capacity"
                        class="field w-28 shrink-0"
                    />
                </div>
                <p class="mt-2 text-xs text-neutral-500">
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
                    class="mt-4 flex flex-col gap-2 border-t border-white/[0.07] pt-4 sm:flex-row sm:items-center sm:justify-between"
                >
                    <label
                        for="create-event-reminder"
                        class="text-sm text-neutral-200"
                        >Remind everyone</label
                    >
                    <select
                        id="create-event-reminder"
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
                class="flex flex-col-reverse gap-2 surface p-5 sm:flex-row sm:items-center sm:justify-end sm:p-6"
            >
                <button
                    type="button"
                    class="btn btn-secondary"
                    @click="emit('close')"
                >
                    Cancel
                </button>
                <button
                    type="submit"
                    :disabled="form.processing || connections.length === 0"
                    class="btn btn-primary"
                >
                    <i
                        v-if="form.processing"
                        class="ti ti-loader-2 animate-spin"
                        aria-hidden="true"
                    />
                    {{ form.processing ? 'Creating…' : 'Create and invite' }}
                </button>
            </div>
        </form>
    </div>
</template>

<style scoped>
.step-enter-active,
.step-leave-active {
    transition:
        opacity 200ms ease,
        transform 200ms ease;
}

.step-enter-from,
.step-leave-to {
    opacity: 0;
    transform: translateY(8px) scale(0.99);
}

@media (prefers-reduced-motion: reduce) {
    .step-enter-active,
    .step-leave-active {
        transition: none;
    }
}
</style>
