export type TaxRegimeCode = 'NRUS' | 'RER' | 'RMT' | 'GENERAL';

export type CurrencyCodeValue = 'PEN' | 'USD';

export type WhatsappTemplateKey =
    | 'order_received'
    | 'quote_ready'
    | 'order_ready'
    | 'payment_receipt';

export type WhatsappTemplates = Record<WhatsappTemplateKey, string>;

export type CompanyBranding = {
    trade_name: string;
    business_name: string;
    logo_url: string | null;
    primary_color: string;
    primary_foreground: string;
    tax_regime: TaxRegimeCode;
    allows_facturas: boolean;
    discriminates_igv: boolean;
    currency_code: CurrencyCodeValue;
    currency_symbol: string;
};

export type CompanySettingFormModel = {
    id: number | null;
    business_name: string;
    trade_name: string;
    ruc: string;
    tax_regime: TaxRegimeCode;
    currency_code: CurrencyCodeValue;
    currency_symbol: string;
    logo_url: string | null;
    primary_color: string;
    address: string;
    phone: string;
    email: string;
    website: string;
    receipt_footer: string;
    whatsapp_templates: WhatsappTemplates;
};

export type TaxRateItem = {
    id: number;
    code: string;
    name: string;
    rate: string;
    sunat_code: string;
    is_default: boolean;
    is_active: boolean;
};

export type FlashMessages = {
    success: string | null;
    error: string | null;
};

export type SharedPageProps = {
    name: string;
    company: CompanyBranding;
    auth: import('./auth').Auth;
    branchContext: import('./branch').BranchContextProp | null;
    flash: FlashMessages;
};
