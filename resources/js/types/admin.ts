export type AdminUser = {
    id: number;
    firstName: string;
    lastName: string;
    displayName: string | null;
    email: string;
    phoneNumber: string | null;
    timezone: string;
    isAdmin: boolean;
    isLocked: boolean;
    emailVerifiedAt: string | null;
    createdAt: string;
};

export type AdminUserPage = {
    data: AdminUser[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
};

export type AdminUsersFilters = {
    search: string;
    sort: string;
    direction: 'asc' | 'desc';
};

export type AdminUsersPageProps = {
    users: AdminUserPage;
    filters: AdminUsersFilters;
};
