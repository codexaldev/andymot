export type UserRoleCode =
    | 'general_admin'
    | 'seller'
    | 'mechanic'
    | 'cashier'
    | 'accountant'
    | 'branch_manager'
    | 'operator';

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
    view_employees: boolean;
    manage_employees: boolean;
    view_clients: boolean;
    create_clients: boolean;
    update_clients: boolean;
    anonymize_clients: boolean;
    view_vehicles: boolean;
    create_vehicles: boolean;
    update_vehicles: boolean;
    transfer_vehicle_owner: boolean;
    view_products: boolean;
    manage_products: boolean;
    view_services: boolean;
    manage_services: boolean;
    manage_branch_prices: boolean;
    view_suppliers: boolean;
    manage_suppliers: boolean;
    view_document_series: boolean;
    manage_document_series: boolean;
    view_inventory: boolean;
    adjust_inventory: boolean;
    close_inventory_period: boolean;
    view_purchases: boolean;
    create_purchases: boolean;
    view_service_orders: boolean;
    create_service_orders: boolean;
    update_service_orders: boolean;
    transition_service_orders: boolean;
    cancel_service_orders: boolean;
    settle_service_orders: boolean;
    view_maintenance_kits: boolean;
    manage_maintenance_kits: boolean;
    view_invoices: boolean;
    view_payment_catalogs: boolean;
    manage_payment_catalogs: boolean;
    use_pos: boolean;
    view_payments: boolean;
    create_payments: boolean;
    void_payments: boolean;
    view_receivables: boolean;
    view_payables: boolean;
    pay_payables: boolean;
    create_returns: boolean;
    view_cash_registers: boolean;
    open_cash_registers: boolean;
    manage_cash_movements: boolean;
    close_cash_registers: boolean;
    execute_imports: boolean;
    manage_backups: boolean;
    manage_electronic_invoicing: boolean;
    resend_electronic_invoicing: boolean;
    emit_electronic_notes: boolean;
    void_electronic_invoicing: boolean;
    view_commissions: boolean;
    view_alerts: boolean;
    manage_alerts: boolean;
    view_reminders: boolean;
    manage_reminders: boolean;
    manage_pdf_links: boolean;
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
