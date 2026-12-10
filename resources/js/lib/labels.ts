import type {
    BranchContextModeCode,
    BoletaDispatchModeCode,
    CashMovementTypeCode,
    CashRegisterStatusCode,
    CommissionTypeCode,
    CsvImportEntityCode,
    CurrencyCodeValue,
    DocumentSeriesTypeCode,
    DocumentTypeCode,
    ElectronicEnvironmentCode,
    ElectronicProviderCode,
    ElectronicVoidTypeCode,
    ExteriorConditionTagCode,
    FuelLevelCode,
    FuelTypeCode,
    InspectionChecklistKey,
    InspectionItemStatusCode,
    InvoiceElectronicStatusCode,
    InvoiceOriginCode,
    InvoicePaymentStatusCode,
    InvoiceStatusCode,
    MechanicSpecialtyCode,
    PaymentConditionCode,
    PaymentDirectionCode,
    PaymentMethodCode,
    PaymentStatusCode,
    PaymentTargetTypeCode,
    ProductOriginCode,
    PurchaseDocumentTypeCode,
    ServiceCategoryCode,
    ServiceOrderItemApprovalStatusCode,
    ServiceOrderItemTypeCode,
    ServiceOrderPayerTypeCode,
    ServiceOrderServiceTypeCode,
    ServiceOrderStatusCode,
    StockMovementTypeCode,
    SunatUnitCodeValue,
    TaxAffectationCode,
    TaxRegimeCode,
    UserRoleCode,
    WhatsappTemplateKey,
    YapeAccountProviderCode,
} from '@/types';

export const TAX_REGIME_LABELS: Record<TaxRegimeCode, string> = {
    NRUS: 'Nuevo RUS (NRUS)',
    RER: 'Régimen Especial de Renta (RER)',
    RMT: 'Régimen MYPE Tributario (RMT)',
    GENERAL: 'Régimen General',
};

