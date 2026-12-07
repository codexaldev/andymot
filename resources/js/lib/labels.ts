import type {
    CurrencyCodeValue,
    TaxRegimeCode,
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

export function getLabel<K extends string>(
    dictionary: Record<K, string>,
    key: K,
): string {
    return dictionary[key];
}
