import type {
    DocumentSeriesTypeCode,
    SunatUnitCodeValue,
    TaxAffectationCode,
} from './catalog';
import type { CurrencyCodeValue, TaxRegimeCode } from './company';
import type { PaymentConditionCode } from './inventory';
import type {
    ServiceOrderItemTypeCode,
    ServiceOrderServiceTypeCode,
} from './service-order';
import type { DocumentTypeCode } from './workshop';

export type InvoiceOriginCode = 'workshop' | 'pos';

export type SunatBuyerDocumentTypeCode = DocumentTypeCode | 'none';

export type ElectronicProviderCode = 'fake' | 'pse_http' | 'greenter';

export type ElectronicEnvironmentCode = 'beta' | 'production';

export type BoletaDispatchModeCode = 'individual' | 'daily_summary';

export type ElectronicVoidTypeCode =
    | 'communication_void_factura'
    | 'daily_summary_void_boleta';

export type ElectronicDocumentSummary = {
    provider: ElectronicProviderCode;
    environment: ElectronicEnvironmentCode;
    dispatch_mode: BoletaDispatchModeCode;
    status: InvoiceElectronicStatusCode;
    attempts: number;
    sunat_ticket: string | null;
    sunat_response_code: string | null;
    sunat_response_description: string | null;
    digest_hash: string | null;
    has_xml: boolean;
    has_cdr: boolean;
    xml_url: string | null;
    cdr_url: string | null;
    accepted_at: string | null;
    rejected_at: string | null;
    voided_at: string | null;
    next_retry_at: string | null;
};

export type InvoiceChildNoteItem = {
    id: number;
    document_type: DocumentSeriesTypeCode;
    full_number: string;
    total: string;
    electronic_status: InvoiceElectronicStatusCode;
    reason_code: string | null;
    issued_at: string;
};

export type ElectronicVoidRequestItem = {
    id: number;
    void_type: ElectronicVoidTypeCode;
    batch_code: string;
    reason: string;
    status: 'pending' | 'accepted' | 'rejected';
    sunat_ticket: string | null;
    sunat_response_description: string | null;
    requester_name: string;
    requested_at: string;
};

export type ElectronicInvoicingSettingsView = {
    provider: ElectronicProviderCode;
    environment: ElectronicEnvironmentCode;
    is_enabled: boolean;
    boleta_dispatch_mode: BoletaDispatchModeCode;
    void_deadline_days: number;
    pse_endpoint_url: string;
    has_pse_token: boolean;
    has_sunat_sol_user: boolean;
    has_sunat_sol_password: boolean;
    has_certificate: boolean;
    has_certificate_password: boolean;
    certificate_subject: string | null;
    certificate_expires_at: string | null;
    certificate_alert_days: number;
    certificate_alert: {
        level: 'none' | 'ok' | 'expiring_soon' | 'expired';
        days_remaining: number | null;
        message: string | null;
    };
    last_connection_tested_at: string | null;
    last_connection_status: string | null;
    last_connection_message: string | null;
};

export type PaymentMethodCode =
    | 'cash'
    | 'yape'
    | 'plin'
    | 'bank_transfer'
    | 'card';

export type PaymentDirectionCode = 'in' | 'out';

export type PaymentTargetTypeCode =
    | 'customer_receipt'
    | 'supplier_payment'
    | 'customer_refund';

export type PaymentStatusCode = 'active' | 'voided';

export type YapeAccountProviderCode = 'yape' | 'plin';

export type BankItem = {
    id: number;
    code: string;
    name: string;
    short_name: string;
    account_number: string;
    cci: string;
    account_holder: string;
    currency_code: CurrencyCodeValue;
    is_active: boolean;
};

export type BankOption = {
    id: number;
    code: string;
    short_name: string;
    account_number?: string;
    currency_code: CurrencyCodeValue;
};

export type YapeAccountItem = {
    id: number;
    provider: YapeAccountProviderCode;
    alias: string;
    phone_number: string;
    holder_name: string;
    is_active: boolean;
};

export type YapeAccountOption = {
    id: number;
    provider: YapeAccountProviderCode;
    alias: string;
    phone_number: string;
};

export type PaymentTermItem = {
    id: number;
    code: string;
    name: string;
    days: number;
    is_default: boolean;
    is_active: boolean;
};

