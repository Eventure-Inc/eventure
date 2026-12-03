<script setup lang="ts">
import {
    details as detailsRoute,
    message as messageRoute,
} from '@/routes/event-planner';
import type {
    PlannerCriteria,
    PlannerDetails,
    PlannerMessage,
    PlannerReply,
    PlannerResult,
    PlannerTheme,
    PlannerVenue,
} from '@/types';
import PlannerThemeCard from '@/components/PlannerThemeCard.vue';
import { loadThemeImages, themeImageUrls } from '@/lib/themeImages';
import { HttpResponseError } from '@inertiajs/core';
import { useHttp } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, ref } from 'vue';

const emit = defineEmits<{
    back: [];
    manual: [];
    complete: [result: PlannerResult];
}>();

type Turn = PlannerMessage & {
    id: number;
    themes?: PlannerTheme[];
    venues?: PlannerVenue[] | null;
    venueNotice?: string | null;
    searchQuery?: string | null;
};

/** Matches InterpretPlannerMessage::MAX_TURNS on the server. */
const MAX_TURNS = 30;

/**
 * The themes offered before the host has said anything. Their pictures
 * are drawn once and then shared by everyone.
 */
const starterThemes: PlannerTheme[] = [
    {
        title: 'Sports event',
        description: 'Game day with friends: courts, fields or a tournament.',
        icon: 'ball-basketball',
        imageSubject: 'basketball, volleyball and a gold trophy',
    },
    {
        title: 'Work dinner',
        description: 'A relaxed dinner meeting with colleagues or clients.',
        icon: 'tools-kitchen-2',
        imageSubject: 'elegant dinner table with wine glasses and candles',
    },
    {
        title: 'Birthday party',
        description: 'Cake, balloons and all your favorite people.',
        icon: 'cake',
        imageSubject: 'birthday cake with candles, balloons and gifts',
    },
    {
        title: 'Pool party',
        description: 'Sun, water and a summer playlist.',
        icon: 'swimming',
        imageSubject: 'swimming pool with a float, sunglasses and a beach ball',
    },
];

const turns = ref<Turn[]>([]);
const criteria = ref<PlannerCriteria | null>(null);
const draft = ref('');
const error = ref<string | null>(null);
const selectedVenue = ref<PlannerVenue | null>(null);
/** The theme card the host picked: it becomes the event's theme. */
const selectedTheme = ref<PlannerTheme | null>(null);
const thread = ref<HTMLElement | null>(null);
const input = ref<HTMLTextAreaElement | null>(null);
let nextTurnId = 1;

/** The browser's coarse location, if it was granted; never shown to the host. */
const coords = ref<{ latitude: number; longitude: number } | null>(null);

const messageRequest = useHttp<
    {
        messages: PlannerMessage[];
        criteria: PlannerCriteria | null;
        theme: string | null;
        latitude: number | null;
        longitude: number | null;
    },
    PlannerReply
>({
    messages: [],
    criteria: null,
    theme: null,
    latitude: null,
    longitude: null,
});

const detailsRequest = useHttp<
    {
        messages: PlannerMessage[];
        criteria: PlannerCriteria | null;
        venue: {
            name: string;
            address: string | null;
            category: string | null;
        };
    },
    PlannerDetails
>({
    messages: [],
    criteria: null,
    venue: { name: '', address: null, category: null },
});

const thinking = computed(() => messageRequest.processing);

/**
 * Whether no AI reply so far has offered theme cards, so the starter
 * themes are the ones to show when the host wants to (re)pick a theme.
 */
const noSuggestedThemes = computed(
    () => !turns.value.some((turn) => turn.themes?.length),
);

/**
 * An example that doesn't claim a city once the host's real location is
 * known, so it doesn't contradict the "using your location" badge.
 */
const examplePrompt = computed(() =>
    coords.value
        ? 'a graduation party for 40 people'
        : 'a graduation party for 40 people in Flint',
);

