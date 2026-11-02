<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import PasswordRequirements from '@/components/PasswordRequirements.vue';
import {
    destroy as adminUserDestroy,
    index as adminUsersIndex,
    lock as adminUserLock,
    store as adminUserStore,
    unlock as adminUserUnlock,
    update as adminUserUpdate,
} from '@/routes/admin/users';
import { start as impersonationStart } from '@/routes/impersonation';
import type { AdminUser, AdminUsersPageProps } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import {
    FlexRender,
    createColumnHelper,
    rowPaginationFeature,
    rowSortingFeature,
    tableFeatures,
    useTable,
} from '@tanstack/vue-table';
import type {
    PaginationState,
    SortingState,
    Updater,
} from '@tanstack/vue-table';
import { computed, h, ref } from 'vue';

const props = defineProps<AdminUsersPageProps>();

const page = usePage();
const currentUserId = computed(() => page.props.auth.user.id);

function isSelfOrAdmin(user: AdminUser): boolean {
    return user.isAdmin || user.id === currentUserId.value;
}

const confirmingImpersonate = ref<AdminUser | null>(null);

function impersonate() {
    if (!confirmingImpersonate.value) {
        return;
    }

    router.post(impersonationStart.url(confirmingImpersonate.value.id));
}

const confirmingDelete = ref<AdminUser | null>(null);
const deleteForm = useForm({});

function deleteUser() {
    if (!confirmingDelete.value) {
        return;
    }

    deleteForm.delete(adminUserDestroy.url(confirmingDelete.value.id), {
        preserveScroll: true,
        onSuccess: () => (confirmingDelete.value = null),
    });
}

const confirmingLock = ref<AdminUser | null>(null);
const lockForm = useForm({});

function lockUser() {
    if (!confirmingLock.value) {
        return;
    }

    lockForm.post(adminUserLock.url(confirmingLock.value.id), {
        preserveScroll: true,
        onSuccess: () => (confirmingLock.value = null),
    });
}

function unlockUser(user: AdminUser) {
    router.delete(adminUserUnlock.url(user.id), { preserveScroll: true });
}

const inputClasses =
    'w-full rounded-md border border-neutral-700 bg-neutral-950 px-3 py-2 text-sm text-white placeholder-neutral-500 focus:border-brand focus:ring-brand focus:outline-none focus:ring-1';

const search = ref(props.filters.search);
const sorting = ref<SortingState>([
    { id: props.filters.sort, desc: props.filters.direction === 'desc' },
]);
const pagination = ref<PaginationState>({
    pageIndex: props.users.current_page - 1,
    pageSize: props.users.per_page,
});

let searchDebounce: ReturnType<typeof setTimeout> | undefined;

