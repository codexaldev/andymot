import { router, useForm } from '@inertiajs/react';
import {
    AlertTriangle,
    Building2,
    Calculator,
    ImagePlus,
    MessageSquareText,
    Palette,
    Percent,
    Plus,
    Save,
    Trash2,
} from 'lucide-react';
import type { ChangeEvent, FormEvent } from 'react';
import { useState } from 'react';
import { CompanyBrandMark } from '@/components/company-brand-mark';
import { InputError } from '@/components/input-error';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Separator } from '@/components/ui/separator';
import { Switch } from '@/components/ui/switch';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Textarea } from '@/components/ui/textarea';
import { AppLayout } from '@/layouts/app-layout';
import { formatMoney, previewTaxBreakdown, roundTotal } from '@/lib/decimal';
import {
    ACTIVE_STATUS_LABELS,
    CURRENCY_LABELS,
    CURRENCY_SYMBOLS,
    TAX_REGIME_DESCRIPTIONS,
    TAX_REGIME_LABELS,
    WHATSAPP_TEMPLATE_LABELS,
} from '@/lib/labels';
import { update as companyUpdate } from '@/routes/settings/company';
import {
    destroy as logoDestroy,
    update as logoUpdate,
} from '@/routes/settings/company/logo';
import {
    store as taxRateStore,
    update as taxRateUpdate,
} from '@/routes/settings/tax-rates';
import type {
    CompanySettingFormModel,
    CurrencyCodeValue,
    TaxRateItem,
    TaxRegimeCode,
    WhatsappTemplateKey,
} from '@/types';

type CompanySettingsPageProps = {
    companySetting: CompanySettingFormModel;
    taxRates: TaxRateItem[];
};

const TAX_REGIME_OPTIONS: TaxRegimeCode[] = ['NRUS', 'RER', 'RMT', 'GENERAL'];
const CURRENCY_OPTIONS: CurrencyCodeValue[] = ['PEN', 'USD'];
const WHATSAPP_KEYS: WhatsappTemplateKey[] = [
    'order_received',
    'quote_ready',
    'order_ready',
    'payment_receipt',
];

