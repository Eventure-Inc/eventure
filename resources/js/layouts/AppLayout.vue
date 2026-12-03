<script setup lang="ts">
import { getPageAds } from '@/adConfig';
import AdBanner from '@/components/AdBanner.vue';
import BrandMark from '@/components/BrandMark.vue';
import CreateEventButton from '@/components/CreateEventButton.vue';
import LiquidAtmosphere from '@/components/LiquidAtmosphere.vue';
import UserAvatar from '@/components/UserAvatar.vue';
import { help, home, logout } from '@/routes';
import { index as adminUsersIndex } from '@/routes/admin/users';
import { index as calendarIndex } from '@/routes/calendar';
import connectionRoutes from '@/routes/connections';
import { show as showEvent } from '@/routes/events';
import chatRoutes from '@/routes/events/chat';
import invitationRoutes from '@/routes/events/invitation';
import { stop as stopImpersonating } from '@/routes/impersonation';
import notificationsRoutes from '@/routes/notifications';
import { index as peopleIndex } from '@/routes/people';
import { edit } from '@/routes/profile';
import type { RouteDefinition } from '@/wayfinder';
import { Form, Link, router, usePage, usePoll } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { useEcho } from '@laravel/echo-vue';

const props = withDefaults(
    defineProps<{
        /**
         * Opens the create-event modal on the current page. Pages without
         * one leave this out, and the button takes the user to Home, which
         * opens the modal on arrival.
         */
        createEvent?: () => void;
        /** How strong the background artwork is; dense screens use subtle. */
        atmosphere?: 'full' | 'subtle';
    }>(),
    { createEvent: undefined, atmosphere: 'full' },
);

const page = usePage();
const ads = computed(() => getPageAds(page.component));
const user = computed(() => page.props.auth.user);
const impersonator = computed(() => page.props.auth.impersonator);
const fullName = computed(
    () => `${user.value.first_name} ${user.value.last_name}`,
);

const createEventHref = computed(() =>
    props.createEvent ? undefined : home.url({ query: { create: 1 } }),
);

function startCreatingEvent() {
    props.createEvent?.();
}

type NavItem = {
    label: string;
    icon: string;
    href: RouteDefinition<'get'>;
    active: boolean;
};

const navItems = computed<NavItem[]>(() => {
    const items: NavItem[] = [
        {
            label: 'Home',
            icon: 'home',
            href: home(),
            active: page.component === 'Home',
        },
        {
            label: 'People',
            icon: 'users',
            href: peopleIndex(),
            active: page.component.startsWith('People'),
        },
        {
            label: 'Calendar',
            icon: 'calendar-month',
            href: calendarIndex(),
            active: page.component === 'Calendar',
        },
    ];

    if (user.value.is_admin) {
        items.push({
            label: 'Admin',
            icon: 'shield-lock',
            href: adminUsersIndex(),
            active: page.component.startsWith('admin/'),
        });
    }

    return items;
});

/** The mobile tab bar has room for two tabs either side of the create button. */
const mobileTabs = computed(() => {
    const [homeTab, peopleTab, calendarTab, adminTab] = navItems.value;

    return {
        left: [homeTab, peopleTab],
        right: [
            calendarTab,
            adminTab ?? {
                label: 'Profile',
                icon: 'user-circle',
                href: edit(),
                active: page.component === 'Profile',
            },
        ],
    };
});

const menuOpen = ref(false);
const menuRef = ref<HTMLElement | null>(null);

const notificationsOpen = ref(false);
const notificationsRef = ref<HTMLElement | null>(null);
const loadingNotifications = ref(false);
const notificationsDropdown = computed(() => page.props.notifications.dropdown);

function handleOutsideClick(event: MouseEvent) {
    if (menuRef.value && !menuRef.value.contains(event.target as Node)) {
        menuOpen.value = false;
    }
    if (
        notificationsRef.value &&
        !notificationsRef.value.contains(event.target as Node)
    ) {
        notificationsOpen.value = false;
    }
}

function handleEscape(event: KeyboardEvent) {
    if (event.key === 'Escape') {
        menuOpen.value = false;
        notificationsOpen.value = false;
    }
}

onMounted(() => {
    document.addEventListener('click', handleOutsideClick);
    document.addEventListener('keydown', handleEscape);
});
onUnmounted(() => {
    document.removeEventListener('click', handleOutsideClick);
    document.removeEventListener('keydown', handleEscape);
});

