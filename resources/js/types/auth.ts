export type User = {
    id: number;
    first_name: string;
    last_name: string;
    display_name: string | null;
    email: string;
    phone_number: string | null;
    timezone: string;
    is_admin: boolean;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
};

export type Auth = {
    user: User;
    impersonator: User | null;
};
