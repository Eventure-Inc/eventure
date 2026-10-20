<script setup lang="ts">
import { initials } from '@/lib/utils';
import { home, logout } from '@/routes';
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
import { Form, Link, router, usePage, usePoll } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { useEcho } from '@laravel/echo-vue';

const page = usePage();
const user = computed(() => page.props.auth.user);
const impersonator = computed(() => page.props.auth.impersonator);
const fullName = computed(
    () => `${user.value.first_name} ${user.value.last_name}`,
);
const userInitials = computed(() =>
    initials(user.value.first_name, user.value.last_name),
);

const activeTabClasses =
    'border-b-2 border-brand pb-0.5 font-medium text-white';
const inactiveTabClasses = 'text-neutral-500 hover:text-neutral-300';

const isHomeActive = computed(() => page.component === 'Home');
const isPeopleActive = computed(() => page.component === 'People');
const isCalendarActive = computed(() => page.component === 'Calendar');
const isAdminActive = computed(() => page.component.startsWith('admin/'));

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

onMounted(() => document.addEventListener('click', handleOutsideClick));
onUnmounted(() => document.removeEventListener('click', handleOutsideClick));

function toggleNotifications() {
    notificationsOpen.value = !notificationsOpen.value;

    if (notificationsOpen.value && notificationsDropdown.value === undefined) {
        refreshNotifications();
    }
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
</script>

<template>
    <div class="min-h-screen bg-neutral-950">
        <div
            v-if="impersonator"
            class="flex justify-center px-4 py-[3px]"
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
            class="flex justify-center border-b border-neutral-800 bg-neutral-900 px-4 py-3.5"
        >
            <div
                class="flex h-16 w-full max-w-[520px] items-center justify-center gap-2 rounded-md border border-dashed border-neutral-600"
            >
                <span class="text-[11px] tracking-wide text-neutral-500"
                    >advertisement</span
                >
                <span class="text-[11px] text-neutral-500">728 × 90</span>
            </div>
        </div>

        <nav
            class="flex items-center gap-3.5 border-b border-neutral-800 bg-neutral-900/60 px-4 py-2.5"
        >
            <Link :href="home()" class="flex items-center gap-2">
                <span
                    class="flex h-6.5 w-6.5 items-center justify-center rounded-md bg-brand text-sm font-medium text-white"
                    >E</span
                >
                <span class="text-[15px] font-medium text-white">Eventure</span>
            </Link>

            <div class="ml-1.5 flex items-center gap-4 text-sm">
                <Link
                    :href="home()"
                    :class="
                        isHomeActive ? activeTabClasses : inactiveTabClasses
                    "
                    >Home</Link
                >
                <Link
                    :href="peopleIndex()"
                    :class="
                        isPeopleActive ? activeTabClasses : inactiveTabClasses
                    "
                    >People</Link
                >
                <Link
                    :href="calendarIndex()"
                    :class="
                        isCalendarActive ? activeTabClasses : inactiveTabClasses
                    "
                    >Calendar</Link
                >
                <Link
                    v-if="user.is_admin"
                    :href="adminUsersIndex()"
                    :class="
                        isAdminActive ? activeTabClasses : inactiveTabClasses
                    "
                    >Admin</Link
                >
            </div>

            <div class="ml-auto flex items-center gap-3">
                <div ref="notificationsRef" class="relative">
                    <button
                        type="button"
                        class="relative text-neutral-400 hover:text-neutral-300"
                        aria-label="Notifications"
                        @click="toggleNotifications"
                    >
                        <svg
                            class="h-4.5 w-4.5"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="2"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                        >
                            <path
                                d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"
                            />
                            <path d="M10.3 21a1.94 1.94 0 0 0 3.4 0" />
                        </svg>
                        <span
                            v-if="page.props.notifications.count > 0"
                            class="absolute -top-1.5 -right-1.5 flex h-3.5 min-w-3.5 items-center justify-center rounded-full bg-red-600 px-1 text-[10px] font-medium text-white"
                        >
                            {{ page.props.notifications.count }}
                        </span>
                    </button>

                    <div
                        v-if="notificationsOpen"
                        class="absolute top-full right-0 z-10 mt-2 w-80 rounded-md border border-neutral-800 bg-neutral-900 py-1 shadow-lg"
                    >
                        <div
                            v-if="loadingNotifications"
                            class="px-3 py-4 text-center text-sm text-neutral-500"
                        >
                            Loading…
                        </div>
                        <template v-else-if="notificationsDropdown">
                            <div
                                v-if="
                                    notificationsDropdown.connectionRequests
                                        .length === 0 &&
                                    notificationsDropdown.awaitingReply
                                        .length === 0 &&
                                    notificationsDropdown.unreadChats.length ===
                                        0 &&
                                    notificationsDropdown.activity.length === 0
                                "
                                class="px-3 py-4 text-center text-sm text-neutral-500"
                            >
                                Nothing new.
                            </div>

                            <template
                                v-if="
                                    notificationsDropdown.connectionRequests
                                        .length > 0
                                "
                            >
                                <p
                                    class="border-b border-neutral-800 px-3 py-1.5 text-xs font-medium text-neutral-500"
                                >
                                    Connection requests
                                </p>
                                <div
                                    v-for="item in notificationsDropdown.connectionRequests"
                                    :key="item.id"
                                    class="flex items-center gap-2 border-b border-neutral-800 px-3 py-2 last:border-b-0 hover:bg-neutral-800"
                                >
                                    <Link
                                        :href="peopleIndex()"
                                        class="flex-1 truncate text-sm text-white"
                                        @click="closeNotifications"
                                        >{{ item.name }}</Link
                                    >
                                    <Form
                                        v-bind="
                                            connectionRoutes.dismiss.form(
                                                item.id,
                                            )
                                        "
                                        #default="{ processing }"
                                        @success="refreshNotifications"
                                    >
                                        <button
                                            type="submit"
                                            :disabled="processing"
                                            class="text-neutral-500 hover:text-neutral-300 disabled:opacity-60"
                                            aria-label="Dismiss"
                                        >
                                            ✕
                                        </button>
                                    </Form>
                                </div>
                            </template>

                            <template
                                v-if="
                                    notificationsDropdown.awaitingReply.length >
                                    0
                                "
                            >
                                <p
                                    class="border-b border-neutral-800 px-3 py-1.5 text-xs font-medium text-neutral-500"
                                >
                                    Pending event invitations
                                </p>
                                <div
                                    v-for="item in notificationsDropdown.awaitingReply"
                                    :key="item.id"
                                    class="flex items-center gap-2 border-b border-neutral-800 px-3 py-2 last:border-b-0 hover:bg-neutral-800"
                                >
                                    <Link
                                        :href="showEvent(item.id)"
                                        class="flex-1 truncate text-sm text-white"
                                        @click="closeNotifications"
                                        >{{ item.name }}</Link
                                    >
                                    <Form
                                        v-bind="
                                            invitationRoutes.dismiss.form(
                                                item.id,
                                            )
                                        "
                                        #default="{ processing }"
                                        @success="refreshNotifications"
                                    >
                                        <button
                                            type="submit"
                                            :disabled="processing"
                                            class="text-neutral-500 hover:text-neutral-300 disabled:opacity-60"
                                            aria-label="Dismiss"
                                        >
                                            ✕
                                        </button>
                                    </Form>
                                </div>
                            </template>

                            <template
                                v-if="
                                    notificationsDropdown.unreadChats.length > 0
                                "
                            >
                                <p
                                    class="border-b border-neutral-800 px-3 py-1.5 text-xs font-medium text-neutral-500"
                                >
                                    Unread event chats
                                </p>
                                <div
                                    v-for="item in notificationsDropdown.unreadChats"
                                    :key="item.id"
                                    class="flex items-center gap-2 border-b border-neutral-800 px-3 py-2 last:border-b-0 hover:bg-neutral-800"
                                >
                                    <Link
                                        :href="showEvent(item.id)"
                                        class="flex-1 truncate text-sm text-white"
                                        @click="closeNotifications"
                                        >{{ item.name }}</Link
                                    >
                                    <Form
                                        v-bind="chatRoutes.read.form(item.id)"
                                        #default="{ processing }"
                                        @success="refreshNotifications"
                                    >
                                        <button
                                            type="submit"
                                            :disabled="processing"
                                            class="text-neutral-500 hover:text-neutral-300 disabled:opacity-60"
                                            aria-label="Dismiss"
                                        >
                                            ✕
                                        </button>
                                    </Form>
                                </div>
                            </template>

                            <template
                                v-if="notificationsDropdown.activity.length > 0"
                            >
                                <p
                                    class="border-b border-neutral-800 px-3 py-1.5 text-xs font-medium text-neutral-500"
                                >
                                    Activity
                                </p>
                                <div
                                    v-for="item in notificationsDropdown.activity"
                                    :key="item.id"
                                    class="flex items-center gap-2 border-b border-neutral-800 px-3 py-2 last:border-b-0 hover:bg-neutral-800"
                                >
                                    <Link
                                        v-if="item.url !== null"
                                        :href="item.url"
                                        class="flex-1 truncate text-sm text-white"
                                        @click="closeNotifications"
                                        >{{ item.message }}</Link
                                    >
                                    <span
                                        v-else
                                        class="flex-1 truncate text-sm text-neutral-300"
                                        >{{ item.message }}</span
                                    >
                                    <Form
                                        v-bind="
                                            notificationsRoutes.read.form(
                                                item.id,
                                            )
                                        "
                                        #default="{ processing }"
                                        @success="refreshNotifications"
                                    >
                                        <button
                                            type="submit"
                                            :disabled="processing"
                                            class="text-neutral-500 hover:text-neutral-300 disabled:opacity-60"
                                            aria-label="Dismiss"
                                        >
                                            ✕
                                        </button>
                                    </Form>
                                </div>
                            </template>
                        </template>

                        <div class="flex border-t-2 border-neutral-800">
                            <Form
                                v-bind="notificationsRoutes.dismissAll.form()"
                                #default="{ processing }"
                                class="flex-1"
                                @success="closeNotifications"
                            >
                                <button
                                    type="submit"
                                    :disabled="
                                        processing ||
                                        page.props.notifications.count === 0
                                    "
                                    class="block w-full px-3 py-2 text-center text-sm text-neutral-400 hover:bg-neutral-800 hover:text-neutral-200 disabled:cursor-not-allowed disabled:opacity-50"
                                >
                                    Dismiss all
                                </button>
                            </Form>
                            <Link
                                :href="notificationsRoutes.index()"
                                class="flex-1 border-l border-neutral-800 px-3 py-2 text-center text-sm text-neutral-400 hover:bg-neutral-800 hover:text-neutral-200"
                                @click="closeNotifications"
                            >
                                View log
                            </Link>
                        </div>
                    </div>
                </div>

                <div ref="menuRef" class="relative">
                    <button
                        type="button"
                        class="flex h-7 w-7 items-center justify-center rounded-full bg-neutral-800 text-xs font-medium text-white"
                        @click="menuOpen = !menuOpen"
                    >
                        {{ userInitials }}
                    </button>

                    <div
                        v-if="menuOpen"
                        class="absolute top-full right-0 z-10 mt-2 w-44 rounded-md border border-neutral-800 bg-neutral-900 py-1 shadow-lg"
                    >
                        <p
                            class="truncate border-b border-neutral-800 px-3 py-2 text-xs text-neutral-400"
                        >
                            {{ fullName }}
                        </p>
                        <Link
                            :href="edit()"
                            class="block px-3 py-2 text-sm text-neutral-300 hover:bg-neutral-800"
                        >
                            Edit profile
                        </Link>
                        <Link
                            :href="logout()"
                            method="post"
                            as="button"
                            class="block w-full px-3 py-2 text-left text-sm text-neutral-300 hover:bg-neutral-800"
                        >
                            Sign out
                        </Link>
                    </div>
                </div>
            </div>
        </nav>

        <main>
            <slot />
        </main>
    </div>
</template>
