export type AuditLogItem = {
    id: number;
    log_name: string;
    event: string;
    description: string;
    subject_type: string | null;
    subject_id: number | null;
    causer_name: string;
    causer_email: string | null;
    branch_name: string | null;
    properties: Record<string, unknown>;
    created_at: string;
};

export type PaginatedResponse<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
    links: Array<{
        url: string | null;
        label: string;
        active: boolean;
    }>;
};