export default function CompanySettings({
    companySetting,
    taxRates,
}: CompanySettingsPageProps) {
    const [previewAmount, setPreviewAmount] = useState('118.00');
    const [taxDialogOpen, setTaxDialogOpen] = useState(false);
    const [editingTaxRate, setEditingTaxRate] = useState<TaxRateItem | null>(
        null,
    );
    const [removingLogo, setRemovingLogo] = useState(false);

    const companyForm = useForm({
        business_name: companySetting.business_name,
        trade_name: companySetting.trade_name,
        ruc: companySetting.ruc,
        tax_regime: companySetting.tax_regime,
        currency_code: companySetting.currency_code,
        currency_symbol: companySetting.currency_symbol,
        primary_color: companySetting.primary_color,
        address: companySetting.address,
        phone: companySetting.phone,
        email: companySetting.email,
        website: companySetting.website,
        receipt_footer: companySetting.receipt_footer,
        whatsapp_templates: companySetting.whatsapp_templates,
    });

    const logoForm = useForm<{ logo: File | null }>({
        logo: null,
    });

    const taxRateForm = useForm({
        code: '',
        name: '',
        rate: '18.0000',
        sunat_code: '1000',
        is_default: false,
        is_active: true,
    });

    const defaultActiveRate =
        taxRates.find((item) => item.is_default && item.is_active) ??
        taxRates[0] ??
        null;

    const previewRateValue = defaultActiveRate?.rate ?? '18.0000';
    const previewBreakdown = previewTaxBreakdown(
        previewAmount,
        previewRateValue,
    );

    const isNrus = companyForm.data.tax_regime === 'NRUS';

    function handleSaveCompany(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        companyForm.put(companyUpdate.url(), {
            preserveScroll: true,
        });
    }

    function handleLogoFileChange(event: ChangeEvent<HTMLInputElement>): void {
        const file = event.target.files?.[0] ?? null;
        logoForm.setData('logo', file);
    }

    function handleUploadLogo(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        logoForm.post(logoUpdate.url(), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => logoForm.reset(),
        });
    }

    function handleRemoveLogo(): void {
        setRemovingLogo(true);
        router.delete(logoDestroy.url(), {
            preserveScroll: true,
            onFinish: () => setRemovingLogo(false),
        });
    }

    function handleCurrencyChange(value: string): void {
        const currency = value as CurrencyCodeValue;
        companyForm.setData((prev) => ({
            ...prev,
            currency_code: currency,
            currency_symbol: CURRENCY_SYMBOLS[currency],
        }));
    }

    function openCreateTaxRate(): void {
        setEditingTaxRate(null);
        taxRateForm.setData({
            code: '',
            name: '',
            rate: '0.0000',
            sunat_code: '',
            is_default: false,
            is_active: true,
        });
        taxRateForm.clearErrors();
        setTaxDialogOpen(true);
    }

    function openEditTaxRate(item: TaxRateItem): void {
        setEditingTaxRate(item);
        taxRateForm.setData({
            code: item.code,
            name: item.name,
            rate: item.rate,
            sunat_code: item.sunat_code,
            is_default: item.is_default,
            is_active: item.is_active,
        });
        taxRateForm.clearErrors();
        setTaxDialogOpen(true);
    }

    function handleSaveTaxRate(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();

        if (editingTaxRate) {
            taxRateForm.put(taxRateUpdate.url(editingTaxRate.id), {
                preserveScroll: true,
                onSuccess: () => setTaxDialogOpen(false),
            });

            return;
        }

        taxRateForm.post(taxRateStore.url(), {
            preserveScroll: true,
            onSuccess: () => {
                taxRateForm.reset();
                setTaxDialogOpen(false);
            },
        });
    }

    return (
        <AppLayout
            title="Empresa y tributos"
            subtitle="Identidad corporativa, datos fiscales SUNAT, plantillas WhatsApp y tasas de impuestos"
        >
            <Tabs defaultValue="identity" className="space-y-4">
                <TabsList>
                    <TabsTrigger value="identity">
                        <Palette className="size-4" />
                        Identidad y marca
                    </TabsTrigger>
                    <TabsTrigger value="fiscal">
                        <Building2 className="size-4" />
                        Datos fiscales y comprobantes
                    </TabsTrigger>
                    <TabsTrigger value="whatsapp">
                        <MessageSquareText className="size-4" />
                        Plantillas WhatsApp
                    </TabsTrigger>
                    <TabsTrigger value="taxes">
                        <Percent className="size-4" />
                        Tasas de impuestos
                    </TabsTrigger>
                </TabsList>

                {/* Tab 1: Identity & Logo */}
                <TabsContent value="identity" className="space-y-6">
                    <div className="grid gap-6 lg:grid-cols-3">
                        <Card className="lg:col-span-2">
                            <CardHeader>
                                <CardTitle>
                                    Identidad visual y color primario
                                </CardTitle>
                                <CardDescription>
                                    El color primario se aplica dinámicamente a
                                    toda la interfaz mediante variables CSS.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <form
                                    onSubmit={handleSaveCompany}
                                    className="space-y-4"
                                    noValidate
                                >
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <div className="space-y-1.5">
                                            <Label htmlFor="trade_name">
                                                Nombre comercial{' '}
                                                <span
                                                    aria-hidden="true"
                                                    className="text-destructive"
                                                >
                                                    *
                                                </span>
                                            </Label>
                                            <Input
                                                id="trade_name"
                                                name="trade_name"
                                                value={
                                                    companyForm.data.trade_name
                                                }
                                                onChange={(e) =>
                                                    companyForm.setData(
                                                        'trade_name',
                                                        e.target.value,
                                                    )
                                                }
                                                required
                                                aria-invalid={Boolean(
                                                    companyForm.errors
                                                        .trade_name,
                                                )}
                                            />
                                            <InputError
                                                message={
                                                    companyForm.errors
                                                        .trade_name
                                                }
                                            />
                                        </div>

                                        <div className="space-y-1.5">
                                            <Label htmlFor="primary_color_text">
                                                Color primario (HEX){' '}
                                                <span
                                                    aria-hidden="true"
                                                    className="text-destructive"
                                                >
                                                    *
                                                </span>
                                            </Label>
                                            <div className="flex items-center gap-2">
                                                <input
                                                    type="color"
                                                    aria-label="Selector de color primario"
                                                    value={
                                                        /^#[0-9A-Fa-f]{6}$/.test(
                                                            companyForm.data
                                                                .primary_color,
                                                        )
                                                            ? companyForm.data
                                                                  .primary_color
                                                            : '#1D4ED8'
                                                    }
                                                    onChange={(e) =>
                                                        companyForm.setData(
                                                            'primary_color',
                                                            e.target.value.toUpperCase(),
                                                        )
                                                    }
                                                    className="h-10 w-12 cursor-pointer rounded-md border border-input bg-card p-1"
                                                />
                                                <Input
                                                    id="primary_color_text"
                                                    name="primary_color"
                                                    value={
                                                        companyForm.data
                                                            .primary_color
                                                    }
                                                    onChange={(e) =>
                                                        companyForm.setData(
                                                            'primary_color',
                                                            e.target.value.toUpperCase(),
                                                        )
                                                    }
                                                    maxLength={7}
                                                    autoCorrect="off"
                                                    autoCapitalize="characters"
                                                    spellCheck={false}
                                                    placeholder="#1D4ED8"
                                                    aria-invalid={Boolean(
                                                        companyForm.errors
                                                            .primary_color,
                                                    )}
                                                />
                                            </div>
                                            <InputError
                                                message={
                                                    companyForm.errors
                                                        .primary_color
                                                }
                                            />
                                        </div>
                                    </div>

                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <div className="space-y-1.5">
                                            <Label htmlFor="phone">
                                                Teléfono / WhatsApp
                                            </Label>
                                            <Input
                                                id="phone"
                                                name="phone"
                                                type="tel"
                                                autoComplete="tel"
                                                value={companyForm.data.phone}
                                                onChange={(e) =>
                                                    companyForm.setData(
                                                        'phone',
                                                        e.target.value,
                                                    )
                                                }
                                                aria-invalid={Boolean(
                                                    companyForm.errors.phone,
                                                )}
                                            />
                                            <InputError
                                                message={
                                                    companyForm.errors.phone
                                                }
                                            />
                                        </div>

                                        <div className="space-y-1.5">
                                            <Label htmlFor="email">
                                                Correo corporativo
                                            </Label>
                                            <Input
                                                id="email"
                                                name="email"
                                                type="email"
                                                autoComplete="email"
                                                autoCorrect="off"
                                                autoCapitalize="none"
                                                spellCheck={false}
                                                value={companyForm.data.email}
                                                onChange={(e) =>
                                                    companyForm.setData(
                                                        'email',
                                                        e.target.value,
                                                    )
                                                }
                                                aria-invalid={Boolean(
                                                    companyForm.errors.email,
                                                )}
                                            />
                                            <InputError
                                                message={
                                                    companyForm.errors.email
                                                }
                                            />
                                        </div>
                                    </div>

                                    <div className="space-y-1.5">
                                        <Label htmlFor="website">
                                            Sitio web
                                        </Label>
                                        <Input
                                            id="website"
                                            name="website"
                                            type="url"
                                            autoComplete="url"
                                            autoCorrect="off"
                                            autoCapitalize="none"
                                            spellCheck={false}
                                            placeholder="https://ejemplo.pe"
                                            value={companyForm.data.website}
                                            onChange={(e) =>
                                                companyForm.setData(
                                                    'website',
                                                    e.target.value,
                                                )
                                            }
                                            aria-invalid={Boolean(
                                                companyForm.errors.website,
                                            )}
                                        />
                                        <InputError
                                            message={companyForm.errors.website}
                                        />
                                    </div>

                                    <div className="pt-2">
                                        <Button
                                            type="submit"
                                            disabled={companyForm.processing}
                                        >
                                            <Save className="size-4" />
                                            {companyForm.processing
                                                ? 'Guardando...'
                                                : 'Guardar identidad'}
                                        </Button>
                                    </div>
                                </form>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>Logotipo de la empresa</CardTitle>
                                <CardDescription>
                                    Formatos PNG, JPG o WEBP (máx. 2 MB). Se
                                    re-codifica de forma segura en el servidor.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <div className="flex items-center gap-4 rounded-lg border bg-muted/40 p-4">
                                    <CompanyBrandMark
                                        tradeName={companyForm.data.trade_name}
                                        logoUrl={companySetting.logo_url}
                                        size="lg"
                                    />
                                    <div className="min-w-0">
                                        <p className="truncate text-sm font-semibold">
                                            {companyForm.data.trade_name}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            {companySetting.logo_url
                                                ? 'Logotipo personalizado activo'
                                                : 'Usando monograma automático'}
                                        </p>
                                    </div>
                                </div>

                                <form
                                    onSubmit={handleUploadLogo}
                                    className="space-y-3"
                                    noValidate
                                >
                                    <div className="space-y-1.5">
                                        <Label htmlFor="company_logo">
                                            Seleccionar imagen
                                        </Label>
                                        <Input
                                            id="company_logo"
                                            name="logo"
                                            type="file"
                                            accept="image/png,image/jpeg,image/webp"
                                            onChange={handleLogoFileChange}
                                            aria-invalid={Boolean(
                                                logoForm.errors.logo,
                                            )}
                                        />
                                        <InputError
                                            message={logoForm.errors.logo}
                                        />
                                    </div>
                                    <div className="flex flex-wrap gap-2">
                                        <Button
                                            type="submit"
                                            size="sm"
                                            disabled={
                                                logoForm.processing ||
                                                !logoForm.data.logo
                                            }
                                        >
                                            <ImagePlus className="size-4" />
                                            {logoForm.processing
                                                ? 'Subiendo...'
                                                : 'Subir logotipo'}
                                        </Button>
                                        {companySetting.logo_url && (
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                disabled={removingLogo}
                                                onClick={handleRemoveLogo}
                                            >
                                                <Trash2 className="size-4" />
                                                Quitar
                                            </Button>
                                        )}
                                    </div>
                                </form>
                            </CardContent>
                        </Card>
                    </div>
                </TabsContent>

                {/* Tab 2: Fiscal data, SUNAT RUC, Regime & Currency */}
                <TabsContent value="fiscal" className="space-y-6">
                    {isNrus && (
                        <Alert variant="warning">
                            <AlertTriangle />
                            <AlertTitle>
                                Restricción tributaria del Nuevo RUS (NRUS)
                            </AlertTitle>
                            <AlertDescription>
                                Con el régimen NRUS el sistema bloqueará la
                                emisión de Facturas y ocultará el desglose de
                                IGV referencial.
                            </AlertDescription>
                        </Alert>
                    )}

                    <Card>
                        <CardHeader>
                            <CardTitle>Datos fiscales y comprobantes</CardTitle>
                            <CardDescription>
                                El RUC se valida contra el algoritmo oficial de
                                dígito verificador SUNAT (módulo 11).
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form
                                onSubmit={handleSaveCompany}
                                className="space-y-5"
                                noValidate
                            >
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <div className="space-y-1.5">
                                        <Label htmlFor="business_name">
                                            Razón social{' '}
                                            <span
                                                aria-hidden="true"
                                                className="text-destructive"
                                            >
                                                *
                                            </span>
                                        </Label>
                                        <Input
                                            id="business_name"
                                            name="business_name"
                                            autoComplete="organization"
                                            value={
                                                companyForm.data.business_name
                                            }
                                            onChange={(e) =>
                                                companyForm.setData(
                                                    'business_name',
                                                    e.target.value,
                                                )
                                            }
                                            required
                                            aria-invalid={Boolean(
                                                companyForm.errors
                                                    .business_name,
                                            )}
                                        />
                                        <InputError
                                            message={
                                                companyForm.errors.business_name
                                            }
                                        />
                                    </div>

                                    <div className="space-y-1.5">
                                        <Label htmlFor="ruc">
                                            RUC (11 dígitos){' '}
                                            <span
                                                aria-hidden="true"
                                                className="text-destructive"
                                            >
                                                *
                                            </span>
                                        </Label>
                                        <Input
                                            id="ruc"
                                            name="ruc"
                                            type="text"
                                            inputMode="numeric"
                                            maxLength={11}
                                            autoCorrect="off"
                                            spellCheck={false}
                                            value={companyForm.data.ruc}
                                            onChange={(e) =>
                                                companyForm.setData(
                                                    'ruc',
                                                    e.target.value.replace(
                                                        /\D/g,
                                                        '',
                                                    ),
                                                )
                                            }
                                            required
                                            aria-invalid={Boolean(
                                                companyForm.errors.ruc,
                                            )}
                                            aria-describedby="ruc-help"
                                        />
                                        <p
                                            id="ruc-help"
                                            className="text-xs text-muted-foreground"
                                        >
                                            Prefijos válidos SUNAT: 10, 15, 17 o
                                            20.
                                        </p>
                                        <InputError
                                            message={companyForm.errors.ruc}
                                        />
                                    </div>
                                </div>

                                <div className="grid gap-4 sm:grid-cols-3">
                                    <div className="space-y-1.5">
                                        <Label htmlFor="tax_regime">
                                            Régimen tributario{' '}
                                            <span
                                                aria-hidden="true"
                                                className="text-destructive"
                                            >
                                                *
                                            </span>
                                        </Label>
                                        <Select
                                            value={companyForm.data.tax_regime}
                                            onValueChange={(value) =>
                                                companyForm.setData(
                                                    'tax_regime',
                                                    value as TaxRegimeCode,
                                                )
                                            }
                                        >
                                            <SelectTrigger id="tax_regime">
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {TAX_REGIME_OPTIONS.map(
                                                    (regime) => (
                                                        <SelectItem
                                                            key={regime}
                                                            value={regime}
                                                        >
                                                            {
                                                                TAX_REGIME_LABELS[
                                                                    regime
                                                                ]
                                                            }
                                                        </SelectItem>
                                                    ),
                                                )}
                                            </SelectContent>
                                        </Select>
                                        <p className="text-xs text-muted-foreground">
                                            {
                                                TAX_REGIME_DESCRIPTIONS[
                                                    companyForm.data.tax_regime
                                                ]
                                            }
                                        </p>
                                        <InputError
                                            message={
                                                companyForm.errors.tax_regime
                                            }
                                        />
                                    </div>

                                    <div className="space-y-1.5">
                                        <Label htmlFor="currency_code">
                                            Moneda principal{' '}
                                            <span
                                                aria-hidden="true"
                                                className="text-destructive"
                                            >
                                                *
                                            </span>
                                        </Label>
                                        <Select
                                            value={
                                                companyForm.data.currency_code
                                            }
                                            onValueChange={handleCurrencyChange}
                                        >
                                            <SelectTrigger id="currency_code">
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {CURRENCY_OPTIONS.map(
                                                    (currency) => (
                                                        <SelectItem
                                                            key={currency}
                                                            value={currency}
                                                        >
                                                            {
                                                                CURRENCY_LABELS[
                                                                    currency
                                                                ]
                                                            }
                                                        </SelectItem>
                                                    ),
                                                )}
                                            </SelectContent>
                                        </Select>
                                        <InputError
                                            message={
                                                companyForm.errors.currency_code
                                            }
                                        />
                                    </div>

                                    <div className="space-y-1.5">
                                        <Label htmlFor="currency_symbol">
                                            Símbolo de moneda
                                        </Label>
                                        <Input
                                            id="currency_symbol"
                                            name="currency_symbol"
                                            maxLength={10}
                                            value={
                                                companyForm.data.currency_symbol
                                            }
                                            onChange={(e) =>
                                                companyForm.setData(
                                                    'currency_symbol',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                        <InputError
                                            message={
                                                companyForm.errors
                                                    .currency_symbol
                                            }
                                        />
                                    </div>
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="address">
                                        Dirección fiscal{' '}
                                        <span
                                            aria-hidden="true"
                                            className="text-destructive"
                                        >
                                            *
                                        </span>
                                    </Label>
                                    <Input
                                        id="address"
                                        name="address"
                                        autoComplete="street-address"
                                        value={companyForm.data.address}
                                        onChange={(e) =>
                                            companyForm.setData(
                                                'address',
                                                e.target.value,
                                            )
                                        }
                                        required
                                        aria-invalid={Boolean(
                                            companyForm.errors.address,
                                        )}
                                    />
                                    <InputError
                                        message={companyForm.errors.address}
                                    />
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="receipt_footer">
                                        Pie de comprobantes (A4 / 80 mm)
                                    </Label>
                                    <Textarea
                                        id="receipt_footer"
                                        name="receipt_footer"
                                        rows={3}
                                        value={companyForm.data.receipt_footer}
                                        onChange={(e) =>
                                            companyForm.setData(
                                                'receipt_footer',
                                                e.target.value,
                                            )
                                        }
                                    />
                                    <InputError
                                        message={
                                            companyForm.errors.receipt_footer
                                        }
                                    />
                                </div>

                                <div className="pt-2">
                                    <Button
                                        type="submit"
                                        disabled={companyForm.processing}
                                    >
                                        <Save className="size-4" />
                                        {companyForm.processing
                                            ? 'Guardando...'
                                            : 'Guardar datos fiscales'}
                                    </Button>
                                </div>
                            </form>
                        </CardContent>
                    </Card>
                </TabsContent>

                {/* Tab 3: WhatsApp templates */}
                <TabsContent value="whatsapp" className="space-y-6">
                    <Card>
                        <CardHeader>
                            <CardTitle>
                                Plantillas de mensajes WhatsApp
                            </CardTitle>
                            <CardDescription>
                                Variables disponibles:{' '}
                                <code>{'{cliente}'}</code>,{' '}
                                <code>{'{placa}'}</code>,{' '}
                                <code>{'{orden}'}</code>,{' '}
                                <code>{'{total}'}</code> y{' '}
                                <code>{'{empresa}'}</code>.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form
                                onSubmit={handleSaveCompany}
                                className="space-y-4"
                                noValidate
                            >
                                {WHATSAPP_KEYS.map((templateKey) => (
                                    <div
                                        key={templateKey}
                                        className="space-y-1.5"
                                    >
                                        <Label htmlFor={`tpl_${templateKey}`}>
                                            {
                                                WHATSAPP_TEMPLATE_LABELS[
                                                    templateKey
                                                ]
                                            }
                                        </Label>
                                        <Textarea
                                            id={`tpl_${templateKey}`}
                                            rows={3}
                                            value={
                                                companyForm.data
                                                    .whatsapp_templates[
                                                    templateKey
                                                ] ?? ''
                                            }
                                            onChange={(e) =>
                                                companyForm.setData(
                                                    'whatsapp_templates',
                                                    {
                                                        ...companyForm.data
                                                            .whatsapp_templates,
                                                        [templateKey]:
                                                            e.target.value,
                                                    },
                                                )
                                            }
                                        />
                                    </div>
                                ))}

                                <div className="pt-2">
                                    <Button
                                        type="submit"
                                        disabled={companyForm.processing}
                                    >
                                        <Save className="size-4" />
                                        {companyForm.processing
                                            ? 'Guardando...'
                                            : 'Guardar plantillas'}
                                    </Button>
                                </div>
                            </form>
                        </CardContent>
                    </Card>
                </TabsContent>

                {/* Tab 4: Tax rates + Decimal.js live preview */}
                <TabsContent value="taxes" className="space-y-6">
                    <div className="grid gap-6 lg:grid-cols-3">
                        <Card className="lg:col-span-2">
                            <CardHeader className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                                <div className="space-y-1">
                                    <CardTitle>Tasas de impuestos</CardTitle>
                                    <CardDescription>
                                        Tasas configuradas con precisión decimal
                                        (4 decimales) y códigos de tributo
                                        SUNAT.
                                    </CardDescription>
                                </div>
                                <Button
                                    type="button"
                                    size="sm"
                                    onClick={openCreateTaxRate}
                                >
                                    <Plus className="size-4" />
                                    Nueva tasa
                                </Button>
                            </CardHeader>
                            <CardContent>
                                <div className="overflow-x-auto rounded-lg border">
                                    <table className="w-full text-left text-sm">
                                        <thead className="border-b bg-muted/50 text-xs text-muted-foreground uppercase">
                                            <tr>
                                                <th className="px-4 py-3 font-medium">
                                                    Código
                                                </th>
                                                <th className="px-4 py-3 font-medium">
                                                    Nombre
                                                </th>
                                                <th className="px-4 py-3 font-medium">
                                                    Tasa (%)
                                                </th>
                                                <th className="px-4 py-3 font-medium">
                                                    SUNAT
                                                </th>
                                                <th className="px-4 py-3 font-medium">
                                                    Estado
                                                </th>
                                                <th className="px-4 py-3 text-right font-medium">
                                                    Acción
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y">
                                            {taxRates.map((item) => (
                                                <tr key={item.id}>
                                                    <td className="px-4 py-3 font-mono text-xs font-semibold">
                                                        {item.code}
                                                    </td>
                                                    <td className="px-4 py-3">
                                                        <div className="flex items-center gap-2">
                                                            <span>
                                                                {item.name}
                                                            </span>
                                                            {item.is_default && (
                                                                <Badge variant="default">
                                                                    Predeterminada
                                                                </Badge>
                                                            )}
                                                        </div>
                                                    </td>
                                                    <td className="px-4 py-3 font-mono">
                                                        {roundTotal(item.rate)}%
                                                    </td>
                                                    <td className="px-4 py-3 font-mono text-xs text-muted-foreground">
                                                        {item.sunat_code || '—'}
                                                    </td>
                                                    <td className="px-4 py-3">
                                                        <Badge
                                                            variant={
                                                                item.is_active
                                                                    ? 'success'
                                                                    : 'secondary'
                                                            }
                                                        >
                                                            {item.is_active
                                                                ? ACTIVE_STATUS_LABELS.active
                                                                : ACTIVE_STATUS_LABELS.inactive}
                                                        </Badge>
                                                    </td>
                                                    <td className="px-4 py-3 text-right">
                                                        <Button
                                                            type="button"
                                                            variant="outline"
                                                            size="sm"
                                                            onClick={() =>
                                                                openEditTaxRate(
                                                                    item,
                                                                )
                                                            }
                                                        >
                                                            Editar
                                                        </Button>
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2 text-base">
                                    <Calculator className="size-4 text-primary" />
                                    Vista previa decimal
                                </CardTitle>
                                <CardDescription>
                                    Simulación visual con redondeo HALF_UP (el
                                    cálculo oficial se ejecuta en el servidor).
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                {isNrus ? (
                                    <Alert variant="warning">
                                        <AlertTriangle />
                                        <AlertDescription>
                                            El régimen NRUS no discrimina IGV.
                                            El desglose de IGV estimado se
                                            mantiene oculto.
                                        </AlertDescription>
                                    </Alert>
                                ) : (
                                    <>
                                        <div className="space-y-1.5">
                                            <Label htmlFor="preview_amount">
                                                Monto total con impuesto (
                                                {
                                                    companyForm.data
                                                        .currency_symbol
                                                }
                                                )
                                            </Label>
                                            <Input
                                                id="preview_amount"
                                                type="text"
                                                inputMode="decimal"
                                                value={previewAmount}
                                                onChange={(e) =>
                                                    setPreviewAmount(
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                        </div>

                                        <Separator />

                                        <dl className="space-y-2 text-sm">
                                            <div className="flex justify-between">
                                                <dt className="text-muted-foreground">
                                                    Base imponible
                                                </dt>
                                                <dd className="font-mono font-medium">
                                                    {formatMoney(
                                                        previewBreakdown.base,
                                                        companyForm.data
                                                            .currency_symbol,
                                                    )}
                                                </dd>
                                            </div>
                                            <div className="flex justify-between">
                                                <dt className="text-muted-foreground">
                                                    IGV estimado (
                                                    {roundTotal(
                                                        previewRateValue,
                                                    )}
                                                    %)
                                                </dt>
                                                <dd className="font-mono font-medium">
                                                    {formatMoney(
                                                        previewBreakdown.tax,
                                                        companyForm.data
                                                            .currency_symbol,
                                                    )}
                                                </dd>
                                            </div>
                                            <Separator />
                                            <div className="flex justify-between font-semibold">
                                                <dt>Total</dt>
                                                <dd className="font-mono">
                                                    {formatMoney(
                                                        previewBreakdown.total,
                                                        companyForm.data
                                                            .currency_symbol,
                                                    )}
                                                </dd>
                                            </div>
                                        </dl>
                                        <p className="text-xs text-muted-foreground">
                                            IGV estimado (referencial — no
                                            sustituye declaración SUNAT).
                                        </p>
                                    </>
                                )}
                            </CardContent>
                        </Card>
                    </div>
                </TabsContent>
            </Tabs>

            {/* Tax rate create/edit modal */}
            <Dialog open={taxDialogOpen} onOpenChange={setTaxDialogOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>
                            {editingTaxRate
                                ? 'Editar tasa de impuesto'
                                : 'Nueva tasa de impuesto'}
                        </DialogTitle>
                        <DialogDescription>
                            Define la tasa porcentual con hasta 4 decimales y su
                            código de tributo SUNAT.
                        </DialogDescription>
                    </DialogHeader>

                    <form
                        onSubmit={handleSaveTaxRate}
                        className="space-y-4"
                        noValidate
                    >
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label htmlFor="tax_code">
                                    Código{' '}
                                    <span
                                        aria-hidden="true"
                                        className="text-destructive"
                                    >
                                        *
                                    </span>
                                </Label>
                                <Input
                                    id="tax_code"
                                    name="code"
                                    value={taxRateForm.data.code}
                                    onChange={(e) =>
                                        taxRateForm.setData(
                                            'code',
                                            e.target.value.toUpperCase(),
                                        )
                                    }
                                    autoCorrect="off"
                                    spellCheck={false}
                                    required
                                    aria-invalid={Boolean(
                                        taxRateForm.errors.code,
                                    )}
                                />
                                <InputError message={taxRateForm.errors.code} />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="tax_sunat_code">
                                    Código SUNAT
                                </Label>
                                <Input
                                    id="tax_sunat_code"
                                    name="sunat_code"
                                    value={taxRateForm.data.sunat_code}
                                    onChange={(e) =>
                                        taxRateForm.setData(
                                            'sunat_code',
                                            e.target.value,
                                        )
                                    }
                                    inputMode="numeric"
                                    placeholder="1000"
                                />
                                <InputError
                                    message={taxRateForm.errors.sunat_code}
                                />
                            </div>
                        </div>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label htmlFor="tax_name">
                                    Nombre{' '}
                                    <span
                                        aria-hidden="true"
                                        className="text-destructive"
                                    >
                                        *
                                    </span>
                                </Label>
                                <Input
                                    id="tax_name"
                                    name="name"
                                    value={taxRateForm.data.name}
                                    onChange={(e) =>
                                        taxRateForm.setData(
                                            'name',
                                            e.target.value,
                                        )
                                    }
                                    required
                                    aria-invalid={Boolean(
                                        taxRateForm.errors.name,
                                    )}
                                />
                                <InputError message={taxRateForm.errors.name} />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="tax_rate_value">
                                    Tasa porcentual (%){' '}
                                    <span
                                        aria-hidden="true"
                                        className="text-destructive"
                                    >
                                        *
                                    </span>
                                </Label>
                                <Input
                                    id="tax_rate_value"
                                    name="rate"
                                    type="text"
                                    inputMode="decimal"
                                    value={taxRateForm.data.rate}
                                    onChange={(e) =>
                                        taxRateForm.setData(
                                            'rate',
                                            e.target.value,
                                        )
                                    }
                                    required
                                    aria-invalid={Boolean(
                                        taxRateForm.errors.rate,
                                    )}
                                />
                                <InputError message={taxRateForm.errors.rate} />
                            </div>
                        </div>

                        <div className="flex flex-col gap-3 rounded-lg border p-3">
                            <div className="flex items-center justify-between gap-2">
                                <Label htmlFor="tax_is_default">
                                    Tasa predeterminada del sistema
                                </Label>
                                <Switch
                                    id="tax_is_default"
                                    checked={taxRateForm.data.is_default}
                                    onCheckedChange={(checked) =>
                                        taxRateForm.setData(
                                            'is_default',
                                            checked,
                                        )
                                    }
                                />
                            </div>
                            <InputError
                                message={taxRateForm.errors.is_default}
                            />

                            <div className="flex items-center justify-between gap-2">
                                <Label htmlFor="tax_is_active">
                                    Tasa activa
                                </Label>
                                <Switch
                                    id="tax_is_active"
                                    checked={taxRateForm.data.is_active}
                                    onCheckedChange={(checked) =>
                                        taxRateForm.setData(
                                            'is_active',
                                            checked,
                                        )
                                    }
                                />
                            </div>
                            <InputError
                                message={taxRateForm.errors.is_active}
                            />
                        </div>

                        <DialogFooter>
                            <DialogClose asChild>
                                <Button type="button" variant="outline">
                                    Cancelar
                                </Button>
                            </DialogClose>
                            <Button
                                type="submit"
                                disabled={taxRateForm.processing}
                            >
                                {taxRateForm.processing
                                    ? 'Guardando...'
                                    : 'Guardar tasa'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
