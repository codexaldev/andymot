export type DocumentTypeCode = 'dni' | 'ruc' | 'ce' | 'passport';

export type MechanicSpecialtyCode =
    | 'engine'
    | 'electrical'
    | 'bodywork'
    | 'general';

export type CommissionTypeCode =
    | 'percentage_labor'
    | 'fixed_per_service'
    | 'none';

export type FuelTypeCode = 'gasoline' | 'lpg' | 'cng' | 'dual_lpg' | 'dual_cng';

export type AvailableUserOption = {
    id: number;
    name: string;
    email: string;
};

export type EmployeeItem = {
    id: number;
    branch_id: number;
    branch_name: string;
    user_id: number | null;
    user_name: string | null;
    user_email: string | null;
    document_type: DocumentTypeCode;
    document_number: string;
    full_name: string;
    phone: string;
    specialty: MechanicSpecialtyCode;
    commission_type: CommissionTypeCode | null;
    commission_value: string | null;
    is_active: boolean;
};

export type ClientItem = {
    id: number;
    document_type: DocumentTypeCode;
    document_number: string;
    full_name: string;
    phone_whatsapp: string;
    address: string;
    email: string;
    notes: string;
    whatsapp_operational_consent: boolean;
    whatsapp_marketing_consent: boolean;
    consent_recorded_at: string | null;
    is_active: boolean;
    is_anonymized: boolean;
    anonymized_at: string | null;
    owned_vehicles_count: number;
};

export type ClientOption = {
    id: number;
    document_type: DocumentTypeCode;
    document_number: string;
    full_name: string;
};

export type DocumentLookupResponse = {
    found: boolean;
    source: string;
    full_name: string | null;
    address: string | null;
    status: string | null;
    message: string | null;
};

export type VehicleItem = {
    id: number;
    plate: string | null;
    vin: string | null;
    engine_number: string | null;
    municipal_code: string | null;
    brand: string;
    model: string;
    year: number | null;
    color: string | null;
    engine_displacement_cc: number | null;
    fuel_type: FuelTypeCode;
    current_odometer_km: number;
    current_owner_id: number | null;
    current_owner_name: string | null;
    current_owner_document: string | null;
    current_owner_whatsapp?: string | null;
    notes: string;
    is_active: boolean;
};

export type VehicleOwnershipItem = {
    id: number;
    client_id: number;
    client_name: string;
    client_document: string;
    client_anonymized: boolean;
    started_at: string;
    ended_at: string | null;
    is_current: boolean;
    notes: string;
};
