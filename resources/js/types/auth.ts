export type User = {
    id: number;
    name: string;
    email: string;
    is_active: boolean;
    must_change_password: boolean;
    is_bootstrap_admin: boolean;
};

export type AuthPermissions = {
    manage_company_settings: boolean;
    manage_tax_rates: boolean;
};

export type Auth = {
    user: User | null;
    can: AuthPermissions;
};

export type ActiveSession = {
    id: string;
    ip_address: string | null;
    is_current_device: boolean;
    browser: string;
    platform: string;
    last_active_at: string;
    last_active_human: string;
};