export type PaymentTermOption = {
    id: number;
    code: string;
    name: string;
    days: number;
    is_default: boolean;
};

export type PriceTierCode = 'normal' | 'preferential' | 'vip';

export type PosProductOption = {
    id: number;
    sku: string;
    barcode: string | null;
    name: string;
    sunat_unit_code: SunatUnitCodeValue;
    tax_affectation: TaxAffectationCode;
    is_fractional: boolean;
    effective_price: string;
    base_sale_price: string;
    preferential_sale_price: string;
    vip_sale_price: string;
    available_stock: string;
    physical_stock: string;
    exact_barcode_match: boolean;
};

export type PaymentAllocationPreview = {
    id: number;
    invoice_id?: number | null;
    purchase_id?: number | null;
    document_number?: string;
    payment_id?: number;
    payment_code?: string;
    payment_method?: PaymentMethodCode;
    payment_status?: PaymentStatusCode;
    reference_number?: string;
    account_label?: string;
    amount: string;
    allocated_at: string;
    notes?: string;
};

export type PaymentListItem = {
    id: number;
    branch_code: string;
    branch_name: string;
    payment_code: string;
    direction: PaymentDirectionCode;
    target_type: PaymentTargetTypeCode;
    payment_method: PaymentMethodCode;
    status: PaymentStatusCode;
    currency_code: CurrencyCodeValue;
    currency_symbol: string;
    exchange_rate: string;
    amount: string;
    amount_pen: string;
    allocated_amount: string;
    unallocated_amount: string;
    reference_number: string;
    paid_at: string;
    party_name: string;
    party_document: string;
    client_id: number | null;
    service_order_id: number | null;
    service_order_code: string | null;
    account_label: string;
    recorder_name: string;
    voider_name: string | null;
    voided_at: string | null;
    void_reason: string | null;
    notes: string;
    allocations: PaymentAllocationPreview[];
};

export type InvoiceReturnSummary = {
    id: number;
    return_code: string;
    total_amount: string;
    credit_applied_amount: string;
    refund_amount: string;
    refund_payment_code: string | null;
    reason: string;
    returner_name: string;
    returned_at: string;
    items_count: number;
};

export type ReceivableRow = {
    id: number;
    branch_code: string;
    branch_name: string;
    full_number: string;
    origin: InvoiceOriginCode;
    document_type: DocumentSeriesTypeCode;
    payment_condition: PaymentConditionCode;
    payment_term_name: string | null;
    due_date: string | null;
    credit_badge: string | null;
    is_overdue: boolean;
    days_overdue: number;
    is_due_soon: boolean;
    client_id: number;
    client_name: string;
    client_document_number: string;
    service_order_code: string | null;
    currency_symbol: string;
    total: string;
    paid_amount: string;
    returned_total: string;
    balance_due: string;
    payment_status: InvoicePaymentStatusCode;
    issued_at: string;
    show_url: string;
};

export type PayableRow = {
    id: number;
    branch_code: string;
    branch_name: string;
    supplier_id: number;
    supplier_ruc: string;
    supplier_name: string;
    full_document_number: string;
    document_type: string;
    payment_condition: PaymentConditionCode;
    issued_at: string;
    due_date: string | null;
    is_overdue: boolean;
    days_overdue: number;
    total_pen: string;
    returned_total_pen: string;
    paid_amount_pen: string;
    balance_due_pen: string;
    payment_status: InvoicePaymentStatusCode;
};

export type InvoiceStatusCode = 'draft' | 'issued' | 'cancelled';

export type InvoicePaymentStatusCode = 'unpaid' | 'partial' | 'paid';

export type InvoiceElectronicStatusCode =
    | 'not_applicable'
    | 'pending'
    | 'accepted'
    | 'rejected'
    | 'voided';

export type MaintenanceKitItemDetail = {
    id: number;
    item_type: 'part_stock' | 'labor';
    product_id: number | null;
    service_id: number | null;
    code: string;
    description: string;
    quantity: string;
    unit_price: string;
    line_total: string;
};

export type MaintenanceKitItemRecord = {
    id: number;
    code: string;
    name: string;
    description: string;
    service_type: ServiceOrderServiceTypeCode;
    compatible_models: string[];
    recommended_interval_km: number | null;
    estimated_minutes: number;
    is_active: boolean;
    estimated_total: string;
    items: MaintenanceKitItemDetail[];
};

