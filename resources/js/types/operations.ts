export type CashRegisterStatusCode = 'open' | 'closed';

export type CashMovementTypeCode =
    | 'customer_cash_in'
    | 'supplier_cash_out'
    | 'customer_refund_out'
    | 'payment_void_reversal'
    | 'manual_in'
    | 'manual_out';

export type CsvImportEntityCode = 'clients' | 'vehicles' | 'products';

export type CashRegisterSummary = {
    opening_amount: string;
    total_in: string;
    total_out: string;
    customer_cash_in: string;
    manual_in: string;
    manual_out: string;
    supplier_and_refund_out: string;
    expected_balance: string;
    movements_count: number;
};

export type OpenCashRegisterDetail = {
    id: number;
    register_code: string;
    branch_code: string;
    branch_name: string;
    opened_by_name: string;
    opened_at: string;
    opening_amount: string;
    opening_notes: string | null;
    summary: CashRegisterSummary | null;
};

export type CashMovementRow = {
    id: number;
    direction: 'in' | 'out';
    movement_type: CashMovementTypeCode;
    amount: string;
    concept: string;
    reference_document: string | null;
    notes: string | null;
    payment_code: string | null;
    recorded_by_name: string;
    occurred_at: string;
};

export type CashRegisterHistoryRow = {
    id: number;
    branch_code: string;
    branch_name: string;
    register_code: string;
    status: CashRegisterStatusCode;
    opened_by_name: string;
    opened_at: string;
    opening_amount: string;
    opening_notes: string | null;
    closed_by_name: string | null;
    closed_at: string | null;
    expected_closing_amount: string | null;
    counted_closing_amount: string | null;
    discrepancy_amount: string | null;
    closing_notes: string | null;
};

export type OpenCashRegisterBadge = {
    id: number;
    register_code: string;
};

export type CsvImportPreviewRow = {
    row_number: number;
    status: 'valid' | 'error';
    errors: string[];
    normalized: Record<string, unknown>;
    raw: Record<string, string>;
};

export type CsvImportPreviewPayload = {
    batch_token: string;
    entity: CsvImportEntityCode;
    filename: string;
    expires_at: string;
    summary: {
        total_rows: number;
        valid_rows: number;
        error_rows: number;
        can_commit: boolean;
        opening_stock_rows: number;
    };
    headers: string[];
    rows: CsvImportPreviewRow[];
};

export type BackupFileItem = {
    filename: string;
    relative_path: string;
    size_bytes: number;
    last_modified: string;
};

export type BackupPolicyInfo = {
    disk: string;
    retention_days: number;
    max_backups: number;
    database_driver: string;
    schedule_time: string;
};