function toggleNotifications() {
    notificationsOpen.value = !notificationsOpen.value;
    menuOpen.value = false;

    if (notificationsOpen.value && notificationsDropdown.value === undefined) {
        refreshNotifications();
    }
}

function toggleMenu() {
    menuOpen.value = !menuOpen.value;
    notificationsOpen.value = false;
}

function closeNotifications() {
    notificationsOpen.value = false;
}

/**
 * Fetch the dropdown's items. It's an optional prop, so it's dropped by
 * the redirect after each dismiss and has to be asked for again.
 */
function refreshNotifications() {
    loadingNotifications.value = true;
    router.reload({
        only: ['notifications.dropdown'],
        onFinish: () => (loadingNotifications.value = false),
    });
}

type NotificationRow = {
    key: string;
    text: string;
    href: string | null;
    dismiss: ReturnType<typeof notificationsRoutes.read.form>;
};

type NotificationSection = {
    label: string;
    icon: string;
    rows: NotificationRow[];
};

/** The dropdown's four groups, each row with its link and dismiss form. */
const notificationSections = computed<NotificationSection[]>(() => {
    const dropdown = notificationsDropdown.value;

    if (!dropdown) {
        return [];
    }

    return [
        {
            label: 'Connection requests',
            icon: 'user-plus',
            rows: dropdown.connectionRequests.map((item) => ({
                key: `connection-${item.id}`,
                text: item.name,
                href: peopleIndex.url(),
                dismiss: connectionRoutes.dismiss.form(item.id),
            })),
        },
        {
            label: 'Pending event invitations',
            icon: 'mail',
            rows: dropdown.awaitingReply.map((item) => ({
                key: `invitation-${item.id}`,
                text: item.name,
                href: showEvent.url(item.id),
                dismiss: invitationRoutes.dismiss.form(item.id),
            })),
        },
        {
            label: 'Unread event chats',
            icon: 'message-circle',
            rows: dropdown.unreadChats.map((item) => ({
                key: `chat-${item.id}`,
                text: item.name,
                href: showEvent.url(item.id),
                dismiss: chatRoutes.read.form(item.id),
            })),
        },
        {
            label: 'Activity',
            icon: 'activity',
            rows: dropdown.activity.map((item) => ({
                key: `activity-${item.id}`,
                text: item.message,
                href: item.url,
                dismiss: notificationsRoutes.read.form(item.id),
            })),
        },
    ].filter((section) => section.rows.length > 0);
});

/**
 * What to reload when the bell may have changed: the count, plus the
 * dropdown's items while it's open.
 */
function bellReloadOptions() {
    return {
        only: notificationsOpen.value
            ? ['notifications.count', 'notifications.dropdown']
            : ['notifications.count'],
    };
}

/**
 * The server pings this user's private channel whenever something in
 * their bell changes, so the count updates straight away.
 *
 * Skipped during SSR: useEcho() connects a real WebSocket as soon as
 * it's called (not lazily on mount), which both fails there (no
 * VITE_REVERB_APP_KEY in the SSR env) and makes no sense for a one-shot
 * server render anyway. The client re-runs this on hydration.
 */
if (!import.meta.env.SSR) {
    useEcho(`App.Models.User.${user.value.id}`, '.bell.changed', () =>
        router.reload(bellReloadOptions()),
    );
}

/**
 * Fallback for when the WebSocket isn't connected (Reverb down, or not
 * yet running in production): check every 60 seconds anyway.
 */
usePoll(60_000, bellReloadOptions);

const dropdownTransition = {
    enterActiveClass: 'transition duration-150 ease-out',
    enterFromClass: 'opacity-0 -translate-y-1 scale-[0.98]',
    leaveActiveClass: 'transition duration-100 ease-in',
    leaveToClass: 'opacity-0 -translate-y-1 scale-[0.98]',
};
</script>

