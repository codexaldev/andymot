import type {
    DocumentSeriesTypeCode,
    SunatUnitCodeValue,
    TaxAffectationCode,
} from './catalog';
import type { CurrencyCodeValue, TaxRegimeCode } from './company';
import type {
    ServiceOrderItemTypeCode,
    ServiceOrderServiceTypeCode,
} from './service-order';
import type { DocumentTypeCode } from './workshop';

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
    full_number: string;
    document_type: DocumentSeriesTypeCode;
    status: InvoiceStatusCode;
    payment_status: InvoicePaymentStatusCode;
    electronic_status: InvoiceElectronicStatusCode;
    client_document_type: DocumentTypeCode;
    client_document_number: string;
    client_name: string;
    currency_symbol: string;
    total: string;
    paid_amount: string;
    balance_due: string;
    internal_cost_total?: string;
    service_order_id: number | null;
    service_order_code: string | null;
    vehicle_plate: string | null;
    issuer_name: string;
    issued_at: string;
    pdf_a4_url: string;
    pdf_80mm_url: string;
};

export type InvoiceItemDetail = {
    id: number;
    item_type: ServiceOrderItemTypeCode;
    code: string | null;
    description: string;
    sunat_unit_code: SunatUnitCodeValue;
    tax_affectation: TaxAffectationCode;
    quantity: string;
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
    full_number: string;
    series: string;
    correlative: number;
    document_type: DocumentSeriesTypeCode;
    status: InvoiceStatusCode;
    payment_status: InvoicePaymentStatusCode;
    electronic_status: InvoiceElectronicStatusCode;
    tax_regime_snapshot: TaxRegimeCode;
    discriminates_igv: boolean;
    currency_code: CurrencyCodeValue;
    currency_symbol: string;
    tax_rate_percent: string;
    client_document_type: DocumentTypeCode;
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
    pdf_a4_url: string;
    pdf_80mm_url: string;
};
