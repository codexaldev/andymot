export type PaginatedData<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
};

export type AlertCategoryCode =
    | 'low_stock'
    | 'electronic_issue'
    | 'overdue_credit'
    | 'stale_stock_order'
    | 'overdue_reminder'
    | 'cash_discrepancy'
    | 'certificate_expiry';

export type AlertSeverityCode = 'info' | 'warning' | 'critical';
export type AlertStatusCode = 'active' | 'acknowledged' | 'resolved';

export type SystemAlertItem = {
    id: number;
    branch_id: number;
    category: AlertCategoryCode;
    severity: AlertSeverityCode;
    title: string;
    message: string;
    action_url: string | null;
    status: AlertStatusCode;
    detected_at: string;
};

export type AlertBellPayload = {
    unread_count: number;
    critical_count: number;
    alerts: SystemAlertItem[];
};

export type CommissionAccrualModeCode = 'on_full_payment' | 'proportional';
export type CommissionEntryTypeCode = 'accrual' | 'reversal';

export type ReminderTypeCode =
    | '1_month'
    | '3_months'
    | '6_months'
    | 'mileage'
    | 'custom';

export type ReminderStatusCode = 'pending' | 'sent' | 'returned' | 'dismissed';

export type WhatsappLinkData = {
    allowed: boolean;
    reason: string | null;
    phone: string | null;
    message: string;
    url: string | null;
};

export type PdfShareLinkItem = {
    id: number;
    uuid: string;
    format: 'a4' | '80mm';
    signed_url: string;
    expires_at: string;
    is_accessible: boolean;
    is_revoked: boolean;
    download_count: number;
};

export type DashboardMetrics = {
    filters: {
        date_from: string;
        date_to: string;
        is_global: boolean;
    };
    kpis: {
        in_patio_count: number;
        ready_count: number;
        low_stock_count: number;
        overdue_reminders_count: number;
        receivables_total: string;
        payables_total: string;
        today_cash_balance: string;
        today_cash_inflows: string;
        sales_total: string;
        referential_igv: {
            sales_igv: string;
            purchases_igv_credit: string;
            estimated_net_igv: string;
        } | null;
    };
    charts: {
        sales_evolution: Array<{
            date: string;
            label: string;
            boleta: number;
            factura: number;
            internal_sale_note: number;
        }>;
        payment_mix: {
            cash_condition: number;
            credit_condition: number;
            methods: Array<{
                method: string;
                amount: number;
            }>;
        };
        parts_vs_labor: {
            parts_total: string;
            labor_total: string;
            internal_cost_total: string | null;
            estimated_profit: string | null;
            can_view_profit: boolean;
        };
        mechanic_performance: Array<{
            employee_id: number;
            employee_name: string;
            orders_count: number;
            labor_total: number;
            commission_total: number;
        }>;
    };
};