export type InvoiceListItem = {
    id: number;
    branch_id: number;
    branch_code: string;
    branch_name: string;
    origin: InvoiceOriginCode;
    full_number: string;
    series: string;
    document_type: DocumentSeriesTypeCode;
    status: InvoiceStatusCode;
    payment_status: InvoicePaymentStatusCode;
    electronic_status: InvoiceElectronicStatusCode;
    payment_condition: PaymentConditionCode;
    payment_term_name: string | null;
    due_date: string | null;
    credit_badge: string | null;
    is_overdue: boolean;
    days_overdue: number;
    client_id: number | null;
    client_document_type: SunatBuyerDocumentTypeCode;
    client_document_number: string;
    client_name: string;
    currency_symbol: string;
    total: string;
    paid_amount: string;
    returned_total: string;
    balance_due: string;
    internal_cost_total?: string;
    service_order_id: number | null;
    service_order_code: string | null;
    vehicle_plate: string | null;
    issuer_name: string;
    issued_at: string;
    pdf_a4_url: string;
    pdf_80mm_url: string;
    items_preview: Array<{
        id: number;
        code: string | null;
        description: string;
        quantity: string;
        sunat_unit_code: SunatUnitCodeValue;
        unit_price: string;
        line_total: string;
    }>;
    payments_preview: Array<{
        id: number;
        payment_code: string;
        payment_method: PaymentMethodCode;
        payment_status: PaymentStatusCode;
        reference_number: string;
        amount: string;
        allocated_at: string;
    }>;
    returns_count: number;
};

export type InvoiceItemDetail = {
    id: number;
    item_type: ServiceOrderItemTypeCode;
    code: string | null;
    description: string;
    sunat_unit_code: SunatUnitCodeValue;
    tax_affectation: TaxAffectationCode;
    quantity: string;
    returned_quantity: string;
    returnable_quantity: string;
    unit_price: string;
    unit_base: string;
    discount_percent: string;
    discount_amount: string;
    line_subtotal: string;
    line_tax: string;
    line_total: string;
    is_warranty_covered: boolean;
    employee_name: string | null;
    cost_price_snapshot?: string | null;
    internal_cost?: string;
};

export type InvoiceDetail = {
    id: number;
    branch_id: number;
    branch_code: string;
    branch_name: string;
    origin: InvoiceOriginCode;
    full_number: string;
    series: string;
    correlative: number;
    document_type: DocumentSeriesTypeCode;
    status: InvoiceStatusCode;
    payment_status: InvoicePaymentStatusCode;
    electronic_status: InvoiceElectronicStatusCode;
    payment_condition: PaymentConditionCode;
    payment_term_name: string | null;
    due_date: string | null;
    credit_badge: string | null;
    is_overdue: boolean;
    days_overdue: number;
    tax_regime_snapshot: TaxRegimeCode;
    discriminates_igv: boolean;
    currency_code: CurrencyCodeValue;
    currency_symbol: string;
    tax_rate_percent: string;
    client_id: number | null;
    client_document_type: SunatBuyerDocumentTypeCode;
    client_document_number: string;
    client_name: string;
    client_address: string;
    taxable_amount: string;
    exempt_amount: string;
    unaffected_amount: string;
    discount_total: string;
    subtotal: string;
    tax_amount: string;
    total: string;
    internal_cost_total?: string;
    paid_amount: string;
    returned_total: string;
    credit_applied_total: string;
    refunded_total: string;
    balance_due: string;
    issuer_name: string;
    issued_at: string;
    cancelled_at: string | null;
    cancellation_reason: string | null;
    notes: string;
    service_order: {
        id: number;
        order_code: string;
        vehicle_plate: string | null;
        vehicle_label: string;
    } | null;
    items: InvoiceItemDetail[];
    allocations: PaymentAllocationPreview[];
    returns: InvoiceReturnSummary[];
    pdf_a4_url: string;
    pdf_80mm_url: string;
    related_invoice?: {
        id: number;
        full_number: string;
        document_type: DocumentSeriesTypeCode;
        reason_code: string | null;
        reason_description: string | null;
    } | null;
    electronic_document?: ElectronicDocumentSummary | null;
    child_notes?: InvoiceChildNoteItem[];
    void_requests?: ElectronicVoidRequestItem[];
};
