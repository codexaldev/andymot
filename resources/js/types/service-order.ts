import type {
    DocumentSeriesTypeCode,
    SunatUnitCodeValue,
    TaxAffectationCode,
} from './catalog';
import type {
    InvoiceElectronicStatusCode,
    InvoicePaymentStatusCode,
    InvoiceStatusCode,
    PaymentMethodCode,
    PaymentStatusCode,
} from './billing';
import type { PaymentConditionCode } from './inventory';
import type {
    DocumentTypeCode,
    FuelTypeCode,
    MechanicSpecialtyCode,
} from './workshop';

export type ServiceOrderItemTypeCode =
    | 'part_stock'
    | 'labor'
    | 'part_external'
    | 'client_supplied';

export type ServiceOrderItemApprovalStatusCode =
    | 'approved'
    | 'pending_approval'
    | 'rejected';

export type ServiceOrderStatusCode =
    | 'quote'
    | 'rejected'
    | 'received'
    | 'in_progress'
    | 'waiting_parts'
    | 'waiting_approval'
    | 'ready'
    | 'delivered'
    | 'withdrawn_unfinished'
    | 'cancelled';

export type ServiceOrderServiceTypeCode =
    | 'preventive'
    | 'corrective'
    | 'warranty'
    | 'insurance';

export type ServiceOrderPayerTypeCode =
    | 'client'
    | 'workshop_warranty'
    | 'brand_warranty'
    | 'insurance';

export type FuelLevelCode =
    | 'empty'
    | 'quarter'
    | 'half'
    | 'three_quarters'
    | 'full';

export type InspectionItemStatusCode =
    | 'ok'
    | 'damaged'
    | 'missing'
    | 'not_applicable';

export type InspectionChecklistKey =
    | 'spare_tire'
    | 'jack_and_wrench'
    | 'canopy_roof'
    | 'windshield'
    | 'wiper'
    | 'doors_curtains'
    | 'mirrors'
    | 'radio_speakers'
    | 'battery'
    | 'gas_tank_valve'
    | 'ownership_card_soat';

export type InspectionChecklistMap = Record<
    InspectionChecklistKey,
    InspectionItemStatusCode
>;

export type ExteriorConditionTagCode =
    | 'good_condition'
    | 'scratches'
    | 'dents'
    | 'broken_glass'
    | 'torn_canopy'
    | 'damaged_lights'
    | 'missing_trim'
    | 'rust_corrosion'
    | 'oil_leak';

export type MechanicOption = {
    id: number;
    full_name: string;
    specialty: MechanicSpecialtyCode;
};

export type QuickClientOption = {
    id: number;
    document_type: DocumentTypeCode;
    document_number: string;
    full_name: string;
    phone_whatsapp: string;
};

export type VehicleLookupItem = {
    id: number;
    plate: string | null;
    vin: string | null;
    engine_number: string | null;
    municipal_code: string | null;
    brand: string;
    model: string;
    color: string | null;
    fuel_type: FuelTypeCode;
    current_odometer_km: number;
    current_owner_id: number | null;
    current_owner_name: string | null;
    current_owner_document: string | null;
    current_owner_whatsapp: string | null;
};

export type ServiceOrderPatioItem = {
    id: number;
    branch_id: number;
    branch_code: string;
    branch_name: string;
    order_code: string;
    status: ServiceOrderStatusCode;
    service_type: ServiceOrderServiceTypeCode;
    payer_type: ServiceOrderPayerTypeCode;
    mileage: number;
    fuel_level: FuelLevelCode;
    gas_level: FuelLevelCode | null;
    reported_issue: string;
    lock_version: number;
    is_contingency: boolean;
    manual_ticket_number: string | null;
    received_at: string;
    recorded_at: string;
    estimated_delivery_at: string | null;
    client_name: string;
    client_document: string;
    client_whatsapp: string | null;
    driver_name: string | null;
    vehicle_id: number;
    vehicle_plate: string | null;
    vehicle_vin: string | null;
    vehicle_engine_number: string | null;
    vehicle_label: string;
    vehicle_color: string | null;
    lead_employee_id: number | null;
    lead_employee_name: string | null;
    photos_count: number;
    can_convert_to_received: boolean;
};

export type ServiceOrderPhotoItem = {
    id: number;
    url: string;
    caption: string;
    size_bytes: number;
    width: number;
    height: number;
    sort_order: number;
};

export type ServiceOrderStatusLogItem = {
    id: number;
    from_status: ServiceOrderStatusCode | null;
    to_status: ServiceOrderStatusCode;
    reason: string;
    changed_by_name: string;
    changed_at: string;
};

export type ServiceOrderInspectionDetail = {
    checklist: InspectionChecklistMap;
    exterior_condition_tags: ExteriorConditionTagCode[];
    exterior_notes: string;
    valuables_notes: string;
    inspector_name: string;
    inspected_at: string;
};

