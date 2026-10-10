<script setup lang="ts">
import { initials } from '@/lib/utils';
import { home, logout } from '@/routes';
import { index as adminUsersIndex } from '@/routes/admin/users';
import { index as calendarIndex } from '@/routes/calendar';
import { stop as stopImpersonating } from '@/routes/impersonation';
import { index as peopleIndex } from '@/routes/people';
import { edit } from '@/routes/profile';
import { Link, usePage } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref } from 'vue';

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

function handleOutsideClick(event: MouseEvent) {
    if (menuRef.value && !menuRef.value.contains(event.target as Node)) {
        menuOpen.value = false;
    }
}

onMounted(() => document.addEventListener('click', handleOutsideClick));
onUnmounted(() => document.removeEventListener('click', handleOutsideClick));

const comingSoonItems = ['Events'];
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
                <span
                    v-for="item in comingSoonItems"
                    :key="item"
                    class="cursor-default text-neutral-500"
                    title="Coming soon"
                >
                    {{ item }}
                </span>
            </div>

            <div class="ml-auto flex items-center gap-3">
                <button
                    type="button"
                    class="text-neutral-400 hover:text-neutral-300"
                    title="Coming soon"
                    aria-label="Notifications"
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
                        <path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9" />
                        <path d="M10.3 21a1.94 1.94 0 0 0 3.4 0" />
                    </svg>
                </button>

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
