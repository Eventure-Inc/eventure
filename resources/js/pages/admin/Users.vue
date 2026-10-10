<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import {
    destroy as adminUserDestroy,
    index as adminUsersIndex,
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

const editingUser = ref<AdminUser | null>(null);
const editForm = useForm({
    first_name: '',
    last_name: '',
    display_name: '',
    email: '',
    phone_number: '',
    timezone: '',
    is_admin: false,
    email_verified: false,
});

function openEdit(user: AdminUser) {
    editingUser.value = user;
    editForm.clearErrors();
    editForm.first_name = user.firstName;
    editForm.last_name = user.lastName;
    editForm.display_name = user.displayName ?? '';
    editForm.email = user.email;
    editForm.phone_number = user.phoneNumber ?? '';
    editForm.timezone = user.timezone;
    editForm.is_admin = user.isAdmin;
    editForm.email_verified = user.emailVerifiedAt !== null;
}

function closeEdit() {
    editingUser.value = null;
    editForm.clearErrors();
}

function saveEdit() {
    if (!editingUser.value) {
        return;
    }

    editForm.patch(adminUserUpdate.url(editingUser.value.id), {
        preserveScroll: true,
        onSuccess: () => closeEdit(),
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
            <h1 class="mb-4 text-xl font-semibold text-white">User accounts</h1>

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
                                        cell.column.id === 'isAdmin',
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
                v-if="editingUser"
                class="fixed inset-0 z-20 flex items-center justify-center bg-black/60 p-4"
                @click.self="closeEdit"
            >
                <div
                    class="w-full max-w-lg rounded-xl border border-neutral-800 bg-neutral-900 p-6"
                >
                    <h2 class="mb-4 text-base font-medium text-white">
                        Edit user
                    </h2>

                    <form
                        class="flex flex-col gap-4"
                        @submit.prevent="saveEdit"
                    >
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label
                                    for="edit_first_name"
                                    class="mb-1.5 block text-xs text-neutral-400"
                                    >First name</label
                                >
                                <input
                                    id="edit_first_name"
                                    v-model="editForm.first_name"
                                    type="text"
                                    required
                                    :class="inputClasses"
                                />
                                <p
                                    v-if="editForm.errors.first_name"
                                    class="mt-1 text-xs text-red-400"
                                >
                                    {{ editForm.errors.first_name }}
                                </p>
                            </div>

                            <div>
                                <label
                                    for="edit_last_name"
                                    class="mb-1.5 block text-xs text-neutral-400"
                                    >Last name</label
                                >
                                <input
                                    id="edit_last_name"
                                    v-model="editForm.last_name"
                                    type="text"
                                    required
                                    :class="inputClasses"
                                />
                                <p
                                    v-if="editForm.errors.last_name"
                                    class="mt-1 text-xs text-red-400"
                                >
                                    {{ editForm.errors.last_name }}
                                </p>
                            </div>
                        </div>

                        <div>
                            <label
                                for="edit_display_name"
                                class="mb-1.5 block text-xs text-neutral-400"
                                >Display name</label
                            >
                            <input
                                id="edit_display_name"
                                v-model="editForm.display_name"
                                type="text"
                                placeholder="Optional"
                                :class="inputClasses"
                            />
                            <p
                                v-if="editForm.errors.display_name"
                                class="mt-1 text-xs text-red-400"
                            >
                                {{ editForm.errors.display_name }}
                            </p>
                        </div>

                        <div>
                            <label
                                for="edit_email"
                                class="mb-1.5 block text-xs text-neutral-400"
                                >Email</label
                            >
                            <input
                                id="edit_email"
                                v-model="editForm.email"
                                type="email"
                                required
                                :class="inputClasses"
                            />
                            <p
                                v-if="editForm.errors.email"
                                class="mt-1 text-xs text-red-400"
                            >
                                {{ editForm.errors.email }}
                            </p>
                        </div>

                        <div>
                            <label
                                for="edit_phone_number"
                                class="mb-1.5 block text-xs text-neutral-400"
                                >Phone number</label
                            >
                            <input
                                id="edit_phone_number"
                                v-model="editForm.phone_number"
                                type="tel"
                                placeholder="Optional"
                                :class="inputClasses"
                            />
                            <p
                                v-if="editForm.errors.phone_number"
                                class="mt-1 text-xs text-red-400"
                            >
                                {{ editForm.errors.phone_number }}
                            </p>
                        </div>

                        <div>
                            <label
                                for="edit_timezone"
                                class="mb-1.5 block text-xs text-neutral-400"
                                >Timezone</label
                            >
                            <select
                                id="edit_timezone"
                                v-model="editForm.timezone"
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
                                v-if="editForm.errors.timezone"
                                class="mt-1 text-xs text-red-400"
                            >
                                {{ editForm.errors.timezone }}
                            </p>
                        </div>

                        <div
                            class="flex gap-6 border-t border-neutral-800 pt-4"
                        >
                            <label
                                class="flex items-center gap-2 text-sm text-neutral-300"
                            >
                                <input
                                    v-model="editForm.email_verified"
                                    type="checkbox"
                                    class="rounded border-neutral-700 bg-neutral-950 text-brand focus:ring-brand"
                                />
                                Verified
                            </label>
                            <label
                                class="flex items-center gap-2 text-sm text-neutral-300"
                            >
                                <input
                                    v-model="editForm.is_admin"
                                    type="checkbox"
                                    class="rounded border-neutral-700 bg-neutral-950 text-brand focus:ring-brand"
                                />
                                Admin
                            </label>
                        </div>
                        <p
                            v-if="editForm.errors.is_admin"
                            class="text-xs text-red-400"
                        >
                            {{ editForm.errors.is_admin }}
                        </p>

                        <div class="mt-2 flex justify-end gap-3">
                            <button
                                type="button"
                                class="rounded-md border border-neutral-700 px-4 py-2 text-sm font-medium text-neutral-300 transition-colors hover:bg-neutral-800"
                                @click="closeEdit"
                            >
                                Cancel
                            </button>
                            <button
                                type="submit"
                                :disabled="editForm.processing"
                                class="rounded-md bg-brand px-4 py-2 text-sm font-medium text-white transition-colors hover:bg-brand-hover disabled:opacity-60"
                            >
                                {{
                                    editForm.processing
                                        ? 'Saving…'
                                        : 'Save changes'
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
    </AppLayout>
</template>