export const TAX_REGIME_DESCRIPTIONS: Record<TaxRegimeCode, string> = {
    NRUS: 'Nuevo RUS: permite emitir boletas y notas de venta con totales finales directos.',
    RER: 'Régimen Especial de Renta: permite emitir boletas y facturas con totales finales directos.',
    RMT: 'Régimen MYPE Tributario: permite emitir boletas y facturas con totales finales directos.',
    GENERAL:
        'Régimen General: permite emitir todos los comprobantes con totales finales directos.',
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

export const PRICE_TIER_LABELS: Record<
    'normal' | 'preferential' | 'vip',
    string
> = {
    normal: 'Normal',
    preferential: 'Preferencial',
    vip: 'VIP',
};

export const USER_ROLE_LABELS: Record<UserRoleCode, string> = {
    general_admin: 'Administrador',
    seller: 'Vendedor',
    mechanic: 'Mecánico',
    cashier: 'Caja',
    accountant: 'Contabilidad',
    branch_manager: 'Jefe de Sucursal',
    operator: 'Operador',
};

export const USER_ROLE_DESCRIPTIONS: Record<UserRoleCode, string> = {
    general_admin:
        'Acceso administrativo total (sucursales, usuarios, configuración, inventario, auditoría y vista Todo). No recepciona vehículos.',
    seller: 'Emite boletas y recibos de venta en POS que quedan pendientes de cobro para Caja. No registra pagos ni opera caja chica.',
    mechanic:
        'Único rol autorizado para recepcionar vehículos y actualizar órdenes de servicio en patio.',
    cashier:
        'Cobra las boletas/recibos pendientes emitidos por el Vendedor, gestiona caja chica e imprime comprobantes pagados.',
    accountant:
        'Acceso estrictamente de solo lectura a comprobantes, reportes de ventas y vista fiscal.',
    branch_manager:
        'Administra su sucursal asignada y solo puede gestionar personal de su propia sede.',
    operator:
        'Opera atención en su sucursal sin acceso a costos de compra ni márgenes.',
};

export const BRANCH_CONTEXT_MODE_LABELS: Record<BranchContextModeCode, string> =
    {
        all: 'Todo',
        branch: 'Sucursal activa',
    };

export const DOCUMENT_TYPE_LABELS: Record<DocumentTypeCode, string> = {
    dni: 'DNI',
    ruc: 'RUC',
    ce: 'Carné de extranjería (CE)',
    passport: 'Pasaporte',
};

export const BUYER_DOCUMENT_TYPE_LABELS: Record<
    DocumentTypeCode | 'none',
    string
> = {
    ...DOCUMENT_TYPE_LABELS,
    none: 'Sin documento (Genérico SUNAT)',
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

export const PRODUCT_ORIGIN_LABELS: Record<ProductOriginCode, string> = {
    original: 'Original Bajaj',
    alternative: 'Alternativo',
};

export const SUNAT_UNIT_LABELS: Record<SunatUnitCodeValue, string> = {
    NIU: 'NIU — Unidad (bienes)',
    LTR: 'LTR — Litro',
    KGM: 'KGM — Kilogramo',
    MTR: 'MTR — Metro',
    ZZ: 'ZZ — Unidad (servicios)',
};

export const TAX_AFFECTATION_LABELS: Record<TaxAffectationCode, string> = {
    taxed: 'Estándar',
    exempt: 'Exonerado',
    unaffected: 'Inafecto',
};

export const SERVICE_CATEGORY_LABELS: Record<ServiceCategoryCode, string> = {
    maintenance: 'Mantenimiento preventivo',
    engine: 'Motor y transmisión',
    electrical: 'Sistema eléctrico',
    bodywork: 'Carrocería y chasis',
    brakes_suspension: 'Frenos y suspensión',
    conversion_gas: 'Sistema GLP / GNV',
    diagnostic: 'Diagnóstico técnico',
    general: 'Servicio general',
};

export const DOCUMENT_SERIES_TYPE_LABELS: Record<
    DocumentSeriesTypeCode,
    string
> = {
    internal_sale_note: 'Nota de venta interna (NV)',
    service_order: 'Orden de servicio (OS)',
    quote: 'Presupuesto / Cotización (COT)',
    factura: 'Factura electrónica SUNAT (F)',
    boleta: 'Boleta de venta electrónica SUNAT (B)',
    credit_note_factura: 'Nota de crédito de Factura (FC)',
    credit_note_boleta: 'Nota de crédito de Boleta (BC)',
    debit_note_factura: 'Nota de débito de Factura (FD)',
    debit_note_boleta: 'Nota de débito de Boleta (BD)',
};

export const DOCUMENT_SERIES_HINTS: Record<DocumentSeriesTypeCode, string> = {
    internal_sale_note: 'Ej.: NV01, NV02',
    service_order: 'Ej.: OS01, OS02',
    quote: 'Ej.: COT01, COT02',
    factura: 'Ej.: F001, F002 (no usar FC ni FD)',
    boleta: 'Ej.: B001, B002 (no usar BC ni BD)',
    credit_note_factura: 'Ej.: FC01, FC02',
    credit_note_boleta: 'Ej.: BC01, BC02',
    debit_note_factura: 'Ej.: FD01, FD02',
    debit_note_boleta: 'Ej.: BD01, BD02',
};

export const STOCK_MOVEMENT_TYPE_LABELS: Record<StockMovementTypeCode, string> =
    {
        opening_balance: 'Saldo inicial (Importación)',
        purchase_in: 'Compra (Ingreso)',
        direct_in: 'Ingreso directo',
        direct_out: 'Salida directa',
        reservation_commit_out: 'Liquidación de reserva (Salida)',
        warranty_out: 'Salida por garantía / seguro',
        customer_return_in: 'Devolución de cliente',
        supplier_return_out: 'Devolución a proveedor',
        adjustment_in: 'Ajuste manual (+)',
        adjustment_out: 'Ajuste manual (−)',
        transfer_in: 'Traslado entre sedes (Ingreso)',
        transfer_out: 'Traslado entre sedes (Salida)',
    };

export const PURCHASE_DOCUMENT_TYPE_LABELS: Record<
    PurchaseDocumentTypeCode,
    string
> = {
    factura: 'Factura',
    boleta: 'Boleta de venta',
    internal_receipt: 'Comprobante interno / Recibo',
    credit_note: 'Nota de crédito',
    debit_note: 'Nota de débito',
};

export const PAYMENT_CONDITION_LABELS: Record<PaymentConditionCode, string> = {
    cash: 'Contado',
    credit: 'Crédito',
};

export const SERVICE_ORDER_STATUS_LABELS: Record<
    ServiceOrderStatusCode,
    string
> = {
    quote: 'Presupuesto',
    rejected: 'Rechazado',
    received: 'Recibido',
    in_progress: 'En reparación',
    waiting_parts: 'Esperando repuestos',
    waiting_approval: 'Esperando aprobación',
    ready: 'Listo para entrega',
    delivered: 'Entregado',
    withdrawn_unfinished: 'Retirado sin terminar',
    cancelled: 'Anulado',
};

export const SERVICE_ORDER_TRANSITION_ACTION_LABELS: Record<
    ServiceOrderStatusCode,
    string
> = {
    quote: 'Volver a presupuesto',
    rejected: 'Rechazar presupuesto',
    received: 'Recibir en taller (1 clic)',
    in_progress: 'Iniciar / retomar reparación',
    waiting_parts: 'Marcar esperando repuestos',
    waiting_approval: 'Marcar esperando aprobación',
    ready: 'Marcar listo para entrega',
    delivered: 'Registrar entrega',
    withdrawn_unfinished: 'Retirar sin terminar',
    cancelled: 'Anular orden',
};

export const SERVICE_ORDER_SERVICE_TYPE_LABELS: Record<
    ServiceOrderServiceTypeCode,
    string
> = {
    preventive: 'Mantenimiento preventivo',
    corrective: 'Reparación correctiva',
    warranty: 'Garantía',
    insurance: 'Seguro / Siniestro',
};

export const SERVICE_ORDER_PAYER_TYPE_LABELS: Record<
    ServiceOrderPayerTypeCode,
    string
> = {
    client: 'Cliente',
    workshop_warranty: 'Garantía de taller',
    brand_warranty: 'Garantía de marca Bajaj',
    insurance: 'Aseguradora',
};

export const FUEL_LEVEL_LABELS: Record<FuelLevelCode, string> = {
    empty: 'Vacío (E)',
    quarter: '1/4',
    half: '1/2',
    three_quarters: '3/4',
    full: 'Lleno (F)',
};

export const INSPECTION_CHECKLIST_LABELS: Record<
    InspectionChecklistKey,
    string
> = {
    spare_tire: 'Llanta de repuesto',
    jack_and_wrench: 'Gata y llave de ruedas',
    canopy_roof: 'Techo / toldo de cabina',
    windshield: 'Parabrisas',
    wiper: 'Limpiaparabrisas',
    doors_curtains: 'Puertas y cortinas laterales',
    mirrors: 'Espejos retrovisores',
    radio_speakers: 'Radio y parlantes',
    battery: 'Batería',
    gas_tank_valve: 'Tanque y válvula GLP / GNV',
    ownership_card_soat: 'Tarjeta de propiedad y SOAT',
};

export const INSPECTION_ITEM_STATUS_LABELS: Record<
    InspectionItemStatusCode,
    string
> = {
    ok: 'OK',
    damaged: 'Dañado',
    missing: 'Falta',
    not_applicable: 'N/A',
};

export const EXTERIOR_CONDITION_TAG_LABELS: Record<
    ExteriorConditionTagCode,
    string
> = {
    good_condition: 'Sin daños visibles',
    scratches: 'Rayones',
    dents: 'Abolladuras',
    broken_glass: 'Parabrisas / luna rajada',
    torn_canopy: 'Toldo / carpa rasgada',
    damaged_lights: 'Faros / micas rotas',
    missing_trim: 'Molduras faltantes',
    rust_corrosion: 'Óxido / corrosión',
    oil_leak: 'Fuga de aceite visible',
};

export const COMMON_BAJAJ_ISSUE_PRESETS: readonly string[] = [
    'Mantenimiento preventivo 5,000 km',
    'Regulación o cambio de embrague',
    'Revisión de frenos 3 ruedas',
    'No enciende / falla eléctrica',
    'Afinamiento de sistema GLP / GNV',
    'Ruido en motor / transmisión',
];

export const SERVICE_ORDER_ITEM_TYPE_LABELS: Record<
    ServiceOrderItemTypeCode,
    string
> = {
    part_stock: 'Repuesto de almacén',
    labor: 'Mano de obra',
    part_external: 'Repuesto externo',
    client_supplied: 'Repuesto traído por cliente',
};

export const SERVICE_ORDER_ITEM_APPROVAL_LABELS: Record<
    ServiceOrderItemApprovalStatusCode,
    string
> = {
    approved: 'Aprobado',
    pending_approval: 'Pendiente de aprobación',
    rejected: 'Rechazado',
};

export const INVOICE_STATUS_LABELS: Record<InvoiceStatusCode, string> = {
    draft: 'Borrador',
    issued: 'Emitido',
    cancelled: 'Anulado',
};

export const INVOICE_PAYMENT_STATUS_LABELS: Record<
    InvoicePaymentStatusCode,
    string
> = {
    unpaid: 'Pendiente de pago',
    partial: 'Pago parcial',
    paid: 'Pagado',
};

export const INVOICE_ELECTRONIC_STATUS_LABELS: Record<
    InvoiceElectronicStatusCode,
    string
> = {
    not_applicable: 'No aplica (Interno)',
    pending: 'Pendiente SUNAT',
    accepted: 'Aceptado SUNAT',
    rejected: 'Rechazado SUNAT',
    voided: 'Comunicado de baja',
};

export const INVOICE_ORIGIN_LABELS: Record<InvoiceOriginCode, string> = {
    workshop: 'Taller',
    pos: 'POS Mostrador',
};

export const PAYMENT_METHOD_LABELS: Record<PaymentMethodCode, string> = {
    cash: 'Efectivo',
    yape: 'Yape',
    plin: 'Plin',
    bank_transfer: 'Transferencia bancaria',
    card: 'Tarjeta (POS)',
};

export const PAYMENT_DIRECTION_LABELS: Record<PaymentDirectionCode, string> = {
    in: 'Ingreso',
    out: 'Egreso',
};

export const PAYMENT_TARGET_TYPE_LABELS: Record<PaymentTargetTypeCode, string> =
    {
        customer_receipt: 'Cobro / Adelanto cliente',
        supplier_payment: 'Abono a proveedor (CxP)',
        customer_refund: 'Reembolso por devolución',
    };

export const PAYMENT_STATUS_LABELS: Record<PaymentStatusCode, string> = {
    active: 'Vigente',
    voided: 'Anulado',
};

export const YAPE_PROVIDER_LABELS: Record<YapeAccountProviderCode, string> = {
    yape: 'Yape',
    plin: 'Plin',
};

export const CASH_REGISTER_STATUS_LABELS: Record<
    CashRegisterStatusCode,
    string
> = {
    open: 'Abierta',
    closed: 'Cerrada',
};

export const CASH_MOVEMENT_TYPE_LABELS: Record<CashMovementTypeCode, string> = {
    customer_cash_in: 'Cobro en efectivo (Automático)',
    supplier_cash_out: 'Abono a proveedor (Automático)',
    customer_refund_out: 'Reembolso por devolución (Automático)',
    payment_void_reversal: 'Reversión por anulación de pago',
    manual_in: 'Ingreso manual',
    manual_out: 'Egreso manual',
};

export const CSV_IMPORT_ENTITY_LABELS: Record<CsvImportEntityCode, string> = {
    clients: 'Clientes',
    vehicles: 'Mototaxis Bajaj',
    products: 'Repuestos (con stock inicial)',
};

export const ELECTRONIC_PROVIDER_LABELS: Record<
    ElectronicProviderCode,
    string
> = {
    fake: 'Simulador interno (Pruebas / Sandbox)',
    pse_http: 'PSE / OSE externo vía HTTP JSON',
    greenter: 'Greenter PHP directo (requiere ext-soap)',
};

export const ELECTRONIC_ENVIRONMENT_LABELS: Record<
    ElectronicEnvironmentCode,
    string
> = {
    beta: 'Beta / Homologación SUNAT',
    production: 'Producción SUNAT',
};

export const BOLETA_DISPATCH_MODE_LABELS: Record<
    BoletaDispatchModeCode,
    string
> = {
    individual: 'Envío individual por comprobante',
    daily_summary: 'Resumen Diario de Boletas (RC)',
};

export const ELECTRONIC_VOID_TYPE_LABELS: Record<
    ElectronicVoidTypeCode,
    string
> = {
    communication_void_factura: 'Comunicación de Baja (RA — Facturas)',
    daily_summary_void_boleta: 'Resumen Diario de Bajas (RC — Boletas)',
};

export const SUNAT_CREDIT_NOTE_REASONS: ReadonlyArray<{
    code: string;
    label: string;
}> = [
    { code: '01', label: '01 — Anulación de la operación' },
    { code: '02', label: '02 — Anulación por error en el RUC' },
    { code: '03', label: '03 — Corrección por error en la descripción' },
    { code: '04', label: '04 — Descuento global' },
    { code: '05', label: '05 — Descuento por ítem' },
    { code: '06', label: '06 — Devolución total' },
    { code: '07', label: '07 — Devolución por ítem' },
    { code: '09', label: '09 — Disminución en el valor' },
    { code: '10', label: '10 — Otros conceptos' },
];

export const SUNAT_DEBIT_NOTE_REASONS: ReadonlyArray<{
    code: string;
    label: string;
}> = [
    { code: '01', label: '01 — Intereses por mora' },
    { code: '02', label: '02 — Aumento en el valor' },
    { code: '03', label: '03 — Penalidades / otros conceptos' },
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
    catalog: 'Catálogo y precios',
    suppliers: 'Proveedores',
    document_series: 'Series documentales',
    inventory: 'Inventario y Kardex',
    purchases: 'Compras',
    service_orders: 'Órdenes de servicio (Taller)',
    invoices: 'Comprobantes y liquidaciones',
    pos: 'Venta',
    payments: 'Pagos e imputaciones',
    payment_catalogs: 'Catálogos de medios de pago',
    returns: 'Devoluciones internas',
    cash_registers: 'Caja chica',
    imports: 'Importador CSV',
    backups: 'Respaldos y continuidad',
    electronic_invoicing: 'Facturación electrónica SUNAT',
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
    branch_product_price_updated: 'Precio por sucursal actualizado (producto)',
    branch_product_price_removed:
        'Sobrescritura de precio eliminada (producto)',
    branch_service_price_updated: 'Precio por sucursal actualizado (servicio)',
    branch_service_price_removed:
        'Sobrescritura de precio eliminada (servicio)',
    correlative_assigned: 'Correlativo documental asignado',
    document_number_blocked_nrus: 'Emisión de Factura bloqueada (NRUS)',
    reservation_released: 'Reserva de stock liberada',
    supplier_return_recorded: 'Devolución a proveedor registrada',
    manual_stock_adjusted: 'Ajuste manual de inventario',
    branch_stock_settings_updated: 'Stock mínimo / ubicación actualizado',
    inventory_month_closed: 'Cierre mensual de inventario',
    purchase_posted: 'Compra registrada en inventario',
    service_order_created: 'Orden de servicio registrada',
    service_order_updated: 'Orden de servicio actualizada',
    service_order_inspection_updated: 'Inspección 3 ruedas actualizada',
    service_order_status_changed: 'Cambio de estado de orden de servicio',
    service_order_contingency_recorded:
        'Orden en contingencia offline auditada',
    service_order_photos_uploaded: 'Fotos de inspección re-codificadas',
    service_order_photo_deleted: 'Foto de inspección eliminada',
    maintenance_kit_created: 'Kit de mantenimiento creado',
    maintenance_kit_updated: 'Kit de mantenimiento actualizado',
    maintenance_kit_applied: 'Kit de mantenimiento cargado en orden',
    service_order_item_added: 'Ítem agregado a orden de servicio',
    service_order_item_updated: 'Ítem de orden de servicio actualizado',
    service_order_item_approval_changed: 'Aprobación de ítem actualizada',
    service_order_item_removed: 'Ítem eliminado de orden de servicio',
    service_order_discount_applied: 'Descuento autorizado aplicado',
    service_order_discount_rejected: 'Descuento fuera de tope rechazado',
    invoice_issued: 'Comprobante emitido por liquidación',
    bank_created: 'Cuenta bancaria registrada',
    bank_updated: 'Cuenta bancaria actualizada',
    yape_account_created: 'Cuenta Yape/Plin registrada',
    yape_account_updated: 'Cuenta Yape/Plin actualizada',
    payment_term_created: 'Condición de pago registrada',
    payment_term_updated: 'Condición de pago actualizada',
    pos_sale_created: 'Venta POS emitida',
    pos_quote_created: 'Cotización POS emitida',
    pos_discount_rejected: 'Descuento POS fuera de tope rechazado',
    service_order_advance_recorded: 'Adelanto de orden registrado',
    customer_payment_recorded: 'Cobro a cliente registrado',
    supplier_payment_recorded: 'Abono a proveedor registrado',
    payment_allocated: 'Pago imputado a comprobantes',
    payment_voided: 'Pago anulado con motivo',
    invoice_return_recorded: 'Devolución interna de cliente registrada',
    cash_register_opened: 'Caja chica abierta',
    cash_manual_in_recorded: 'Ingreso manual en caja registrado',
    cash_manual_out_recorded: 'Egreso manual en caja registrado',
    cash_register_closed: 'Caja chica cerrada (cuadrada)',
    cash_register_closed_with_discrepancy:
        'Caja chica cerrada con descuadre auditado',
    csv_import_committed: 'Importación masiva CSV confirmada',
    backup_completed: 'Respaldo completo generado',
    backup_failed: 'Error en respaldo completo',
    backups_cleaned: 'Limpieza de respaldos antiguos ejecutada',
    electronic_settings_updated:
        'Configuración de facturación electrónica actualizada',
    electronic_connection_tested: 'Prueba de conexión SUNAT / PSE ejecutada',
    electronic_document_accepted: 'Comprobante electrónico aceptado por SUNAT',
    electronic_document_rejected: 'Comprobante electrónico rechazado por SUNAT',
    electronic_document_transient_retry:
        'Comprobante electrónico encolado para reintento',
    electronic_credit_note_issued: 'Nota de Crédito electrónica emitida',
    electronic_debit_note_issued: 'Nota de Débito electrónica emitida',
    electronic_void_requested: 'Solicitud de baja SUNAT registrada',
    electronic_invoice_voided: 'Comprobante electrónico dado de baja en SUNAT',
    mechanic_commission_reversed:
        'Comisión de mecánico reversada (asiento negativo)',
    pdf_share_link_created: 'Enlace temporal firmado PDF generado',
    pdf_share_link_downloaded: 'Descarga pública de PDF por enlace temporal',
    pdf_share_link_revoked: 'Enlace temporal firmado PDF revocado',
    service_reminder_created: 'Recordatorio de mantenimiento programado',
    service_reminder_sent: 'Recordatorio enviado por WhatsApp',
    service_reminder_returned:
        'Vehículo retornó al taller (recordatorio cumplido)',
};

export const ALERT_CATEGORY_LABELS: Record<string, string> = {
    low_stock: 'Stock crítico / bajo',
    electronic_issue: 'SUNAT pendiente o rechazado',
    overdue_credit: 'Crédito vencido',
    stale_stock_order: 'Orden reteniendo stock',
    overdue_reminder: 'Recordatorio vencido',
    cash_discrepancy: 'Descuadre de caja',
    certificate_expiry: 'Certificado digital SUNAT',
};

export const ALERT_SEVERITY_LABELS: Record<string, string> = {
    info: 'Informativa',
    warning: 'Advertencia',
    critical: 'Crítica',
};

export const COMMISSION_ENTRY_TYPE_LABELS: Record<string, string> = {
    accrual: 'Devengo (+)',
    reversal: 'Reversa (−)',
};

export const COMMISSION_ACCRUAL_MODE_LABELS: Record<string, string> = {
    on_full_payment: 'Al 100% de cobro del comprobante',
    proportional: 'Proporcional al monto cobrado',
};

export const REMINDER_TYPE_LABELS: Record<string, string> = {
    '1_month': '+1 mes',
    '3_months': '+3 meses',
    '6_months': '+6 meses',
    mileage: 'Por kilometraje',
    custom: 'Personalizado',
};

export const REMINDER_STATUS_LABELS: Record<string, string> = {
    pending: 'Pendiente',
    sent: 'Enviado',
    returned: 'Retornó al taller',
    dismissed: 'Descartado',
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