const criteriaChips = computed(() => {
    const current = criteria.value;

    if (!current) {
        return selectedTheme.value
            ? [
                  {
                      icon: `ti-${selectedTheme.value.icon}`,
                      label: selectedTheme.value.title,
                  },
              ]
            : [];
    }

    return [
        selectedTheme.value && {
            icon: `ti-${selectedTheme.value.icon}`,
            label: selectedTheme.value.title,
        },
        current.event_type && {
            icon: 'ti-confetti',
            label: current.event_type,
        },
        current.area && { icon: 'ti-map-pin', label: current.area },
        current.group_size && {
            icon: 'ti-users',
            label: `${current.group_size} people`,
        },
        current.setting && {
            icon: current.setting === 'outdoor' ? 'ti-sun' : 'ti-building',
            label: current.setting === 'outdoor' ? 'Outdoors' : 'Indoors',
        },
        current.budget && {
            icon: 'ti-coin',
            label: `${current.budget[0].toUpperCase()}${current.budget.slice(1)} budget`,
        },
        current.venue_type && {
            icon: 'ti-building-store',
            label: current.venue_type,
        },
        ...current.requirements.map((requirement) => ({
            icon: 'ti-check',
            label: requirement,
        })),
    ].filter((chip): chip is { icon: string; label: string } => Boolean(chip));
});

/**
 * The conversation as the server expects it: the most recent turns, and
 * always starting with something the host said.
 */
function conversation(): PlannerMessage[] {
    const recent = turns.value
        .slice(-MAX_TURNS)
        .map(({ role, content }) => ({ role, content }));

    while (recent.length > 0 && recent[0].role !== 'user') {
        recent.shift();
    }

    return recent;
}

function scrollToBottom() {
    nextTick(() => {
        thread.value?.scrollTo({
            top: thread.value.scrollHeight,
            behavior: 'smooth',
        });
    });
}

function errorMessage(caught: unknown, fallback: string): string {
    if (caught instanceof HttpResponseError) {
        if (caught.response.status === 429) {
            return "You're going a little fast. Wait a moment and try again.";
        }

        try {
            const body = JSON.parse(String(caught.response.data)) as {
                message?: string;
            };

            if (body.message) {
                return body.message;
            }
        } catch {
            // Not JSON: fall through to the generic message.
        }
    }

    return fallback;
}

async function ask() {
    error.value = null;
    messageRequest.messages = conversation();
    messageRequest.criteria = criteria.value;
    messageRequest.theme = selectedTheme.value?.title ?? null;
    messageRequest.latitude = coords.value?.latitude ?? null;
    messageRequest.longitude = coords.value?.longitude ?? null;
    scrollToBottom();

    try {
        const reply = await messageRequest.post(messageRoute.url());

        criteria.value = reply.criteria;
        loadThemeImages(reply.themes.map((theme) => theme.imageSubject));
        turns.value.push({
            id: nextTurnId++,
            role: 'assistant',
            content: reply.reply,
            themes: reply.themes,
            venues: reply.venues,
            venueNotice: reply.venueNotice,
            searchQuery: reply.searchQuery,
        });
    } catch (caught) {
        error.value = errorMessage(
            caught,
            'Something went wrong reaching the AI planner. Please try again.',
        );
    }

    scrollToBottom();
    nextTick(() => input.value?.focus());
}

function send(text?: string) {
    const content = (text ?? draft.value).trim();

    if (content === '' || thinking.value) {
        return;
    }

    turns.value.push({ id: nextTurnId++, role: 'user', content });
    draft.value = '';
    ask();
}

function retry() {
    if (turns.value.at(-1)?.role === 'user') {
        ask();
    }
}

function startOver() {
    messageRequest.cancel();
    turns.value = [];
    criteria.value = null;
    selectedVenue.value = null;
    selectedTheme.value = null;
    error.value = null;
    draft.value = '';
    nextTick(() => input.value?.focus());
}

function onKeydown(event: KeyboardEvent) {
    if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
        event.preventDefault();
        send();
    }
}

function chooseTheme(theme: PlannerTheme) {
    if (thinking.value) {
        return;
    }

    selectedTheme.value = theme;
    selectedVenue.value = null;
    send(
        turns.value.length === 0
            ? `I'm planning a ${theme.title.toLowerCase()}.`
            : `Let's go with "${theme.title}".`,
    );
}

