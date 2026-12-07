export type UserRoleCode =
    | 'general_admin'
    | 'branch_manager'
    | 'operator'
    | 'accountant';

export type User = {
    id: number;
    name: string;
    email: string;
    branch_id: number | null;
    role: UserRoleCode | null;
    max_discount_percent: string;
    is_active: boolean;
    must_change_password: boolean;
    two_factor_enabled: boolean;
};

export type AuthPermissions = {
    manage_company_settings: boolean;
    manage_tax_rates: boolean;
    manage_branches: boolean;
    manage_users: boolean;
    view_audit_log: boolean;
    view_fiscal: boolean;
    view_costs: boolean;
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

export type ManagedUserItem = {
    id: number;
    name: string;
    email: string;
    role: UserRoleCode;
    max_discount_percent: string;
    branch_id: number | null;
    branch_name: string | null;
    is_active: boolean;
    must_change_password: boolean;
    two_factor_enabled: boolean;
    can_edit: boolean;
    can_toggle_status: boolean;
};
