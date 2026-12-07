import type {
    BranchContextModeCode,
    CommissionTypeCode,
    CurrencyCodeValue,
    DocumentTypeCode,
    FuelTypeCode,
    MechanicSpecialtyCode,
    TaxRegimeCode,
    UserRoleCode,
    WhatsappTemplateKey,
} from '@/types';

export const TAX_REGIME_LABELS: Record<TaxRegimeCode, string> = {
    NRUS: 'Nuevo RUS (NRUS)',
    RER: 'Régimen Especial de Renta (RER)',
    RMT: 'Régimen MYPE Tributario (RMT)',
    GENERAL: 'Régimen General',
};

export const TAX_REGIME_DESCRIPTIONS: Record<TaxRegimeCode, string> = {
    NRUS: 'Bloquea la emisión de Facturas y no discrimina IGV. Solo emite boletas o notas de venta.',
    RER: 'Permite emitir Boletas y Facturas con IGV discriminado.',
    RMT: 'Régimen para micro y pequeñas empresas; permite Boletas, Facturas y control de IGV referencial.',
    GENERAL:
        'Régimen sin límite de ingresos; permite todos los comprobantes SUNAT e IGV discriminado.',
};

export const CURRENCY_LABELS: Record<CurrencyCodeValue, string> = {
    PEN: 'Sol Peruano (PEN — S/)',
    USD: 'Dólar Estadounidense (USD — $)',
};

export const CURRENCY_SYMBOLS: Record<CurrencyCodeValue, string> = {
    PEN: 'S/',
    USD: '$',
};

export const WHATSAPP_TEMPLATE_LABELS: Record<WhatsappTemplateKey, string> = {
    order_received: 'Recepción de orden de servicio',
    quote_ready: 'Presupuesto listo para aprobación',
    order_ready: 'Unidad lista para entrega',
    payment_receipt: 'Constancia de pago recibido',
};

export const ACTIVE_STATUS_LABELS: Record<'active' | 'inactive', string> = {
    active: 'Activo',
    inactive: 'Inactivo',
};

export const USER_ROLE_LABELS: Record<UserRoleCode, string> = {
    general_admin: 'Administrador General',
    branch_manager: 'Jefe de Sucursal',
    operator: 'Operador',
    accountant: 'Contador',
};

export const USER_ROLE_DESCRIPTIONS: Record<UserRoleCode, string> = {
    general_admin:
        'Acceso total de administración global, sucursales, auditoría y vista global de solo lectura.',
    branch_manager:
        'Administra su sucursal asignada y solo puede gestionar operadores y contadores de su propia sede.',
    operator:
        'Opera recepción y atención en su sucursal; sin acceso a costos de compra ni márgenes.',
    accountant:
        'Acceso fiscal y tributario de solo lectura (global si no tiene sucursal asignada, o restringido a su sede).',
};

export const BRANCH_CONTEXT_MODE_LABELS: Record<BranchContextModeCode, string> =
    {
        branch: 'Sucursal activa',
        global_operational: 'Vista Global Operativa (Solo lectura)',
        global_fiscal: 'Vista Fiscal Global (Solo lectura)',
    };

export const DOCUMENT_TYPE_LABELS: Record<DocumentTypeCode, string> = {
    dni: 'DNI',
    ruc: 'RUC',
    ce: 'Carné de extranjería (CE)',
    passport: 'Pasaporte',
};

export const MECHANIC_SPECIALTY_LABELS: Record<MechanicSpecialtyCode, string> =
    {
        engine: 'Motor y transmisión',
        electrical: 'Sistema eléctrico',
        bodywork: 'Carrocería y chasis',
        general: 'Mecánica general',
    };

export const COMMISSION_TYPE_LABELS: Record<CommissionTypeCode, string> = {
    percentage_labor: 'Porcentaje sobre mano de obra (%)',
    fixed_per_service: 'Monto fijo por servicio',
    none: 'Sin comisión',
};

export const FUEL_TYPE_LABELS: Record<FuelTypeCode, string> = {
    gasoline: 'Gasolina',
    lpg: 'GLP',
    cng: 'GNV',
    dual_lpg: 'Dual Gasolina / GLP',
    dual_cng: 'Dual Gasolina / GNV',
};

export const BAJAJ_MODEL_SUGGESTIONS: readonly string[] = [
    'Torito RE 4T',
    'Torito RE 2T',
    'Torito Crom',
    'Maxima Z',
    'Maxima C',
];

export const AUDIT_LOG_CATEGORY_LABELS: Record<string, string> = {
    auth: 'Autenticación',
    security: 'Seguridad / 2FA',
    rbac: 'Roles y permisos',
    users: 'Usuarios',
    branches: 'Sucursales',
    company: 'Empresa',
    tax_rates: 'Tasas tributarias',
    employees: 'Empleados y mecánicos',
    clients: 'Clientes',
    vehicles: 'Mototaxis Bajaj',
    default: 'General',
};

export const AUDIT_EVENT_LABELS: Record<string, string> = {
    created: 'Registro creado',
    updated: 'Registro actualizado',
    deleted: 'Registro eliminado',
    login_succeeded: 'Inicio de sesión exitoso',
    login_failed: 'Intento de acceso fallido',
    logout: 'Cierre de sesión',
    role_assigned: 'Rol asignado',
    role_changed: 'Rol modificado',
    user_activated: 'Usuario activado',
    user_deactivated: 'Usuario desactivado',
    password_changed: 'Contraseña actualizada',
    sessions_revoked: 'Sesiones revocadas',
    two_factor_enabled: '2FA iniciado',
    two_factor_confirmed: '2FA confirmado',
    two_factor_disabled: '2FA desactivado',
    two_factor_reset_cli: 'Rescate 2FA vía CLI',
    client_anonymized: 'PII de cliente anonimizado',
    owner_transferred: 'Cambio de propietario',
};

export function getLabel<K extends string>(
    dictionary: Record<K, string>,
    key: K,
): string {
    return dictionary[key];
}

export function getAuditCategoryLabel(category: string): string {
    return AUDIT_LOG_CATEGORY_LABELS[category] ?? category;
}

export function getAuditEventLabel(event: string): string {
    return AUDIT_EVENT_LABELS[event] ?? event;
}
