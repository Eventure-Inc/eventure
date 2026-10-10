<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import { index as adminUsersIndex } from '@/routes/admin/users';
import type { AdminUser, AdminUsersPageProps } from '@/types';
import { Head, router } from '@inertiajs/vue3';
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
import { computed, ref } from 'vue';

const props = defineProps<AdminUsersPageProps>();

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
        id: 'phoneNumber',
        header: 'Phone',
        cell: (ctx) => ctx.row.original.phoneNumber ?? '—',
    }),
    helper.display({
        id: 'timezone',
        header: 'Timezone',
        cell: (ctx) => ctx.row.original.timezone,
    }),
    helper.display({
        id: 'verified',
        header: 'Verified',
        cell: (ctx) =>
            ctx.row.original.emailVerifiedAt ? 'Verified' : 'Unverified',
    }),
    helper.accessor('isAdmin', {
        id: 'isAdmin',
        header: 'Admin',
        cell: (ctx) => (ctx.row.original.isAdmin ? 'Admin' : ''),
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
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-if="table.getRowModel().rows.length === 0"
                            class="border-b border-neutral-800 last:border-0"
                        >
                            <td
                                :colspan="columns.length"
                                class="px-4 py-6 text-center text-neutral-500"
                            >
                                No users match your search.
                            </td>
                        </tr>
                        <tr
                            v-for="row in table.getRowModel().rows"
                            :key="row.id"
                            class="border-b border-neutral-800 last:border-0 hover:bg-neutral-800/40"
                        >
                            <td
                                v-for="cell in row.getAllCells()"
                                :key="cell.id"
                                class="px-4 py-2.5 text-neutral-300"
                            >
                                <FlexRender :cell="cell" />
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
    </AppLayout>
</template>