/**
 * Let the host pick a different theme: the cards from the latest
 * suggestions (or the starters) show again.
 */
function changeTheme() {
    selectedTheme.value = null;
    scrollToBottom();
}

function toggleVenue(venue: PlannerVenue) {
    selectedVenue.value =
        selectedVenue.value?.placeId === venue.placeId ? null : venue;
}

async function continueWithVenue() {
    const venue = selectedVenue.value;

    if (!venue || detailsRequest.processing) {
        return;
    }

    detailsRequest.messages = conversation();
    detailsRequest.criteria = criteria.value;
    detailsRequest.venue = {
        name: venue.name,
        address: venue.address,
        category: venue.category,
    };

    let details: PlannerDetails | null = null;

    try {
        details = await detailsRequest.post(detailsRoute.url());
    } catch {
        // Suggestions are optional: carry on and let the host write their own.
    }

    emit('complete', { venue, theme: selectedTheme.value, details });
}

function ratingLabel(venue: PlannerVenue): string | null {
    if (venue.rating === null) {
        return null;
    }

    const count =
        venue.ratingCount === null
            ? ''
            : ` (${venue.ratingCount.toLocaleString()})`;

    return `${venue.rating.toFixed(1)}${count}`;
}

onMounted(() => {
    loadThemeImages(starterThemes.map((theme) => theme.imageSubject));

    // Best-effort: venue suggestions work the same without it, just with
    // the host typing their area in chat instead.
    if ('geolocation' in navigator) {
        navigator.geolocation.getCurrentPosition(
            (position) => {
                coords.value = {
                    latitude: position.coords.latitude,
                    longitude: position.coords.longitude,
                };
            },
            () => {
                // Denied, unavailable, or timed out: nothing to do.
            },
            { timeout: 5000, maximumAge: 300000 },
        );
    }
});

defineExpose({ focus: () => input.value?.focus() });
</script>