<template>
    <div class="relative isolate min-h-screen text-neutral-200">
        <LiquidAtmosphere :intensity="atmosphere" />

        <div
            v-if="impersonator"
            class="relative flex justify-center px-4 py-[3px]"
            style="
                background-image: repeating-linear-gradient(
                    135deg,
                    #facc15 0 20px,
                    #000 20px 40px
                );
            "
        >
            <div
                class="flex items-center gap-3 rounded-md bg-neutral-950/90 px-4 py-1.5 text-sm font-medium text-white"
            >
                <span
                    >Impersonating <strong>{{ fullName }}</strong></span
                >
                <Link
                    :href="stopImpersonating()"
                    method="delete"
                    as="button"
                    class="rounded bg-yellow-400 px-2.5 py-1 text-xs font-semibold text-black hover:bg-yellow-300"
                >
                    Stop impersonating
                </Link>
            </div>
        </div>

        <div
            v-if="ads"
            class="relative shell flex justify-center pt-3 min-[1100px]:hidden"
        >
            <AdBanner
                v-bind="ads.top"
                class="mx-auto w-full max-w-[728px]"
                wide
            />
        </div>

        <header
            class="sticky top-0 z-[15] mt-3 border-b border-white/[0.06] bg-graphite-950/60 backdrop-blur-md backdrop-saturate-150 min-[1100px]:mt-0"
        >
            <nav class="shell flex h-16 items-center gap-3" aria-label="Main">
                <Link
                    :href="home()"
                    class="group/logo flex items-center rounded-xl focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-emerald-300"
                >
                    <BrandMark />
                </Link>

                <div class="ml-4 hidden items-center gap-1 md:flex">
                    <Link
                        v-for="item in navItems"
                        :key="item.label"
                        :href="item.href"
                        :aria-current="item.active ? 'page' : undefined"
                        class="relative rounded-full px-3.5 py-2 text-sm font-medium transition-colors focus-visible:outline-2 focus-visible:outline-emerald-300"
                        :class="
                            item.active
                                ? 'bg-white/[0.08] text-white ring-1 ring-white/10'
                                : 'text-neutral-400 hover:bg-white/[0.04] hover:text-white'
                        "
                    >
                        {{ item.label }}
                        <span
                            v-if="item.active"
                            class="absolute inset-x-4 -bottom-[13px] h-0.5 rounded-full bg-emerald-400"
                            aria-hidden="true"
                        />
                    </Link>
                </div>

                <div class="ml-auto flex items-center gap-2 sm:gap-3">
                    <CreateEventButton
                        variant="nav"
                        :href="createEventHref"
                        class="hidden md:inline-flex"
                        @click="startCreatingEvent"
                    />

                    <div ref="notificationsRef" class="relative">
                        <button
                            type="button"
                            class="relative flex size-10 items-center justify-center rounded-full text-neutral-400 transition-colors hover:bg-white/[0.06] hover:text-white focus-visible:outline-2 focus-visible:outline-emerald-300"
                            :class="{
                                'bg-white/[0.06] text-white': notificationsOpen,
                            }"
                            :aria-label="`Notifications (${page.props.notifications.count} new)`"
                            :aria-expanded="notificationsOpen"
                            @click="toggleNotifications"
                        >
                            <i class="ti ti-bell text-xl" aria-hidden="true" />
                            <span
                                v-if="page.props.notifications.count > 0"
                                class="absolute top-1 right-1 flex h-4 min-w-4 items-center justify-center rounded-full bg-rose-500 px-1 text-[10px] font-bold text-white ring-2 ring-neutral-950"
                            >
                                {{ page.props.notifications.count }}
                            </span>
                        </button>

                        <Transition v-bind="dropdownTransition">
                            <div
                                v-if="notificationsOpen"
                                class="absolute top-full -right-12 z-30 mt-2 w-[min(23rem,calc(100vw-1.5rem))] origin-top-right overflow-hidden rounded-2xl bg-graphite-900/95 shadow-2xl ring-1 shadow-black/60 ring-white/10 backdrop-blur-xl sm:right-0"
                            >
                                <div
                                    class="flex items-center justify-between border-b border-white/[0.06] px-4 py-3"
                                >
                                    <p class="text-sm font-semibold text-white">
                                        Notifications
                                    </p>
                                    <Link
                                        :href="notificationsRoutes.index()"
                                        class="text-xs font-medium text-emerald-300 hover:text-emerald-200"
                                        @click="closeNotifications"
                                    >
                                        View log
                                    </Link>
                                </div>

                                <div class="max-h-[60vh] overflow-y-auto">
                                    <div
                                        v-if="loadingNotifications"
                                        class="flex items-center justify-center gap-2 px-4 py-8 text-sm text-neutral-500"
                                    >
                                        <i
                                            class="ti ti-loader-2 animate-spin"
                                            aria-hidden="true"
                                        />
                                        Loading…
                                    </div>
                                    <div
                                        v-else-if="
                                            notificationsDropdown &&
                                            notificationSections.length === 0
                                        "
                                        class="flex flex-col items-center px-4 py-8 text-center"
                                    >
                                        <i
                                            class="ti ti-bell-check text-3xl text-emerald-300/70"
                                            aria-hidden="true"
                                        />
                                        <p
                                            class="mt-2 text-sm text-neutral-400"
                                        >
                                            You're all caught up.
                                        </p>
                                    </div>
                                    <section
                                        v-for="section in notificationSections"
                                        :key="section.label"
                                        class="border-b border-white/[0.06] py-1.5 last:border-b-0"
                                    >
                                        <p
                                            class="flex items-center gap-1.5 px-4 pt-1.5 pb-1 text-[11px] font-semibold tracking-wider text-neutral-500 uppercase"
                                        >
                                            <i
                                                :class="[
                                                    'ti text-sm',
                                                    `ti-${section.icon}`,
                                                ]"
                                                aria-hidden="true"
                                            />
                                            {{ section.label }}
                                        </p>
                                        <div
                                            v-for="row in section.rows"
                                            :key="row.key"
                                            class="group/row mx-1.5 flex items-center gap-2 rounded-xl px-2.5 py-2 transition-colors hover:bg-white/[0.05]"
                                        >
                                            <Link
                                                v-if="row.href !== null"
                                                :href="row.href"
                                                class="min-w-0 flex-1 truncate text-sm text-neutral-100"
                                                @click="closeNotifications"
                                                >{{ row.text }}</Link
                                            >
                                            <span
                                                v-else
                                                class="min-w-0 flex-1 truncate text-sm text-neutral-300"
                                                >{{ row.text }}</span
                                            >
                                            <Form
                                                v-bind="row.dismiss"
                                                #default="{ processing }"
                                                @success="refreshNotifications"
                                            >
                                                <button
                                                    type="submit"
                                                    :disabled="processing"
                                                    class="flex size-7 items-center justify-center rounded-full text-neutral-500 opacity-60 transition group-hover/row:opacity-100 hover:bg-white/10 hover:text-white focus-visible:opacity-100 disabled:opacity-40"
                                                    aria-label="Dismiss"
                                                >
                                                    <i
                                                        class="ti ti-x text-sm"
                                                        aria-hidden="true"
                                                    />
                                                </button>
                                            </Form>
                                        </div>
                                    </section>
                                </div>

                                <Form
                                    v-bind="
                                        notificationsRoutes.dismissAll.form()
                                    "
                                    #default="{ processing }"
                                    class="border-t border-white/[0.06]"
                                    @success="closeNotifications"
                                >
                                    <button
                                        type="submit"
                                        :disabled="
                                            processing ||
                                            page.props.notifications.count === 0
                                        "
                                        class="flex w-full items-center justify-center gap-1.5 px-4 py-2.5 text-sm text-neutral-400 transition-colors hover:bg-white/[0.04] hover:text-white disabled:cursor-not-allowed disabled:opacity-40"
                                    >
                                        <i
                                            class="ti ti-checks"
                                            aria-hidden="true"
                                        />
                                        Dismiss all
                                    </button>
                                </Form>
                            </div>
                        </Transition>
                    </div>

                    <div ref="menuRef" class="relative">
                        <button
                            type="button"
                            class="flex rounded-full transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-300"
                            :class="
                                menuOpen
                                    ? 'ring-2 ring-emerald-300/60'
                                    : 'hover:ring-2 hover:ring-white/20'
                            "
                            aria-label="Account menu"
                            :aria-expanded="menuOpen"
                            @click="toggleMenu"
                        >
                            <UserAvatar
                                :first-name="user.first_name"
                                :last-name="user.last_name"
                                :seed="user.id"
                            />
                        </button>

                        <Transition v-bind="dropdownTransition">
                            <div
                                v-if="menuOpen"
                                class="absolute top-full right-0 z-30 mt-2 w-60 origin-top-right overflow-hidden rounded-2xl bg-graphite-900/95 p-1.5 shadow-2xl ring-1 shadow-black/60 ring-white/10 backdrop-blur-xl"
                            >
                                <div
                                    class="mb-1 flex items-center gap-3 border-b border-white/[0.06] px-2.5 pt-1.5 pb-3"
                                >
                                    <UserAvatar
                                        :first-name="user.first_name"
                                        :last-name="user.last_name"
                                        :seed="user.id"
                                        size="sm"
                                    />
                                    <div class="min-w-0">
                                        <p
                                            class="truncate text-sm font-semibold text-white"
                                        >
                                            {{ fullName }}
                                        </p>
                                        <p
                                            class="truncate text-xs text-neutral-500"
                                        >
                                            {{ user.email }}
                                        </p>
                                    </div>
                                </div>
                                <Link
                                    :href="edit()"
                                    class="flex items-center gap-2.5 rounded-xl px-2.5 py-2 text-sm text-neutral-300 transition-colors hover:bg-white/[0.06] hover:text-white"
                                >
                                    <i
                                        class="ti ti-user-circle text-base text-neutral-500"
                                        aria-hidden="true"
                                    />
                                    Edit profile
                                </Link>
                                <Link
                                    :href="notificationsRoutes.index()"
                                    class="flex items-center gap-2.5 rounded-xl px-2.5 py-2 text-sm text-neutral-300 transition-colors hover:bg-white/[0.06] hover:text-white"
                                >
                                    <i
                                        class="ti ti-bell text-base text-neutral-500"
                                        aria-hidden="true"
                                    />
                                    Notification log
                                </Link>
                                <Link
                                    :href="help()"
                                    class="flex items-center gap-2.5 rounded-xl px-2.5 py-2 text-sm text-neutral-300 transition-colors hover:bg-white/[0.06] hover:text-white"
                                >
                                    <i
                                        class="ti ti-help-circle text-base text-neutral-500"
                                        aria-hidden="true"
                                    />
                                    Help
                                </Link>
                                <Link
                                    :href="logout()"
                                    method="post"
                                    as="button"
                                    class="flex w-full items-center gap-2.5 rounded-xl px-2.5 py-2 text-left text-sm text-neutral-300 transition-colors hover:bg-red-500/10 hover:text-red-300"
                                >
                                    <i
                                        class="ti ti-logout text-base text-neutral-500"
                                        aria-hidden="true"
                                    />
                                    Sign out
                                </Link>
                            </div>
                        </Transition>
                    </div>
                </div>
            </nav>
        </header>

        <main class="relative animate-rise pb-28 md:pb-12">
            <div
                v-if="ads"
                class="mx-auto grid max-w-[1800px] grid-cols-1 items-start gap-4 px-3 min-[1100px]:grid-cols-[120px_minmax(0,1fr)_120px] 2xl:grid-cols-[160px_minmax(0,1fr)_160px]"
            >
                <aside class="hidden pt-12 min-[1100px]:block">
                    <AdBanner v-bind="ads.left" />
                </aside>

                <div class="min-w-0">
                    <slot />
                </div>

                <aside class="hidden pt-12 min-[1100px]:block">
                    <AdBanner v-bind="ads.right" />
                </aside>
            </div>

            <slot v-else />
        </main>

        <!-- Mobile tab bar, with the create button front and center. -->
        <nav
            class="fixed inset-x-0 bottom-0 z-[15] border-t border-white/[0.06] bg-graphite-950/85 pb-[env(safe-area-inset-bottom)] backdrop-blur-md md:hidden"
            aria-label="Main"
        >
            <div class="mx-auto grid h-16 max-w-md grid-cols-5 items-center">
                <Link
                    v-for="item in mobileTabs.left"
                    :key="item.label"
                    :href="item.href"
                    :aria-current="item.active ? 'page' : undefined"
                    class="flex flex-col items-center gap-0.5 text-[11px] font-medium transition-colors"
                    :class="
                        item.active
                            ? 'text-emerald-300'
                            : 'text-neutral-500 hover:text-neutral-200'
                    "
                >
                    <i :class="['ti text-2xl', `ti-${item.icon}`]" />
                    {{ item.label }}
                </Link>
                <div class="flex justify-center">
                    <CreateEventButton
                        variant="fab"
                        :href="createEventHref"
                        class="-mt-7"
                        @click="startCreatingEvent"
                    />
                </div>
                <Link
                    v-for="item in mobileTabs.right"
                    :key="item.label"
                    :href="item.href"
                    :aria-current="item.active ? 'page' : undefined"
                    class="flex flex-col items-center gap-0.5 text-[11px] font-medium transition-colors"
                    :class="
                        item.active
                            ? 'text-emerald-300'
                            : 'text-neutral-500 hover:text-neutral-200'
                    "
                >
                    <i :class="['ti text-2xl', `ti-${item.icon}`]" />
                    {{ item.label }}
                </Link>
            </div>
        </nav>
    </div>
</template>
