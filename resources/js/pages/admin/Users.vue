<script setup lang="ts">
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import PageHeader from '@/components/PageHeader.vue';
import PasswordRequirements from '@/components/PasswordRequirements.vue';
import UserAvatar from '@/components/UserAvatar.vue';
import AppLayout from '@/layouts/AppLayout.vue';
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
import { computed, h, onUnmounted, ref, watch } from 'vue';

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

function clearSearch() {
    search.value = '';
    fetchPage({ page: 1 });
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

function closeModalOnEscape(event: KeyboardEvent) {
    if (event.key === 'Escape') {
        closeUserModal();
    }
}

watch(userModalOpen, (open) => {
    if (open) {
        document.addEventListener('keydown', closeModalOnEscape);
    } else {
        document.removeEventListener('keydown', closeModalOnEscape);
    }
});

onUnmounted(() => document.removeEventListener('keydown', closeModalOnEscape));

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

function shortDate(iso: string): string {
    return new Date(iso).toLocaleDateString(undefined, {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
    });
}

function pill(label: string, icon: string, classes: string) {
    return h(
        'span',
        {
            class: `inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-semibold ring-1 ${classes}`,
        },
        [h('i', { class: `ti ti-${icon}`, 'aria-hidden': 'true' }), label],
    );
}

/*
 * Column ids double as the `sort` value sent to AdminUserController, so
 * they must match its SORTABLE column names.
 */
const columns = helper.columns([
    helper.accessor('firstName', {
        id: 'first_name',
        header: 'Name',
        cell: (ctx) => {
            const user = ctx.row.original;

            return h('div', { class: 'flex min-w-0 items-center gap-3' }, [
                h(UserAvatar, {
                    firstName: user.firstName,
                    lastName: user.lastName,
                    seed: user.id,
                    size: 'sm',
                }),
                h('div', { class: 'min-w-0' }, [
                    h(
                        'p',
                        { class: 'truncate font-medium text-white' },
                        `${user.firstName} ${user.lastName}`,
                    ),
                    user.displayName
                        ? h(
                              'p',
                              { class: 'truncate text-xs text-neutral-500' },
                              user.displayName,
                          )
                        : null,
                    h(
                        'p',
                        {
                            class: 'truncate text-xs text-neutral-500 md:hidden',
                        },
                        user.email,
                    ),
                ]),
            ]);
        },
    }),
    helper.accessor('email', {
        id: 'email',
        header: 'Email',
    }),
    helper.display({
        id: 'status',
        header: 'Status',
        cell: (ctx) => {
            const user = ctx.row.original;

            return h('div', { class: 'flex flex-wrap gap-1.5' }, [
                user.isAdmin
                    ? pill(
                          'Admin',
                          'shield-lock',
                          'bg-sky-400/15 text-sky-200 ring-sky-300/30',
                      )
                    : null,
                user.isLocked
                    ? pill(
                          'Locked',
                          'lock',
                          'bg-amber-400/15 text-amber-200 ring-amber-300/30',
                      )
                    : null,
                user.emailVerifiedAt
                    ? pill(
                          'Verified',
                          'circle-check',
                          'bg-emerald-400/10 text-emerald-200 ring-emerald-300/25',
                      )
                    : pill(
                          'Unverified',
                          'mail-question',
                          'bg-white/5 text-neutral-400 ring-white/10',
                      ),
            ]);
        },
    }),
    helper.accessor('createdAt', {
        id: 'created_at',
        header: 'Joined',
        cell: (ctx) => shortDate(ctx.row.original.createdAt),
    }),
]);

/** Columns hidden on narrow screens; the name cell repeats the email there. */
const columnClasses: Record<string, string> = {
    email: 'hidden md:table-cell',
    created_at: 'hidden sm:table-cell whitespace-nowrap',
};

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

const rangeLabel = computed(() => {
    if (props.users.total === 0) {
        return 'No users';
    }

    const first = (props.users.current_page - 1) * props.users.per_page + 1;
    const last = Math.min(
        props.users.current_page * props.users.per_page,
        props.users.total,
    );

    return `${first}–${last} of ${props.users.total}`;
});

const actionButtonClasses =
    'flex size-8 items-center justify-center rounded-full text-neutral-500 transition-colors focus-visible:outline-2 focus-visible:outline-emerald-300';
</script>

<template>
    <Head title="Admin" />

    <AppLayout atmosphere="subtle">
        <div class="shell pt-8 sm:pt-12">
            <PageHeader eyebrow="Admin" title="User accounts">
                <template #subtitle>
                    <span class="text-white tabular-nums">{{
                        props.users.total
                    }}</span>
                    {{ props.users.total === 1 ? 'account' : 'accounts' }}.
                    Click a row to edit it.
                </template>
                <template #actions>
                    <button
                        type="button"
                        class="btn btn-primary"
                        @click="openCreate"
                    >
                        <i class="ti ti-user-plus" aria-hidden="true" />
                        Create user
                    </button>
                </template>
            </PageHeader>

            <div class="relative mt-8">
                <i
                    class="ti ti-search pointer-events-none absolute top-1/2 left-3.5 -translate-y-1/2 text-lg text-neutral-500"
                    aria-hidden="true"
                />
                <input
                    v-model="search"
                    type="search"
                    placeholder="Search by name or email"
                    aria-label="Search users by name or email"
                    class="field py-3 pr-10 pl-10"
                    @input="onSearchInput"
                />
                <button
                    v-if="search"
                    type="button"
                    class="absolute top-1/2 right-2 flex size-8 -translate-y-1/2 items-center justify-center rounded-full text-neutral-500 hover:bg-white/10 hover:text-white"
                    aria-label="Clear search"
                    @click="clearSearch"
                >
                    <i class="ti ti-x" aria-hidden="true" />
                </button>
            </div>

            <div class="mt-4 overflow-x-auto surface">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr
                            v-for="group in table.getHeaderGroups()"
                            :key="group.id"
                            class="border-b border-white/[0.06]"
                        >
                            <th
                                v-for="header in group.headers"
                                :key="header.id"
                                scope="col"
                                class="px-4 py-3 text-xs font-semibold tracking-wider text-neutral-500 uppercase"
                                :class="columnClasses[header.column.id]"
                                :aria-sort="
                                    header.column.getIsSorted() === 'asc'
                                        ? 'ascending'
                                        : header.column.getIsSorted() === 'desc'
                                          ? 'descending'
                                          : undefined
                                "
                            >
                                <button
                                    v-if="header.column.getCanSort()"
                                    type="button"
                                    class="group/sort inline-flex items-center gap-1 uppercase transition-colors hover:text-neutral-200"
                                    :class="{
                                        'text-neutral-200':
                                            header.column.getIsSorted(),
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
                                    <i
                                        class="ti text-sm"
                                        :class="
                                            header.column.getIsSorted() ===
                                            'asc'
                                                ? 'ti-arrow-up text-emerald-300'
                                                : header.column.getIsSorted() ===
                                                    'desc'
                                                  ? 'ti-arrow-down text-emerald-300'
                                                  : 'ti-arrows-sort opacity-0 group-hover/sort:opacity-60'
                                        "
                                        aria-hidden="true"
                                    />
                                </button>
                                <FlexRender
                                    v-else-if="!header.isPlaceholder"
                                    :header="header"
                                />
                            </th>
                            <th scope="col" class="px-4 py-3">
                                <span class="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-if="table.getRowModel().rows.length === 0">
                            <td
                                :colspan="columns.length + 1"
                                class="px-4 py-12 text-center"
                            >
                                <i
                                    class="ti ti-user-search text-3xl text-neutral-600"
                                    aria-hidden="true"
                                />
                                <p class="mt-2 text-neutral-400">
                                    No users match your search.
                                </p>
                            </td>
                        </tr>
                        <tr
                            v-for="row in table.getRowModel().rows"
                            :key="row.id"
                            tabindex="0"
                            class="group/row cursor-pointer border-b border-white/[0.04] transition-colors last:border-0 hover:bg-white/[0.03] focus-visible:bg-white/[0.04] focus-visible:outline-none"
                            :class="{
                                'bg-amber-400/[0.03]': row.original.isLocked,
                            }"
                            @click="openEdit(row.original)"
                            @keydown.enter.self="openEdit(row.original)"
                        >
                            <td
                                v-for="cell in row.getAllCells()"
                                :key="cell.id"
                                class="px-4 py-3 text-neutral-400"
                                :class="columnClasses[cell.column.id]"
                            >
                                <FlexRender :cell="cell" />
                            </td>
                            <td class="px-3 py-3 text-right whitespace-nowrap">
                                <div
                                    v-if="!isSelfOrAdmin(row.original)"
                                    class="inline-flex items-center gap-0.5"
                                >
                                    <button
                                        type="button"
                                        :class="actionButtonClasses"
                                        class="hover:bg-white/10 hover:text-white"
                                        title="Impersonate"
                                        :aria-label="`Impersonate ${row.original.firstName} ${row.original.lastName}`"
                                        @click.stop="
                                            confirmingImpersonate = row.original
                                        "
                                    >
                                        <i
                                            class="ti ti-switch-horizontal text-base"
                                            aria-hidden="true"
                                        />
                                    </button>

                                    <button
                                        v-if="row.original.isLocked"
                                        type="button"
                                        :class="actionButtonClasses"
                                        class="text-amber-300 hover:bg-amber-400/15"
                                        title="Unlock user"
                                        :aria-label="`Unlock ${row.original.firstName} ${row.original.lastName}`"
                                        @click.stop="unlockUser(row.original)"
                                    >
                                        <i
                                            class="ti ti-lock-open text-base"
                                            aria-hidden="true"
                                        />
                                    </button>
                                    <button
                                        v-else
                                        type="button"
                                        :class="actionButtonClasses"
                                        class="hover:bg-amber-400/15 hover:text-amber-300"
                                        title="Lock user"
                                        :aria-label="`Lock ${row.original.firstName} ${row.original.lastName}`"
                                        @click.stop="
                                            confirmingLock = row.original
                                        "
                                    >
                                        <i
                                            class="ti ti-lock text-base"
                                            aria-hidden="true"
                                        />
                                    </button>

                                    <button
                                        type="button"
                                        :class="actionButtonClasses"
                                        class="hover:bg-red-500/15 hover:text-red-300"
                                        title="Delete user"
                                        :aria-label="`Delete ${row.original.firstName} ${row.original.lastName}`"
                                        @click.stop="
                                            confirmingDelete = row.original
                                        "
                                    >
                                        <i
                                            class="ti ti-trash text-base"
                                            aria-hidden="true"
                                        />
                                    </button>
                                </div>
                                <span
                                    v-else-if="
                                        row.original.id === currentUserId
                                    "
                                    class="rounded-full bg-white/5 px-2 py-0.5 text-[11px] text-neutral-500"
                                    >You</span
                                >
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <nav
                class="mt-4 flex items-center justify-between gap-3 text-sm"
                aria-label="Pagination"
            >
                <p class="text-neutral-500 tabular-nums">{{ rangeLabel }}</p>
                <div class="flex items-center gap-2">
                    <span class="hidden text-neutral-500 sm:inline"
                        >Page {{ props.users.current_page }} of
                        {{ props.users.last_page }}</span
                    >
                    <button
                        type="button"
                        :disabled="!table.getCanPreviousPage()"
                        class="btn size-9 rounded-full btn-secondary p-0"
                        aria-label="Previous page"
                        @click="table.previousPage()"
                    >
                        <i class="ti ti-chevron-left" aria-hidden="true" />
                    </button>
                    <button
                        type="button"
                        :disabled="!table.getCanNextPage()"
                        class="btn size-9 rounded-full btn-secondary p-0"
                        aria-label="Next page"
                        @click="table.nextPage()"
                    >
                        <i class="ti ti-chevron-right" aria-hidden="true" />
                    </button>
                </div>
            </nav>
        </div>

        <Teleport to="body">
            <Transition
                enter-active-class="transition duration-200 ease-out"
                enter-from-class="opacity-0"
                leave-active-class="transition duration-150 ease-in"
                leave-to-class="opacity-0"
            >
                <div
                    v-if="userModalOpen"
                    class="fixed inset-0 z-30 flex items-start justify-center overflow-y-auto bg-black/70 p-3 backdrop-blur-sm sm:p-4"
                    @click.self="closeUserModal"
                >
                    <div
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="user-modal-title"
                        class="relative my-8 w-full max-w-lg animate-rise rounded-3xl bg-graphite-900 shadow-2xl ring-1 shadow-black/60 ring-white/10"
                    >
                        <div
                            class="flex items-center gap-3 border-b border-white/[0.06] px-6 py-5"
                        >
                            <UserAvatar
                                v-if="editingUser"
                                :first-name="editingUser.firstName"
                                :last-name="editingUser.lastName"
                                :seed="editingUser.id"
                            />
                            <span
                                v-else
                                class="flex size-10 items-center justify-center rounded-full bg-gradient-to-br from-emerald-300 to-teal-600 text-neutral-950"
                                aria-hidden="true"
                            >
                                <i class="ti ti-user-plus text-lg" />
                            </span>
                            <div class="min-w-0 flex-1">
                                <h2
                                    id="user-modal-title"
                                    class="text-lg font-semibold text-white"
                                >
                                    {{
                                        editingUser
                                            ? 'Edit user'
                                            : 'Create user'
                                    }}
                                </h2>
                                <p
                                    v-if="editingUser"
                                    class="truncate text-xs text-neutral-500"
                                >
                                    Joined
                                    {{ shortDate(editingUser.createdAt) }}
                                </p>
                            </div>
                            <button
                                type="button"
                                class="flex size-9 items-center justify-center rounded-full text-neutral-400 transition-colors hover:bg-white/5 hover:text-white"
                                aria-label="Close"
                                @click="closeUserModal"
                            >
                                <i class="ti ti-x text-xl" aria-hidden="true" />
                            </button>
                        </div>

                        <form
                            class="flex flex-col gap-5 p-6"
                            @submit.prevent="saveUser"
                        >
                            <fieldset class="space-y-4">
                                <legend class="mb-3 eyebrow text-neutral-500">
                                    Profile
                                </legend>
                                <div
                                    class="grid grid-cols-1 gap-3 sm:grid-cols-2"
                                >
                                    <div>
                                        <label
                                            for="user_first_name"
                                            class="mb-1.5 block text-xs font-medium text-neutral-400"
                                            >First name</label
                                        >
                                        <input
                                            id="user_first_name"
                                            v-model="userForm.first_name"
                                            type="text"
                                            required
                                            class="field"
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
                                            class="mb-1.5 block text-xs font-medium text-neutral-400"
                                            >Last name</label
                                        >
                                        <input
                                            id="user_last_name"
                                            v-model="userForm.last_name"
                                            type="text"
                                            required
                                            class="field"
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
                                        class="mb-1.5 block text-xs font-medium text-neutral-400"
                                        >Display name
                                        <span class="text-neutral-600"
                                            >(optional)</span
                                        ></label
                                    >
                                    <input
                                        id="user_display_name"
                                        v-model="userForm.display_name"
                                        type="text"
                                        class="field"
                                    />
                                    <p
                                        v-if="userForm.errors.display_name"
                                        class="mt-1 text-xs text-red-400"
                                    >
                                        {{ userForm.errors.display_name }}
                                    </p>
                                </div>
                            </fieldset>

                            <fieldset
                                class="space-y-4 border-t border-white/[0.06] pt-5"
                            >
                                <legend class="mb-3 eyebrow text-neutral-500">
                                    Contact
                                </legend>
                                <div>
                                    <label
                                        for="user_email"
                                        class="mb-1.5 block text-xs font-medium text-neutral-400"
                                        >Email</label
                                    >
                                    <input
                                        id="user_email"
                                        v-model="userForm.email"
                                        type="email"
                                        required
                                        class="field"
                                    />
                                    <p
                                        v-if="userForm.errors.email"
                                        class="mt-1 text-xs text-red-400"
                                    >
                                        {{ userForm.errors.email }}
                                    </p>
                                </div>

                                <div
                                    class="grid grid-cols-1 gap-3 sm:grid-cols-2"
                                >
                                    <div>
                                        <label
                                            for="user_phone_number"
                                            class="mb-1.5 block text-xs font-medium text-neutral-400"
                                            >Phone
                                            <span class="text-neutral-600"
                                                >(optional)</span
                                            ></label
                                        >
                                        <input
                                            id="user_phone_number"
                                            v-model="userForm.phone_number"
                                            type="tel"
                                            class="field"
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
                                            class="mb-1.5 block text-xs font-medium text-neutral-400"
                                            >Timezone</label
                                        >
                                        <select
                                            id="user_timezone"
                                            v-model="userForm.timezone"
                                            class="field"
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
                                </div>
                            </fieldset>

                            <fieldset
                                v-if="!editingUser"
                                class="space-y-4 border-t border-white/[0.06] pt-5"
                            >
                                <legend class="mb-3 eyebrow text-neutral-500">
                                    Password
                                </legend>
                                <div
                                    class="grid grid-cols-1 gap-3 sm:grid-cols-2"
                                >
                                    <div>
                                        <label
                                            for="user_password"
                                            class="mb-1.5 block text-xs font-medium text-neutral-400"
                                            >Password</label
                                        >
                                        <input
                                            id="user_password"
                                            v-model="userForm.password"
                                            type="password"
                                            required
                                            autocomplete="new-password"
                                            class="field"
                                        />
                                        <p
                                            v-if="userForm.errors.password"
                                            class="mt-1 text-xs text-red-400"
                                        >
                                            {{ userForm.errors.password }}
                                        </p>
                                    </div>

                                    <div>
                                        <label
                                            for="user_password_confirmation"
                                            class="mb-1.5 block text-xs font-medium text-neutral-400"
                                            >Confirm password</label
                                        >
                                        <input
                                            id="user_password_confirmation"
                                            v-model="
                                                userForm.password_confirmation
                                            "
                                            type="password"
                                            required
                                            autocomplete="new-password"
                                            class="field"
                                        />
                                    </div>
                                </div>
                                <PasswordRequirements
                                    :password="userForm.password"
                                />
                            </fieldset>

                            <fieldset
                                class="space-y-2 border-t border-white/[0.06] pt-5"
                            >
                                <legend class="mb-3 eyebrow text-neutral-500">
                                    Access
                                </legend>
                                <label
                                    class="flex cursor-pointer items-center justify-between gap-4 rounded-2xl bg-white/[0.03] px-4 py-3 ring-1 ring-white/[0.08]"
                                >
                                    <span>
                                        <span
                                            class="block text-sm font-medium text-white"
                                            >Email verified</span
                                        >
                                        <span
                                            class="block text-xs text-neutral-500"
                                            >Unverified accounts must confirm
                                            their email first.</span
                                        >
                                    </span>
                                    <input
                                        v-model="userForm.email_verified"
                                        type="checkbox"
                                        role="switch"
                                        class="peer sr-only"
                                    />
                                    <span
                                        class="relative h-6 w-11 shrink-0 rounded-full bg-white/10 transition-colors peer-checked:bg-emerald-400 peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-emerald-300 after:absolute after:top-0.5 after:left-0.5 after:size-5 after:rounded-full after:bg-white after:shadow after:transition-transform peer-checked:after:translate-x-5"
                                        aria-hidden="true"
                                    />
                                </label>
                                <label
                                    class="flex cursor-pointer items-center justify-between gap-4 rounded-2xl bg-white/[0.03] px-4 py-3 ring-1 ring-white/[0.08]"
                                >
                                    <span>
                                        <span
                                            class="block text-sm font-medium text-white"
                                            >Administrator</span
                                        >
                                        <span
                                            class="block text-xs text-neutral-500"
                                            >Can manage every account from this
                                            page.</span
                                        >
                                    </span>
                                    <input
                                        v-model="userForm.is_admin"
                                        type="checkbox"
                                        role="switch"
                                        class="peer sr-only"
                                    />
                                    <span
                                        class="relative h-6 w-11 shrink-0 rounded-full bg-white/10 transition-colors peer-checked:bg-emerald-400 peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-emerald-300 after:absolute after:top-0.5 after:left-0.5 after:size-5 after:rounded-full after:bg-white after:shadow after:transition-transform peer-checked:after:translate-x-5"
                                        aria-hidden="true"
                                    />
                                </label>
                                <p
                                    v-if="userForm.errors.is_admin"
                                    class="text-xs text-red-400"
                                >
                                    {{ userForm.errors.is_admin }}
                                </p>
                            </fieldset>

                            <div
                                class="flex flex-col-reverse gap-2 border-t border-white/[0.06] pt-5 sm:flex-row sm:justify-end"
                            >
                                <button
                                    type="button"
                                    class="btn btn-secondary"
                                    @click="closeUserModal"
                                >
                                    Cancel
                                </button>
                                <button
                                    type="submit"
                                    :disabled="userForm.processing"
                                    class="btn btn-primary"
                                >
                                    <i
                                        v-if="userForm.processing"
                                        class="ti ti-loader-2 animate-spin"
                                        aria-hidden="true"
                                    />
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
            </Transition>
        </Teleport>

        <ConfirmDialog
            :open="confirmingImpersonate !== null"
            title="Impersonate user?"
            confirm-label="Impersonate"
            tone="brand"
            icon="switch-horizontal"
            @confirm="impersonate"
            @cancel="confirmingImpersonate = null"
        >
            You'll see Eventure exactly as
            <span class="font-semibold"
                >{{ confirmingImpersonate?.firstName }}
                {{ confirmingImpersonate?.lastName }}</span
            >
            does, until you stop impersonating.
        </ConfirmDialog>

        <ConfirmDialog
            :open="confirmingDelete !== null"
            title="Delete user?"
            confirm-label="Delete user"
            processing-label="Deleting…"
            :processing="deleteForm.processing"
            icon="trash"
            @confirm="deleteUser"
            @cancel="confirmingDelete = null"
        >
            This permanently removes
            <span class="font-semibold"
                >{{ confirmingDelete?.firstName }}
                {{ confirmingDelete?.lastName }}</span
            >'s account. Any events they host are deleted too, along with those
            events' invitations and chat, for everyone invited.
        </ConfirmDialog>

        <ConfirmDialog
            :open="confirmingLock !== null"
            title="Lock user?"
            confirm-label="Lock user"
            processing-label="Locking…"
            :processing="lockForm.processing"
            tone="warning"
            icon="lock"
            @confirm="lockUser"
            @cancel="confirmingLock = null"
        >
            <span class="font-semibold"
                >{{ confirmingLock?.firstName }}
                {{ confirmingLock?.lastName }}</span
            >
            will be signed out and can't log in until an admin unlocks their
            account. Their events and connections stay as they are.
        </ConfirmDialog>
    </AppLayout>
</template>
