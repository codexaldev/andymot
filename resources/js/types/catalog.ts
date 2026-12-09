export type ProductOriginCode = 'original' | 'alternative';

export type SunatProductUnitCode = 'NIU' | 'LTR' | 'KGM' | 'MTR';

export type SunatUnitCodeValue = SunatProductUnitCode | 'ZZ';

export type TaxAffectationCode = 'taxed' | 'exempt' | 'unaffected';

export type ServiceCategoryCode =
    | 'maintenance'
    | 'engine'
    | 'electrical'
    | 'bodywork'
    | 'brakes_suspension'
    | 'conversion_gas'
    | 'diagnostic'
    | 'general';

export type DocumentSeriesTypeCode =
    | 'internal_sale_note'
    | 'service_order'
    | 'quote'
    | 'factura'
    | 'boleta'
    | 'credit_note_factura'
    | 'credit_note_boleta'
    | 'debit_note_factura'
    | 'debit_note_boleta';

export type ProductCategoryItem = {
    id: number;
    name: string;
    slug: string;
    description: string;
    is_active: boolean;
    products_count: number;
};

/**
 * Product payload. Notice cost_price, margin_amount, and margin_percent are strictly
 * omitted by the backend whenever the authenticated user lacks `costs.view` (CA-04-01).
 */
export type ProductItem = {
    id: number;
    product_category_id: number | null;
    category_name: string | null;
    sku: string;
    barcode: string;
    bajaj_oem_code: string;
    name: string;
    description: string;
    origin: ProductOriginCode;
    compatible_models: string[];
    sunat_unit_code: SunatProductUnitCode;
    is_fractional: boolean;
    tax_affectation: TaxAffectationCode;
    base_sale_price: string;
    preferential_sale_price: string;
    vip_sale_price: string;
    branch_override_price: string | null;
    effective_sale_price: string;
    is_branch_price_overridden: boolean;
    minimum_stock: string;
    is_active: boolean;
    cost_price?: string;
    margin_amount?: string;
    margin_percent?: string | null;
};

export type ServiceItem = {
    id: number;
    code: string;
    name: string;
    category: ServiceCategoryCode;
    description: string;
    sunat_unit_code: 'ZZ';
    tax_affectation: TaxAffectationCode;
    base_price: string;
    branch_override_price: string | null;
    effective_price: string;
    is_branch_price_overridden: boolean;
    estimated_minutes: number;
    applies_detraction: boolean;
    is_active: boolean;
};

export type SupplierItem = {
    id: number;
    ruc: string;
    business_name: string;
    trade_name: string;
    contact_name: string;
    phone: string;
    email: string;
    address: string;
    notes: string;
    is_active: boolean;
};

export type DocumentSeriesItem = {
    id: number;
    branch_id: number;
    branch_name: string;
    branch_code: string;
    document_type: DocumentSeriesTypeCode;
    series: string;
    current_number: number;
    padding_length: number;
    next_number_preview: string;
    is_internal: boolean;
    is_electronic_sunat: boolean;
    blocked_by_nrus: boolean;
    is_default: boolean;
    is_active: boolean;
};