function fetchPage(overrides: Record<string, unknown> = {}) {
    router.get(
        adminUsersIndex().url,
        {
            search: search.value,
            sort: sorting.value[0]?.id ?? 'first_name',
            direction: sorting.value[0]?.desc ? 'desc' : 'asc',
            page: pagination.value.pageIndex + 1,
            ...overrides,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

function onSearchInput() {
    clearTimeout(searchDebounce);
    searchDebounce = setTimeout(() => fetchPage({ page: 1 }), 300);
}

function supportedTimezones(): string[] {
    try {
        return Intl.supportedValuesOf('timeZone');
    } catch {
        return [];
    }
}

const timezones = supportedTimezones();

const userModalOpen = ref(false);
const editingUser = ref<AdminUser | null>(null);
const userForm = useForm({
    first_name: '',
    last_name: '',
    display_name: '',
    email: '',
    phone_number: '',
    timezone: '',
    password: '',
    password_confirmation: '',
    is_admin: false,
    email_verified: false,
});

function openCreate() {
    editingUser.value = null;
    userForm.reset();
    userForm.clearErrors();
    userForm.timezone = Intl.DateTimeFormat().resolvedOptions().timeZone;
    userForm.email_verified = true;
    userModalOpen.value = true;
}

function openEdit(user: AdminUser) {
    editingUser.value = user;
    userForm.clearErrors();
    userForm.first_name = user.firstName;
    userForm.last_name = user.lastName;
    userForm.display_name = user.displayName ?? '';
    userForm.email = user.email;
    userForm.phone_number = user.phoneNumber ?? '';
    userForm.timezone = user.timezone;
    userForm.password = '';
    userForm.password_confirmation = '';
    userForm.is_admin = user.isAdmin;
    userForm.email_verified = user.emailVerifiedAt !== null;
    userModalOpen.value = true;
}

function closeUserModal() {
    userModalOpen.value = false;
    editingUser.value = null;
    userForm.clearErrors();
}

function saveUser() {
    if (editingUser.value) {
        userForm.patch(adminUserUpdate.url(editingUser.value.id), {
            preserveScroll: true,
            onSuccess: () => closeUserModal(),
        });

        return;
    }

    userForm.post(adminUserStore.url(), {
        preserveScroll: true,
        onSuccess: () => closeUserModal(),
    });
}

const features = tableFeatures({ rowSortingFeature, rowPaginationFeature });
const helper = createColumnHelper<typeof features, AdminUser>();

function fullName(user: AdminUser): string {
    const name = `${user.firstName} ${user.lastName}`;

    return user.displayName ? `${name} (${user.displayName})` : name;
}

function shortDate(iso: string): string {
    return new Date(iso).toLocaleDateString(undefined, {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
    });
}

const columns = helper.columns([
    helper.accessor('firstName', {
        id: 'firstName',
        header: 'Name',
        cell: (ctx) => fullName(ctx.row.original),
    }),
    helper.accessor('email', {
        id: 'email',
        header: 'Email',
    }),
    helper.display({
        id: 'verified',
        header: 'Verified',
        cell: (ctx) =>
            ctx.row.original.emailVerifiedAt
                ? h('i', { class: 'ti ti-check', title: 'Verified' })
                : null,
    }),
    helper.accessor('isAdmin', {
        id: 'isAdmin',
        header: 'Admin',
        cell: (ctx) =>
            ctx.row.original.isAdmin
                ? h('i', { class: 'ti ti-user', title: 'Admin' })
                : null,
    }),

    helper.display({
        id: 'locked',
        header: 'Locked',
        cell: (ctx) =>
            ctx.row.original.isLocked
                ? h('i', {
                      class: 'ti ti-lock text-amber-400',
                      title: 'Locked',
                  })
                : null,
    }),

    helper.accessor('createdAt', {
        id: 'createdAt',
        header: 'Joined',
        cell: (ctx) => shortDate(ctx.row.original.createdAt),
    }),
]);

const table = useTable({
    features,
    columns,
    data: computed(() => props.users.data),
    state: computed(() => ({
        sorting: sorting.value,
        pagination: pagination.value,
    })),
    manualSorting: true,
    manualPagination: true,
    rowCount: props.users.total,
    getRowId: (row: AdminUser) => String(row.id),
    onSortingChange: (updater: Updater<SortingState>) => {
        sorting.value =
            typeof updater === 'function' ? updater(sorting.value) : updater;
        fetchPage({ page: 1 });
    },
    onPaginationChange: (updater: Updater<PaginationState>) => {
        pagination.value =
            typeof updater === 'function' ? updater(pagination.value) : updater;
        fetchPage();
    },
});
</script>

<template>
    <Head title="Admin" />

    <AppLayout>
        <div class="mx-auto max-w-5xl p-4">
            <div class="mb-4 flex items-center justify-between">
                <h1 class="text-xl font-semibold text-white">User accounts</h1>
                <button
                    type="button"
                    class="rounded-md border border-neutral-700 px-2.5 py-1.5 text-xs text-white hover:border-neutral-500"
                    @click="openCreate"
                >
                    + Create user
                </button>
            </div>

            <div class="mb-4">
                <input
                    v-model="search"
                    type="search"
                    placeholder="Search by name or email"
                    :class="inputClasses"
                    @input="onSearchInput"
                />
            </div>

            <div
                class="overflow-x-auto rounded-xl border border-neutral-800 bg-neutral-900"
            >
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr
                            v-for="group in table.getHeaderGroups()"
                            :key="group.id"
                            class="border-b border-neutral-800"
                        >
                            <th
                                v-for="header in group.headers"
                                :key="header.id"
                                class="px-4 py-2.5 font-medium text-neutral-400"
                                :class="{
                                    'cursor-pointer select-none hover:text-neutral-200':
                                        header.column.getCanSort(),
                                    'text-center':
                                        header.column.id === 'verified' ||
                                        header.column.id === 'isAdmin',
                                }"
                                @click="
                                    header.column.getToggleSortingHandler()?.(
                                        $event,
                                    )
                                "
                            >
                                <FlexRender
                                    v-if="!header.isPlaceholder"
                                    :header="header"
                                />
                                <span
                                    v-if="header.column.getIsSorted() === 'asc'"
                                    class="ml-1"
                                    >&uarr;</span
                                >
                                <span
                                    v-else-if="
                                        header.column.getIsSorted() === 'desc'
                                    "
                                    class="ml-1"
                                    >&darr;</span
                                >
                            </th>
                            <th class="px-4 py-2.5">
                                <span class="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-if="table.getRowModel().rows.length === 0"
                            class="border-b border-neutral-800 last:border-0"
                        >
                            <td
                                :colspan="columns.length + 1"
                                class="px-4 py-6 text-center text-neutral-500"
                            >
                                No users match your search.
                            </td>
                        </tr>
                        <tr
                            v-for="row in table.getRowModel().rows"
                            :key="row.id"
                            class="cursor-pointer border-b border-neutral-800 last:border-0 hover:bg-neutral-800/40"
                            @click="openEdit(row.original)"
                        >
                            <td
                                v-for="cell in row.getAllCells()"
                                :key="cell.id"
                                class="px-4 py-2.5 text-neutral-300"
                                :class="{
                                    'text-center':
                                        cell.column.id === 'verified' ||
                                        cell.column.id === 'isAdmin' ||
                                        cell.column.id === 'locked',
                                }"
                            >
                                <FlexRender :cell="cell" />
                            </td>
                            <td
                                class="px-4 py-2.5 text-right whitespace-nowrap"
                            >
                                <template v-if="!isSelfOrAdmin(row.original)">
                                    <button
                                        type="button"
                                        class="text-neutral-400 hover:text-neutral-200"
                                        title="Impersonate"
                                        :aria-label="`Impersonate ${row.original.firstName} ${row.original.lastName}`"
                                        @click.stop="
                                            confirmingImpersonate = row.original
                                        "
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
                                            <path d="M17 3l4 4-4 4" />
                                            <path d="M3 7h18" />
                                            <path d="M7 21l-4-4 4-4" />
                                            <path d="M21 17H3" />
                                        </svg>
                                    </button>

                                    <button
                                        v-if="row.original.isLocked"
                                        type="button"
                                        class="ml-3 text-amber-400 hover:text-amber-300"
                                        title="Unlock user"
                                        :aria-label="`Unlock ${row.original.firstName} ${row.original.lastName}`"
                                        @click.stop="unlockUser(row.original)"
                                    >
                                        <i class="ti ti-lock-open text-base" />
                                    </button>
                                    <button
                                        v-else
                                        type="button"
                                        class="ml-3 text-neutral-400 hover:text-amber-400"
                                        title="Lock user"
                                        :aria-label="`Lock ${row.original.firstName} ${row.original.lastName}`"
                                        @click.stop="
                                            confirmingLock = row.original
                                        "
                                    >
                                        <i class="ti ti-lock text-base" />
                                    </button>

                                    <button
                                        type="button"
                                        class="ml-3 text-neutral-400 hover:text-red-800"
                                        title="Delete user"
                                        :aria-label="`Delete ${row.original.firstName} ${row.original.lastName}`"
                                        @click.stop="
                                            confirmingDelete = row.original
                                        "
                                    >
                                        <i class="ti ti-trash text-base" />
                                    </button>
                                </template>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="mt-3 flex items-center justify-between text-sm">
                <p class="text-neutral-500">
                    {{ props.users.total }}
                    {{ props.users.total === 1 ? 'user' : 'users' }}
                </p>
                <div class="flex items-center gap-3">
                    <span class="text-neutral-400"
                        >Page {{ props.users.current_page }} of
                        {{ props.users.last_page }}</span
                    >
                    <button
                        type="button"
                        :disabled="!table.getCanPreviousPage()"
                        class="rounded-md border border-neutral-700 px-2.5 py-1.5 text-xs text-white hover:border-neutral-500 disabled:cursor-not-allowed disabled:opacity-40"
                        @click="table.previousPage()"
                    >
                        Previous
                    </button>
                    <button
                        type="button"
                        :disabled="!table.getCanNextPage()"
                        class="rounded-md border border-neutral-700 px-2.5 py-1.5 text-xs text-white hover:border-neutral-500 disabled:cursor-not-allowed disabled:opacity-40"
                        @click="table.nextPage()"
                    >
                        Next
                    </button>
                </div>
            </div>
        </div>

        <Teleport to="body">
            <div
                v-if="userModalOpen"
                class="fixed inset-0 z-20 flex items-center justify-center bg-black/60 p-4"
                @click.self="closeUserModal"
            >
                <div
                    class="w-full max-w-lg rounded-xl border border-neutral-800 bg-neutral-900 p-6"
                >
                    <h2 class="mb-4 text-base font-medium text-white">
                        {{ editingUser ? 'Edit user' : 'Create user' }}
                    </h2>

                    <form
                        class="flex flex-col gap-4"
                        @submit.prevent="saveUser"
                    >
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label
                                    for="user_first_name"
                                    class="mb-1.5 block text-xs text-neutral-400"
                                    >First name</label
                                >
                                <input
                                    id="user_first_name"
                                    v-model="userForm.first_name"
                                    type="text"
                                    required
                                    :class="inputClasses"
                                />
                                <p
                                    v-if="userForm.errors.first_name"
                                    class="mt-1 text-xs text-red-400"
                                >
                                    {{ userForm.errors.first_name }}
                                </p>
                            </div>

                            <div>
                                <label
                                    for="user_last_name"
                                    class="mb-1.5 block text-xs text-neutral-400"
                                    >Last name</label
                                >
                                <input
                                    id="user_last_name"
                                    v-model="userForm.last_name"
                                    type="text"
                                    required
                                    :class="inputClasses"
                                />
                                <p
                                    v-if="userForm.errors.last_name"
                                    class="mt-1 text-xs text-red-400"
                                >
                                    {{ userForm.errors.last_name }}
                                </p>
                            </div>
                        </div>

                        <div>
                            <label
                                for="user_display_name"
                                class="mb-1.5 block text-xs text-neutral-400"
                                >Display name</label
                            >
                            <input
                                id="user_display_name"
                                v-model="userForm.display_name"
                                type="text"
                                placeholder="Optional"
                                :class="inputClasses"
                            />
                            <p
                                v-if="userForm.errors.display_name"
                                class="mt-1 text-xs text-red-400"
                            >
                                {{ userForm.errors.display_name }}
                            </p>
                        </div>

                        <div>
                            <label
                                for="user_email"
                                class="mb-1.5 block text-xs text-neutral-400"
                                >Email</label
                            >
                            <input
                                id="user_email"
                                v-model="userForm.email"
                                type="email"
                                required
                                :class="inputClasses"
                            />
                            <p
                                v-if="userForm.errors.email"
                                class="mt-1 text-xs text-red-400"
                            >
                                {{ userForm.errors.email }}
                            </p>
                        </div>

                        <div>
                            <label
                                for="user_phone_number"
                                class="mb-1.5 block text-xs text-neutral-400"
                                >Phone number</label
                            >
                            <input
                                id="user_phone_number"
                                v-model="userForm.phone_number"
                                type="tel"
                                placeholder="Optional"
                                :class="inputClasses"
                            />
                            <p
                                v-if="userForm.errors.phone_number"
                                class="mt-1 text-xs text-red-400"
                            >
                                {{ userForm.errors.phone_number }}
                            </p>
                        </div>

                        <div>
                            <label
                                for="user_timezone"
                                class="mb-1.5 block text-xs text-neutral-400"
                                >Timezone</label
                            >
                            <select
                                id="user_timezone"
                                v-model="userForm.timezone"
                                :class="inputClasses"
                            >
                                <option
                                    v-for="tz in timezones"
                                    :key="tz"
                                    :value="tz"
                                >
                                    {{ tz }}
                                </option>
                            </select>
                            <p
                                v-if="userForm.errors.timezone"
                                class="mt-1 text-xs text-red-400"
                            >
                                {{ userForm.errors.timezone }}
                            </p>
                        </div>

                        <div v-if="!editingUser" class="grid grid-cols-2 gap-3">
                            <div>
                                <label
                                    for="user_password"
                                    class="mb-1.5 block text-xs text-neutral-400"
                                    >Password</label
                                >
                                <input
                                    id="user_password"
                                    v-model="userForm.password"
                                    type="password"
                                    required
                                    :class="inputClasses"
                                />
                                <p
                                    v-if="userForm.errors.password"
                                    class="mt-1 text-xs text-red-400"
                                >
                                    {{ userForm.errors.password }}
                                </p>
                                <PasswordRequirements
                                    :password="userForm.password"
                                />
                            </div>

                            <div>
                                <label
                                    for="user_password_confirmation"
                                    class="mb-1.5 block text-xs text-neutral-400"
                                    >Confirm password</label
                                >
                                <input
                                    id="user_password_confirmation"
                                    v-model="userForm.password_confirmation"
                                    type="password"
                                    required
                                    :class="inputClasses"
                                />
                            </div>
                        </div>

                        <div
                            class="flex gap-6 border-t border-neutral-800 pt-4"
                        >
                            <label
                                class="flex items-center gap-2 text-sm text-neutral-300"
                            >
                                <input
                                    v-model="userForm.email_verified"
                                    type="checkbox"
                                    class="rounded border-neutral-700 bg-neutral-950 text-brand focus:ring-brand"
                                />
                                Verified
                            </label>
                            <label
                                class="flex items-center gap-2 text-sm text-neutral-300"
                            >
                                <input
                                    v-model="userForm.is_admin"
                                    type="checkbox"
                                    class="rounded border-neutral-700 bg-neutral-950 text-brand focus:ring-brand"
                                />
                                Admin
                            </label>
                        </div>
                        <p
                            v-if="userForm.errors.is_admin"
                            class="text-xs text-red-400"
                        >
                            {{ userForm.errors.is_admin }}
                        </p>

                        <div class="mt-2 flex justify-end gap-3">
                            <button
                                type="button"
                                class="rounded-md border border-neutral-700 px-4 py-2 text-sm font-medium text-neutral-300 transition-colors hover:bg-neutral-800"
                                @click="closeUserModal"
                            >
                                Cancel
                            </button>
                            <button
                                type="submit"
                                :disabled="userForm.processing"
                                class="rounded-md bg-brand px-4 py-2 text-sm font-medium text-white transition-colors hover:bg-brand-hover disabled:opacity-60"
                            >
                                {{
                                    userForm.processing
                                        ? 'Saving…'
                                        : editingUser
                                          ? 'Save changes'
                                          : 'Create user'
                                }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </Teleport>

        <Teleport to="body">
            <div
                v-if="confirmingImpersonate"
                class="fixed inset-0 z-20 flex items-center justify-center bg-black/60 p-4"
                @click.self="confirmingImpersonate = null"
            >
                <div
                    class="w-full max-w-md rounded-xl border border-neutral-800 bg-neutral-900 p-6"
                >
                    <h2 class="mb-2 text-base font-medium text-white">
                        Impersonate user
                    </h2>
                    <p class="mb-4 text-sm text-neutral-400">
                        Impersonate
                        {{ confirmingImpersonate?.firstName }}
                        {{ confirmingImpersonate?.lastName }}? You'll see
                        Eventure exactly as they do, until you stop
                        impersonating.
                    </p>

                    <div class="flex justify-end gap-3">
                        <button
                            type="button"
                            class="rounded-md border border-neutral-700 px-4 py-2 text-sm font-medium text-neutral-300 transition-colors hover:bg-neutral-800"
                            @click="confirmingImpersonate = null"
                        >
                            Cancel
                        </button>
                        <button
                            type="button"
                            class="rounded-md bg-brand px-4 py-2 text-sm font-medium text-white transition-colors hover:bg-brand-hover"
                            @click="impersonate"
                        >
                            Impersonate
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>

        <Teleport to="body">
            <div
                v-if="confirmingDelete"
                class="fixed inset-0 z-20 flex items-center justify-center bg-black/60 p-4"
                @click.self="confirmingDelete = null"
            >
                <div
                    class="w-full max-w-md rounded-xl border border-neutral-800 bg-neutral-900 p-6"
                >
                    <h2 class="mb-2 text-base font-medium text-white">
                        Delete user
                    </h2>
                    <p class="mb-4 text-sm text-neutral-400">
                        Delete
                        {{ confirmingDelete?.firstName }}
                        {{ confirmingDelete?.lastName }}? This permanently
                        removes their account. Any events they host are deleted
                        too, along with those events' invitations and chat, for
                        everyone invited.
                    </p>

                    <div class="flex justify-end gap-3">
                        <button
                            type="button"
                            class="rounded-md border border-neutral-700 px-4 py-2 text-sm font-medium text-neutral-300 transition-colors hover:bg-neutral-800"
                            @click="confirmingDelete = null"
                        >
                            Cancel
                        </button>
                        <button
                            type="button"
                            :disabled="deleteForm.processing"
                            class="rounded-md bg-red-700 px-4 py-2 text-sm font-medium text-white transition-colors hover:bg-red-600 disabled:opacity-60"
                            @click="deleteUser"
                        >
                            {{
                                deleteForm.processing
                                    ? 'Deleting…'
                                    : 'Delete user'
                            }}
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>

        <Teleport to="body">
            <div
                v-if="confirmingLock"
                class="fixed inset-0 z-20 flex items-center justify-center bg-black/60 p-4"
                @click.self="confirmingLock = null"
            >
                <div
                    class="w-full max-w-md rounded-xl border border-neutral-800 bg-neutral-900 p-6"
                >
                    <h2 class="mb-2 text-base font-medium text-white">
                        Lock user
                    </h2>
                    <p class="mb-4 text-sm text-neutral-400">
                        Lock
                        {{ confirmingLock?.firstName }}
                        {{ confirmingLock?.lastName }}? They'll be signed out
                        and won't be able to log in until an admin unlocks their
                        account. Their events and connections stay as they are.
                    </p>

                    <div class="flex justify-end gap-3">
                        <button
                            type="button"
                            class="rounded-md border border-neutral-700 px-4 py-2 text-sm font-medium text-neutral-300 transition-colors hover:bg-neutral-800"
                            @click="confirmingLock = null"
                        >
                            Cancel
                        </button>
                        <button
                            type="button"
                            :disabled="lockForm.processing"
                            class="rounded-md bg-amber-600 px-4 py-2 text-sm font-medium text-white transition-colors hover:bg-amber-500 disabled:opacity-60"
                            @click="lockUser"
                        >
                            {{ lockForm.processing ? 'Locking…' : 'Lock user' }}
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>
    </AppLayout>
</template>
