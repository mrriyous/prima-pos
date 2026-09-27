export type User = {
    id: number;
    name: string;
    username: string;
    email: string | null;
    role: 'cashier' | 'manager' | 'admin';
    role_label?: string;
    initials?: string;
    is_active: boolean;
    phone?: string | null;
    avatar?: string | null;
    avatar_url?: string | null;
    address?: string | null;
    city?: string | null;
    post_code?: string | null;
    email_verified_at: string | null;
    two_factor_enabled?: boolean;
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
};

export type Auth = {
    user: User;
    permissions: string[];
};

export type Passkey = {
    id: number;
    name: string;
    authenticator: string | null;
    created_at_diff: string;
    last_used_at_diff: string | null;
};

export type TwoFactorConfigContent = {
    title: string;
    description: string;
    buttonText: string;
};
