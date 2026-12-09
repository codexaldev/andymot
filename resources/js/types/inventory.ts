import type { CurrencyCodeValue } from './company';
import type { SunatProductUnitCode, TaxAffectationCode } from './catalog';

export type StockMovementTypeCode =
    | 'opening_balance'
    | 'purchase_in'
    | 'direct_in'
    | 'direct_out'
    | 'reservation_commit_out'
    | 'warranty_out'
    | 'customer_return_in'
    | 'supplier_return_out'
    | 'adjustment_in'
    | 'adjustment_out'
    | 'transfer_in'
    | 'transfer_out';

export type PurchaseDocumentTypeCode =
    | 'factura'
    | 'boleta'
    | 'internal_receipt'
    | 'credit_note'
    | 'debit_note';

export type PaymentConditionCode = 'cash' | 'credit';

/**
 * Branch stock row. Notice average_cost and total_value are strictly omitted
 * by the backend whenever the actor lacks `costs.view` (R-RBAC-03).
 */
export type BranchStockItem = {
    id: number;
    branch_id: number;
    branch_code: string;
    branch_name: string;
    product_id: number;
    sku: string;
    product_name: string;
    category_name: string | null;
    base_sale_price: string;
    preferential_sale_price: string;
    vip_sale_price: string;
    sunat_unit_code: SunatProductUnitCode;
    is_fractional: boolean;
    physical_stock: string;
    reserved_stock: string;
    available_stock: string;
    min_stock: string;
    bin_location: string;
    is_low_stock: boolean;
    average_cost?: string;
    total_value?: string;
};

export type InventoryClosureItem = {
    id: number;
    branch_code: string;
    branch_name: string;
    year: number;
    month: number;
    closed_through_date: string;
    closed_by_name: string;
    closed_at: string;
    notes: string;
};

/**
 * Immutable Kardex row. Cost columns are strictly omitted when actor lacks `costs.view`.
 */
export type StockMovementItem = {
    id: number;
    branch_code: string;
    branch_name: string;
    product_id: number;
    sku: string;
    product_name: string;
    sunat_unit_code: SunatProductUnitCode;
    movement_type: StockMovementTypeCode;
    direction: 'in' | 'out';
    quantity: string;
    stock_before: string;
    stock_after: string;
    movement_date: string;
    document_date: string;
    reference_type: string | null;
    reference_id: number | null;
    user_name: string;
    notes: string;
    unit_cost?: string;
    total_cost?: string;
    avg_cost_before?: string;
    avg_cost_after?: string;
};

export type InventoryProductOption = {
    id: number;
    sku: string;
    name: string;
    sunat_unit_code?: SunatProductUnitCode;
    is_fractional?: boolean;
    tax_affectation?: TaxAffectationCode;
    cost_price?: string;
};

export type PurchaseItemDetail = {
    id: number;
    product_id: number;
    sku: string;
    product_name: string;
    sunat_unit_code: SunatProductUnitCode;
    quantity: string;
    unit_cost: string;
    unit_cost_pen: string;
    tax_affectation: TaxAffectationCode;
    line_subtotal: string;
    line_tax: string;
    line_total: string;
};

export type PurchaseItemRecord = {
    id: number;
    branch_code: string;
    branch_name: string;
    supplier_id: number;
    supplier_ruc: string;
    supplier_name: string;
    document_type: PurchaseDocumentTypeCode;
    document_series: string;
    document_number: string;
    full_document_number: string;
    currency_code: CurrencyCodeValue;
    exchange_rate: string;
    issued_at: string;
    received_at: string;
    payment_condition: PaymentConditionCode;
    due_date: string | null;
    is_tax_credit_eligible: boolean;
    subtotal: string;
    tax_amount: string;
    total: string;
    total_pen: string;
    user_name: string;
    notes: string;
    items: PurchaseItemDetail[];
};

export type SupplierOption = {
    id: number;
    ruc: string;
    business_name: string;
};

export type PurchasePriceHistoryEntry = {
    id: number;
    branch_code: string;
    issued_at: string;
    supplier_name: string;
    document: string;
    currency_code: CurrencyCodeValue;
    exchange_rate: string;
    quantity: string;
    unit_cost: string;
    unit_cost_pen: string;
};

export type PurchasePriceHistoryResponse = {
    product: {
        id: number;
        sku: string;
        name: string;
    };
    data: PurchasePriceHistoryEntry[];
};