<template>
    <div
        class="flex h-[calc(100dvh-1.5rem)] w-full flex-col overflow-hidden rounded-2xl border border-white/10 bg-neutral-900 shadow-2xl shadow-black/50"
    >
        <header
            class="relative flex shrink-0 flex-wrap items-start gap-3 overflow-hidden border-b border-white/10 px-4 py-4 sm:flex-nowrap sm:px-6"
        >
            <div
                class="pointer-events-none absolute -top-24 -right-16 size-56 rounded-full bg-emerald-500/15 blur-3xl"
                aria-hidden="true"
            />
            <button
                type="button"
                class="-ml-1 flex size-9 shrink-0 items-center justify-center rounded-full text-neutral-400 transition-colors hover:bg-white/5 hover:text-white"
                aria-label="Back to the ways to create an event"
                @click="emit('back')"
            >
                <i class="ti ti-arrow-left text-xl" aria-hidden="true" />
            </button>
            <div
                class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-emerald-400 to-teal-600 text-neutral-950 shadow-lg shadow-emerald-500/20"
                aria-hidden="true"
            >
                <i class="ti ti-sparkles text-xl" />
            </div>
            <div class="relative min-w-0 flex-1">
                <h2 class="text-lg font-semibold text-white">Plan with AI</h2>
                <p
                    class="text-sm text-neutral-400"
                    :class="{ 'hidden sm:block': turns.length }"
                >
                    Describe your event. Real venues come from Google Maps.
                </p>
                <TransitionGroup
                    v-if="criteriaChips.length"
                    tag="ul"
                    name="chip"
                    class="mt-2.5 flex flex-wrap gap-1.5"
                    aria-label="What the planner is looking for"
                >
                    <li
                        v-for="chip in criteriaChips"
                        :key="chip.label"
                        class="inline-flex items-center gap-1 rounded-full bg-emerald-400/10 px-2.5 py-0.5 text-xs text-emerald-200 ring-1 ring-emerald-300/20"
                    >
                        <i :class="['ti', chip.icon]" aria-hidden="true" />
                        {{ chip.label }}
                    </li>
                </TransitionGroup>
            </div>
            <div
                v-if="selectedTheme || turns.length"
                class="relative flex w-full justify-end gap-2 sm:w-auto sm:shrink-0"
            >
                <button
                    v-if="selectedTheme"
                    type="button"
                    class="shrink-0 rounded-full px-3 py-1.5 text-xs font-medium whitespace-nowrap text-emerald-200 ring-1 ring-emerald-300/30 transition-colors hover:bg-emerald-400/10"
                    @click="changeTheme"
                >
                    <i class="ti ti-palette" aria-hidden="true" />
                    Change theme
                </button>
                <button
                    v-if="turns.length"
                    type="button"
                    class="shrink-0 rounded-full px-3 py-1.5 text-xs font-medium whitespace-nowrap text-neutral-400 ring-1 ring-white/10 transition-colors hover:bg-white/5 hover:text-white"
                    @click="startOver"
                >
                    <i class="ti ti-refresh" aria-hidden="true" />
                    Start over
                </button>
            </div>
        </header>

        <div
            ref="thread"
            class="min-h-0 flex-1 space-y-5 overflow-y-auto px-4 py-5 sm:px-6"
            aria-live="polite"
        >
            <div v-if="turns.length === 0" class="py-2">
                <div class="text-center">
                    <p class="text-lg font-semibold text-white">
                        What are you planning?
                    </p>
                    <p class="mx-auto mt-1 max-w-md text-sm text-neutral-400">
                        Pick a theme to start, or describe your event below,
                        like “{{ examplePrompt }}”.
                    </p>
                    <span
                        v-if="coords"
                        class="mt-3 inline-flex items-center gap-1.5 rounded-full bg-emerald-400/10 px-4 py-1.5 text-sm font-medium text-emerald-200 ring-1 ring-emerald-300/20"
                    >
                        <i class="ti ti-map-pin text-base" aria-hidden="true" />
                        Using your location to suggest nearby venues
                    </span>
                </div>
                <div class="mt-5 grid grid-cols-2 gap-3 lg:grid-cols-4">
                    <PlannerThemeCard
                        :image-url="themeImageUrls[theme.imageSubject]"
                        v-for="theme in starterThemes"
                        :key="theme.title"
                        :theme="theme"
                        :selected="selectedTheme?.title === theme.title"
                        :disabled="thinking"
                        @choose="chooseTheme"
                    />
                </div>
            </div>

            <TransitionGroup name="turn">
                <div v-for="turn in turns" :key="turn.id">
                    <div v-if="turn.role === 'user'" class="flex justify-end">
                        <p
                            class="max-w-[85%] rounded-2xl rounded-br-md bg-brand px-4 py-2.5 text-sm whitespace-pre-line text-white"
                        >
                            {{ turn.content }}
                        </p>
                    </div>

                    <div v-else class="space-y-3">
                        <div class="flex items-start gap-2.5">
                            <span
                                class="mt-0.5 flex size-7 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-emerald-400 to-teal-600 text-neutral-950"
                                aria-hidden="true"
                            >
                                <i class="ti ti-sparkles text-sm" />
                            </span>
                            <p
                                class="max-w-[85%] rounded-2xl rounded-tl-md bg-white/[0.06] px-4 py-2.5 text-sm text-neutral-100 ring-1 ring-white/10"
                            >
                                {{ turn.content }}
                            </p>
                        </div>

                        <div
                            v-if="turn.themes?.length && !selectedTheme"
                            class="sm:pl-9"
                        >
                            <p
                                class="mb-2 text-xs font-semibold tracking-[0.15em] text-emerald-300/80 uppercase"
                            >
                                Pick a theme
                            </p>
                            <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                                <PlannerThemeCard
                                    :image-url="
                                        themeImageUrls[theme.imageSubject]
                                    "
                                    v-for="theme in turn.themes"
                                    :key="theme.title"
                                    :theme="theme"
                                    :disabled="thinking"
                                    @choose="chooseTheme"
                                />
                            </div>
                        </div>

                        <p
                            v-if="turn.venueNotice"
                            class="ml-9 flex items-start gap-2 rounded-lg bg-amber-400/10 px-3 py-2 text-xs text-amber-200 ring-1 ring-amber-300/20"
                        >
                            <i
                                class="ti ti-alert-triangle mt-px"
                                aria-hidden="true"
                            />
                            <span>
                                {{ turn.venueNotice }}
                                <button
                                    type="button"
                                    class="font-medium underline underline-offset-2 hover:text-white"
                                    @click="emit('manual')"
                                >
                                    Enter a location manually
                                </button>
                            </span>
                        </p>

                        <p
                            v-else-if="turn.venues && turn.venues.length === 0"
                            class="ml-9 text-sm text-neutral-400"
                        >
                            Google didn't find matching venues for that. Try
                            describing it differently, or a nearby area.
                        </p>

                        <div v-if="turn.venues?.length" class="sm:pl-9">
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <article
                                    v-for="venue in turn.venues"
                                    :key="venue.placeId"
                                    class="group/venue relative flex flex-col overflow-hidden rounded-xl bg-neutral-950 ring-1 transition duration-200"
                                    :class="
                                        selectedVenue?.placeId === venue.placeId
                                            ? 'shadow-lg ring-2 shadow-emerald-500/15 ring-emerald-400'
                                            : 'ring-white/10 hover:-translate-y-0.5 hover:ring-white/25'
                                    "
                                >
                                    <div class="relative h-32 bg-neutral-800">
                                        <img
                                            v-if="venue.photoUrl"
                                            :src="venue.photoUrl"
                                            alt=""
                                            loading="lazy"
                                            class="h-full w-full object-cover"
                                        />
                                        <div
                                            v-else
                                            class="flex h-full items-center justify-center text-neutral-600"
                                            aria-hidden="true"
                                        >
                                            <i
                                                class="ti ti-building-store text-4xl"
                                            />
                                        </div>
                                        <div
                                            class="absolute inset-0 bg-gradient-to-t from-neutral-950/80 via-transparent"
                                            aria-hidden="true"
                                        />
                                        <span
                                            v-if="venue.category"
                                            class="absolute top-2 left-2 rounded-full bg-neutral-950/75 px-2 py-0.5 text-[11px] font-medium text-neutral-200 backdrop-blur"
                                        >
                                            {{ venue.category }}
                                        </span>
                                        <span
                                            v-if="
                                                selectedVenue?.placeId ===
                                                venue.placeId
                                            "
                                            class="absolute top-2 right-2 flex size-7 items-center justify-center rounded-full bg-emerald-400 text-neutral-950 shadow"
                                            aria-hidden="true"
                                        >
                                            <i class="ti ti-check text-base" />
                                        </span>
                                        <p
                                            v-if="
                                                venue.photoAttributions.length
                                            "
                                            class="absolute right-2 bottom-1 left-2 truncate text-right text-[10px] text-white/70"
                                        >
                                            Photo:
                                            <template
                                                v-for="(
                                                    author, index
                                                ) in venue.photoAttributions"
                                                :key="author.name"
                                            >
                                                <a
                                                    v-if="author.uri"
                                                    :href="author.uri"
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    class="hover:text-white hover:underline"
                                                    >{{ author.name }}</a
                                                ><span v-else>{{
                                                    author.name
                                                }}</span
                                                ><span
                                                    v-if="
                                                        index <
                                                        venue.photoAttributions
                                                            .length -
                                                            1
                                                    "
                                                    >,
                                                </span>
                                            </template>
                                        </p>
                                    </div>

                                    <div class="flex flex-1 flex-col p-3">
                                        <h3
                                            class="leading-snug font-semibold text-white"
                                        >
                                            {{ venue.name }}
                                        </h3>
                                        <p
                                            v-if="ratingLabel(venue)"
                                            class="mt-0.5 flex items-center gap-1 text-xs text-neutral-300"
                                        >
                                            <i
                                                class="ti ti-star-filled text-amber-300"
                                                aria-hidden="true"
                                            />
                                            {{ ratingLabel(venue) }}
                                        </p>
                                        <p
                                            v-if="venue.address"
                                            class="mt-1 line-clamp-2 text-xs text-neutral-400"
                                        >
                                            {{ venue.address }}
                                        </p>
                                        <div
                                            class="mt-auto flex items-center justify-between gap-2 pt-3"
                                        >
                                            <a
                                                v-if="venue.mapsUrl"
                                                :href="venue.mapsUrl"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                class="inline-flex items-center gap-1 text-xs font-medium text-neutral-400 transition-colors hover:text-white"
                                            >
                                                <i
                                                    class="ti ti-external-link"
                                                    aria-hidden="true"
                                                />
                                                Google Maps
                                            </a>
                                            <button
                                                type="button"
                                                class="ml-auto rounded-full px-3.5 py-1.5 text-xs font-semibold transition-colors"
                                                :class="
                                                    selectedVenue?.placeId ===
                                                    venue.placeId
                                                        ? 'bg-emerald-400 text-neutral-950 hover:bg-emerald-300'
                                                        : 'bg-white/10 text-white hover:bg-white/20'
                                                "
                                                :aria-pressed="
                                                    selectedVenue?.placeId ===
                                                    venue.placeId
                                                "
                                                @click="toggleVenue(venue)"
                                            >
                                                {{
                                                    selectedVenue?.placeId ===
                                                    venue.placeId
                                                        ? 'Selected'
                                                        : 'Select'
                                                }}
                                            </button>
                                        </div>
                                    </div>
                                </article>
                            </div>
                            <p
                                class="mt-2 text-right text-[11px] text-neutral-500"
                            >
                                Venue results from
                                <span class="font-medium text-neutral-400"
                                    >Google Maps</span
                                >
                            </p>
                        </div>
                    </div>
                </div>
            </TransitionGroup>

            <div
                v-if="
                    turns.length &&
                    !selectedTheme &&
                    noSuggestedThemes &&
                    !thinking
                "
                class="sm:pl-9"
            >
                <p
                    class="mb-2 text-xs font-semibold tracking-[0.15em] text-emerald-300/80 uppercase"
                >
                    Pick a theme
                </p>
                <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    <PlannerThemeCard
                        :image-url="themeImageUrls[theme.imageSubject]"
                        v-for="theme in starterThemes"
                        :key="theme.title"
                        :theme="theme"
                        @choose="chooseTheme"
                    />
                </div>
            </div>

            <div v-if="thinking" class="space-y-3">
                <div class="flex items-center gap-2.5">
                    <span
                        class="flex size-7 items-center justify-center rounded-full bg-gradient-to-br from-emerald-400 to-teal-600 text-neutral-950"
                        aria-hidden="true"
                    >
                        <i class="ti ti-sparkles text-sm" />
                    </span>
                    <span
                        class="flex items-center gap-1 rounded-2xl rounded-tl-md bg-white/[0.06] px-4 py-3 ring-1 ring-white/10"
                        role="status"
                        aria-label="The planner is thinking"
                    >
                        <span
                            v-for="dot in 3"
                            :key="dot"
                            class="size-1.5 animate-bounce rounded-full bg-emerald-300"
                            :style="{ animationDelay: `${dot * 120}ms` }"
                        />
                    </span>
                </div>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 sm:pl-9">
                    <div
                        v-for="placeholder in 4"
                        :key="placeholder"
                        class="animate-pulse overflow-hidden rounded-xl bg-neutral-950 ring-1 ring-white/5"
                    >
                        <div class="h-32 bg-white/5" />
                        <div class="space-y-2 p-3">
                            <div class="h-3.5 w-2/3 rounded bg-white/10" />
                            <div class="h-3 w-1/3 rounded bg-white/5" />
                            <div class="h-3 w-5/6 rounded bg-white/5" />
                        </div>
                    </div>
                </div>
            </div>

            <div
                v-if="error"
                class="flex items-start gap-2 rounded-xl bg-red-500/10 px-4 py-3 text-sm text-red-200 ring-1 ring-red-400/20"
                role="alert"
            >
                <i class="ti ti-alert-circle mt-0.5" aria-hidden="true" />
                <div class="flex-1">
                    <p>{{ error }}</p>
                    <div class="mt-2 flex gap-3 text-xs font-medium">
                        <button
                            type="button"
                            class="underline underline-offset-2 hover:text-white"
                            @click="retry"
                        >
                            Try again
                        </button>
                        <button
                            type="button"
                            class="underline underline-offset-2 hover:text-white"
                            @click="emit('manual')"
                        >
                            Enter a location manually
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <footer
            class="shrink-0 space-y-3 border-t border-white/10 bg-neutral-900/95 px-4 py-3 backdrop-blur sm:px-6"
        >
            <Transition name="selection">
                <div
                    v-if="selectedVenue"
                    class="flex items-center gap-3 rounded-xl bg-emerald-400/10 p-2 pr-2.5 ring-1 ring-emerald-300/25"
                >
                    <img
                        v-if="selectedVenue.photoUrl"
                        :src="selectedVenue.photoUrl"
                        alt=""
                        class="size-11 shrink-0 rounded-lg object-cover"
                    />
                    <span
                        v-else
                        class="flex size-11 shrink-0 items-center justify-center rounded-lg bg-white/5 text-emerald-300"
                        aria-hidden="true"
                    >
                        <i class="ti ti-map-pin text-xl" />
                    </span>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-semibold text-white">
                            {{ selectedVenue.name }}
                        </p>
                        <p class="truncate text-xs text-emerald-200/70">
                            <template v-if="selectedTheme"
                                >{{ selectedTheme.title }} ·
                            </template>
                            {{ selectedVenue.address }}
                        </p>
                    </div>
                    <button
                        type="button"
                        :disabled="detailsRequest.processing"
                        class="inline-flex shrink-0 items-center gap-1.5 rounded-full bg-emerald-400 px-4 py-2 text-sm font-semibold text-neutral-950 transition-colors hover:bg-emerald-300 disabled:opacity-70"
                        @click="continueWithVenue"
                    >
                        <i
                            :class="[
                                'ti',
                                detailsRequest.processing
                                    ? 'ti-loader-2 animate-spin'
                                    : 'ti-arrow-right',
                            ]"
                            aria-hidden="true"
                        />
                        {{
                            detailsRequest.processing
                                ? 'Writing details…'
                                : 'Continue'
                        }}
                    </button>
                </div>
            </Transition>

            <form
                class="flex items-end gap-2 rounded-2xl bg-neutral-950 p-1.5 ring-1 ring-white/10 transition focus-within:ring-emerald-400/60"
                @submit.prevent="send()"
            >
                <label for="planner-input" class="sr-only"
                    >Describe what you're looking for</label
                >
                <textarea
                    id="planner-input"
                    ref="input"
                    v-model="draft"
                    rows="1"
                    maxlength="1000"
                    :placeholder="
                        turns.length
                            ? 'Refine it: “somewhere outdoors”, “cheaper”, “closer to Flint”…'
                            : `e.g. ${examplePrompt[0].toUpperCase()}${examplePrompt.slice(1)}`
                    "
                    class="max-h-32 min-h-10 flex-1 resize-none border-0 bg-transparent px-3 py-2 text-sm text-white placeholder-neutral-500 focus:ring-0 focus:outline-none"
                    @keydown="onKeydown"
                />
                <button
                    type="submit"
                    :disabled="thinking || draft.trim() === ''"
                    class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-brand text-white transition-colors hover:bg-brand-hover disabled:opacity-40"
                    aria-label="Send"
                >
                    <i class="ti ti-send-2 text-lg" aria-hidden="true" />
                </button>
            </form>
        </footer>
    </div>
</template>

<style scoped>
.turn-enter-active,
.chip-enter-active,
.selection-enter-active,
.selection-leave-active {
    transition:
        opacity 220ms ease,
        transform 220ms ease;
}

.turn-enter-from,
.selection-enter-from,
.selection-leave-to {
    opacity: 0;
    transform: translateY(6px);
}

.chip-enter-from {
    opacity: 0;
    transform: scale(0.9);
}

@media (prefers-reduced-motion: reduce) {
    .turn-enter-active,
    .chip-enter-active,
    .selection-enter-active,
    .selection-leave-active {
        transition: none;
    }
}
</style>