export type ServiceOrderItemDetail = {
    id: number;
    item_type: ServiceOrderItemTypeCode;
    approval_status: ServiceOrderItemApprovalStatusCode;
    product_id: number | null;
    product_sku: string | null;
    service_id: number | null;
    service_code: string | null;
    employee_id: number | null;
    employee_name: string | null;
    maintenance_kit_code: string | null;
    stock_reservation_id: number | null;
    reservation_status: string | null;
    description: string;
    sunat_unit_code: SunatUnitCodeValue;
    tax_affectation: TaxAffectationCode;
    quantity: string;
    unit_price: string;
    discount_percent: string;
    discount_amount: string;
    line_total: string;
    client_amount: string;
    is_warranty_covered: boolean;
    notes: string;
    cost_price_snapshot?: string | null;
    internal_cost?: string;
};

export type ServiceOrderItemsSummary = {
    approved_client_total: string;
    pending_client_total: string;
    warranty_covered_total: string;
    internal_cost_total?: string;
    has_pending_approval: boolean;
    approved_count: number;
    approved_billable_count: number;
};

export type ServiceOrderActiveInvoice = {
    id: number;
    full_number: string;
    document_type: DocumentSeriesTypeCode;
    status: InvoiceStatusCode;
    payment_status: InvoicePaymentStatusCode;
    electronic_status: InvoiceElectronicStatusCode;
    payment_condition: PaymentConditionCode;
    due_date: string | null;
    credit_badge: string | null;
    currency_symbol: string;
    total: string;
    paid_amount: string;
    balance_due: string;
    issued_at: string;
    show_url: string;
    pdf_a4_url: string;
    pdf_80mm_url: string;
};

export type ServiceOrderAdvancePaymentItem = {
    id: number;
    payment_code: string;
    payment_method: PaymentMethodCode;
    status: PaymentStatusCode;
    amount_pen: string;
    allocated_amount: string;
    unallocated_amount: string;
    reference_number: string;
    paid_at: string;
};

export type OrderCatalogProductOption = {
    id: number;
    sku: string;
    name: string;
    sunat_unit_code: SunatUnitCodeValue;
    tax_affectation: TaxAffectationCode;
    is_fractional: boolean;
    effective_price: string;
    available_stock: string;
    physical_stock: string;
};

export type OrderCatalogServiceOption = {
    id: number;
    code: string;
    name: string;
    tax_affectation: TaxAffectationCode;
    effective_price: string;
    estimated_minutes: number;
};

export type ServiceOrderDetail = {
    id: number;
    branch_id: number;
    branch_code: string;
    branch_name: string;
    order_code: string;
    status: ServiceOrderStatusCode;
    is_terminal: boolean;
    lock_version: number;
    service_type: ServiceOrderServiceTypeCode;
    payer_type: ServiceOrderPayerTypeCode;
    mileage: number;
    fuel_level: FuelLevelCode;
    gas_level: FuelLevelCode | null;
    driver_name: string;
    driver_phone: string;
    reported_issue: string;
    diagnosis_notes: string;
    cancellation_reason: string | null;
    is_contingency: boolean;
    manual_ticket_number: string | null;
    received_at: string;
    recorded_at: string;
    estimated_delivery_at: string | null;
    estimated_delivery_input: string;
    delivered_at: string | null;
    closed_at: string | null;
    creator_name: string;
    lead_employee_id: number | null;
    lead_employee_name: string | null;
    client: QuickClientOption;
    vehicle: {
        id: number;
        plate: string | null;
        vin: string | null;
        engine_number: string | null;
        municipal_code: string | null;
        brand: string;
        model: string;
        year: number | null;
        color: string | null;
        fuel_type: FuelTypeCode;
        current_odometer_km: number;
    };
    inspection: ServiceOrderInspectionDetail | null;
    photos: ServiceOrderPhotoItem[];
    status_logs: ServiceOrderStatusLogItem[];
    items: ServiceOrderItemDetail[];
    items_summary: ServiceOrderItemsSummary;
    active_invoice: ServiceOrderActiveInvoice | null;
    advance_payments: ServiceOrderAdvancePaymentItem[];
    active_advances_total: string;
};

export type VehicleTechnicalHistoryPartItem = {
    description: string;
    quantity: string;
    unit_code: string;
    item_type: ServiceOrderItemTypeCode;
};

export type VehicleTechnicalHistoryLaborItem = {
    description: string;
    mechanic_name: string | null;
};

export type VehicleTechnicalHistoryItem = {
    id: number;
    order_code: string;
    branch_code: string;
    branch_name: string;
    is_same_branch: boolean;
    can_open_order: boolean;
    received_at: string;
    mileage: number;
    service_type: ServiceOrderServiceTypeCode;
    status: ServiceOrderStatusCode;
    reported_issue: string;
    diagnosis_notes: string;
    mechanic_name: string | null;
    parts_summary: VehicleTechnicalHistoryPartItem[];
    labor_summary: VehicleTechnicalHistoryLaborItem[];
};
