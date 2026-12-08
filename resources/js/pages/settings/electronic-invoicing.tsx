import { router, useForm } from '@inertiajs/react';
import {
    AlertTriangle,
    CheckCircle2,
    FileKey2,
    PlugZap,
    Save,
    ShieldAlert,
} from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { InputError } from '@/components/input-error';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import { AppLayout } from '@/layouts/app-layout';
import {
    BOLETA_DISPATCH_MODE_LABELS,
    ELECTRONIC_ENVIRONMENT_LABELS,
    ELECTRONIC_PROVIDER_LABELS,
    TAX_REGIME_LABELS,
} from '@/lib/labels';
import {
    testConnection as electronicTestConnection,
    update as electronicUpdate,
} from '@/routes/settings/electronic-invoicing';
import type {
    BoletaDispatchModeCode,
    ElectronicEnvironmentCode,
    ElectronicInvoicingSettingsView,
    ElectronicProviderCode,
    TaxRegimeCode,
} from '@/types';

type ElectronicInvoicingSettingsPageProps = {
    settings: ElectronicInvoicingSettingsView;
    companyTaxContext: {
        ruc: string;
        business_name: string;
        tax_regime: TaxRegimeCode;
        allows_facturas: boolean;
        soap_extension_loaded: boolean;
    };
};

const PROVIDERS: readonly ElectronicProviderCode[] = [
    'fake',
    'pse_http',
    'greenter',
];

const ENVIRONMENTS: readonly ElectronicEnvironmentCode[] = [
    'beta',
    'production',
];

const DISPATCH_MODES: readonly BoletaDispatchModeCode[] = [
    'individual',
    'daily_summary',
];

export default function ElectronicInvoicingSettingsPage({
    settings,
    companyTaxContext,
}: ElectronicInvoicingSettingsPageProps) {
    const [testing, setTesting] = useState(false);

    const form = useForm<{
        provider: ElectronicProviderCode;
        environment: ElectronicEnvironmentCode;
        is_enabled: boolean;
        boleta_dispatch_mode: BoletaDispatchModeCode;
        void_deadline_days: string;
        pse_endpoint_url: string;
        pse_token: string;
        sunat_sol_user: string;
        sunat_sol_password: string;
        certificate_file: File | null;
        certificate_password: string;
        certificate_alert_days: string;
    }>({
        provider: settings.provider,
        environment: settings.environment,
        is_enabled: settings.is_enabled,
        boleta_dispatch_mode: settings.boleta_dispatch_mode,
        void_deadline_days: String(settings.void_deadline_days),
        pse_endpoint_url: settings.pse_endpoint_url,
        pse_token: '',
        sunat_sol_user: '',
        sunat_sol_password: '',
        certificate_file: null,
        certificate_password: '',
        certificate_alert_days: String(settings.certificate_alert_days),
    });

    function handleSave(event: FormEvent): void {
        event.preventDefault();
        form.post(electronicUpdate.url(), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                form.setData((prev) => ({
                    ...prev,
                    pse_token: '',
                    sunat_sol_user: '',
                    sunat_sol_password: '',
                    certificate_file: null,
                    certificate_password: '',
                }));
            },
        });
    }

    function handleTestConnection(): void {
        setTesting(true);
        router.post(
            electronicTestConnection.url(),
            {},
            {
                preserveScroll: true,
                onFinish: () => setTesting(false),
            },
        );
    }

    return (
        <AppLayout
            title="Facturación electrónica SUNAT"
            subtitle="Configuración desacoplada de emisor (PSE/OSE o simulador), credenciales cifradas, certificado digital y plazos de baja"
        >
            {/* Certificate expiry alert */}
            {settings.certificate_alert.level === 'expired' &&
                settings.certificate_alert.message && (
                    <Alert variant="destructive">
                        <ShieldAlert />
                        <AlertDescription>
                            {settings.certificate_alert.message}
                        </AlertDescription>
                    </Alert>
                )}
            {settings.certificate_alert.level === 'expiring_soon' &&
                settings.certificate_alert.message && (
                    <Alert variant="warning">
                        <AlertTriangle />
                        <AlertDescription>
                            {settings.certificate_alert.message}
                        </AlertDescription>
                    </Alert>
                )}

            <Card>
                <CardHeader className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <CardTitle className="flex items-center gap-2 text-base">
                            <FileKey2 className="size-5 text-primary" />
                            Emisor y régimen tributario activo
                        </CardTitle>
                        <CardDescription>
                            {companyTaxContext.business_name} · RUC{' '}
                            <span className="font-mono font-semibold">
                                {companyTaxContext.ruc}
                            </span>{' '}
                            · {TAX_REGIME_LABELS[companyTaxContext.tax_regime]}
                            {!companyTaxContext.allows_facturas &&
                                ' (Facturas bloqueadas por NRUS)'}
                        </CardDescription>
                    </div>

                    <Button
                        type="button"
                        variant="outline"
                        disabled={testing}
                        onClick={handleTestConnection}
                    >
                        <PlugZap className="size-4" />
                        {testing ? 'Probando conexión...' : 'Probar conexión'}
                    </Button>
                </CardHeader>

                <CardContent className="space-y-6">
                    {settings.last_connection_tested_at && (
                        <Alert
                            variant={
                                settings.last_connection_status === 'ok'
                                    ? 'success'
                                    : 'destructive'
                            }
                        >
                            {settings.last_connection_status === 'ok' ? (
                                <CheckCircle2 />
                            ) : (
                                <AlertTriangle />
                            )}
                            <AlertDescription className="text-xs">
                                Última prueba (
                                {settings.last_connection_tested_at}):{' '}
                                {settings.last_connection_message}
                            </AlertDescription>
                        </Alert>
                    )}

                    <form onSubmit={handleSave} className="space-y-6">
                        <div className="flex items-center justify-between rounded-lg border p-4">
                            <div>
                                <p className="text-sm font-semibold">
                                    Habilitar facturación electrónica SUNAT
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    Controla el estado operativo del módulo
                                    electrónico (las credenciales siempre se
                                    cifran en BD con APP_KEY).
                                </p>
                            </div>
                            <Switch
                                checked={form.data.is_enabled}
                                onCheckedChange={(checked) =>
                                    form.setData('is_enabled', checked)
                                }
                            />
                        </div>

                        <div className="grid gap-4 md:grid-cols-2">
                            <div className="space-y-2">
                                <Label>Proveedor / Adaptador</Label>
                                <Select
                                    value={form.data.provider}
                                    onValueChange={(v) =>
                                        form.setData(
                                            'provider',
                                            v as ElectronicProviderCode,
                                        )
                                    }
                                >
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {PROVIDERS.map((p) => (
                                            <SelectItem key={p} value={p}>
                                                {ELECTRONIC_PROVIDER_LABELS[p]}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={form.errors.provider} />
                            </div>

                            <div className="space-y-2">
                                <Label>Entorno SUNAT</Label>
                                <Select
                                    value={form.data.environment}
                                    onValueChange={(v) =>
                                        form.setData(
                                            'environment',
                                            v as ElectronicEnvironmentCode,
                                        )
                                    }
                                >
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {ENVIRONMENTS.map((env) => (
                                            <SelectItem key={env} value={env}>
                                                {
                                                    ELECTRONIC_ENVIRONMENT_LABELS[
                                                        env
                                                    ]
                                                }
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={form.errors.environment} />
                            </div>

                            <div className="space-y-2">
                                <Label>Modalidad de envío de Boletas</Label>
                                <Select
                                    value={form.data.boleta_dispatch_mode}
                                    onValueChange={(v) =>
                                        form.setData(
                                            'boleta_dispatch_mode',
                                            v as BoletaDispatchModeCode,
                                        )
                                    }
                                >
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {DISPATCH_MODES.map((m) => (
                                            <SelectItem key={m} value={m}>
                                                {BOLETA_DISPATCH_MODE_LABELS[m]}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError
                                    message={form.errors.boleta_dispatch_mode}
                                />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="void_deadline_days">
                                    Plazo máximo de Comunicación/Resumen de Baja
                                    (días calendario)
                                </Label>
                                <Input
                                    id="void_deadline_days"
                                    type="number"
                                    min={1}
                                    max={30}
                                    value={form.data.void_deadline_days}
                                    onChange={(e) =>
                                        form.setData(
                                            'void_deadline_days',
                                            e.target.value,
                                        )
                                    }
                                />
                                <InputError
                                    message={form.errors.void_deadline_days}
                                />
                            </div>
                        </div>

                        {/* PSE HTTP credentials */}
                        <div className="space-y-4 rounded-lg border p-4">
                            <div className="flex items-center justify-between">
                                <h3 className="text-sm font-semibold">
                                    Credenciales PSE / OSE (HTTP JSON)
                                </h3>
                                {settings.has_pse_token && (
                                    <Badge variant="success">
                                        Token cifrado configurado
                                    </Badge>
                                )}
                            </div>
                            <div className="grid gap-4 md:grid-cols-2">
                                <div className="space-y-2">
                                    <Label htmlFor="pse_endpoint_url">
                                        URL base del endpoint PSE
                                    </Label>
                                    <Input
                                        id="pse_endpoint_url"
                                        type="url"
                                        value={form.data.pse_endpoint_url}
                                        onChange={(e) =>
                                            form.setData(
                                                'pse_endpoint_url',
                                                e.target.value,
                                            )
                                        }
                                        placeholder="https://api.pse-ejemplo.pe/v1"
                                    />
                                    <InputError
                                        message={form.errors.pse_endpoint_url}
                                    />
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="pse_token">
                                        Token Bearer PSE (dejar vacío para
                                        conservar el actual)
                                    </Label>
                                    <Input
                                        id="pse_token"
                                        type="password"
                                        autoComplete="new-password"
                                        value={form.data.pse_token}
                                        onChange={(e) =>
                                            form.setData(
                                                'pse_token',
                                                e.target.value,
                                            )
                                        }
                                        placeholder={
                                            settings.has_pse_token
                                                ? '•••••••• (cifrado en BD)'
                                                : 'Ingresar token PSE'
                                        }
                                    />
                                    <InputError
                                        message={form.errors.pse_token}
                                    />
                                </div>
                            </div>
                        </div>

                        {/* Digital Certificate & SOL (for direct emission / future Greenter) */}
                        <div className="space-y-4 rounded-lg border p-4">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <h3 className="text-sm font-semibold">
                                    Certificado digital X.509 y Clave SOL
                                    (opcional para PSE / obligatorio emisión
                                    directa)
                                </h3>
                                <div className="flex gap-2">
                                    {settings.has_certificate && (
                                        <Badge variant="success">
                                            Certificado cargado
                                        </Badge>
                                    )}
                                    {settings.certificate_expires_at && (
                                        <Badge variant="outline">
                                            Vence:{' '}
                                            {settings.certificate_expires_at}
                                        </Badge>
                                    )}
                                </div>
                            </div>
                            <div className="grid gap-4 md:grid-cols-2">
                                <div className="space-y-2">
                                    <Label htmlFor="sunat_sol_user">
                                        Usuario SOL secundario
                                    </Label>
                                    <Input
                                        id="sunat_sol_user"
                                        value={form.data.sunat_sol_user}
                                        onChange={(e) =>
                                            form.setData(
                                                'sunat_sol_user',
                                                e.target.value,
                                            )
                                        }
                                        placeholder={
                                            settings.has_sunat_sol_user
                                                ? '•••••••• (cifrado)'
                                                : 'Ej.: MODDATOS'
                                        }
                                    />
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="sunat_sol_password">
                                        Clave SOL
                                    </Label>
                                    <Input
                                        id="sunat_sol_password"
                                        type="password"
                                        autoComplete="new-password"
                                        value={form.data.sunat_sol_password}
                                        onChange={(e) =>
                                            form.setData(
                                                'sunat_sol_password',
                                                e.target.value,
                                            )
                                        }
                                        placeholder={
                                            settings.has_sunat_sol_password
                                                ? '•••••••• (cifrada)'
                                                : 'Clave SOL'
                                        }
                                    />
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="certificate_file">
                                        Archivo de certificado (.pem / .pfx /
                                        .p12)
                                    </Label>
                                    <Input
                                        id="certificate_file"
                                        type="file"
                                        accept=".pem,.crt,.cer,.pfx,.p12"
                                        onChange={(e) =>
                                            form.setData(
                                                'certificate_file',
                                                e.target.files?.[0] ?? null,
                                            )
                                        }
                                    />
                                    <InputError
                                        message={form.errors.certificate_file}
                                    />
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="certificate_password">
                                        Clave del certificado + alerta previa
                                        (días)
                                    </Label>
                                    <div className="flex gap-2">
                                        <Input
                                            id="certificate_password"
                                            type="password"
                                            autoComplete="new-password"
                                            value={
                                                form.data.certificate_password
                                            }
                                            onChange={(e) =>
                                                form.setData(
                                                    'certificate_password',
                                                    e.target.value,
                                                )
                                            }
                                            placeholder={
                                                settings.has_certificate_password
                                                    ? '•••••••• (cifrada)'
                                                    : 'Clave del certificado'
                                            }
                                        />
                                        <Input
                                            type="number"
                                            min={1}
                                            max={365}
                                            className="w-24"
                                            value={
                                                form.data.certificate_alert_days
                                            }
                                            onChange={(e) =>
                                                form.setData(
                                                    'certificate_alert_days',
                                                    e.target.value,
                                                )
                                            }
                                            title="Días de aviso previo al vencimiento"
                                        />
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div className="flex justify-end">
                            <Button type="submit" disabled={form.processing}>
                                <Save className="size-4" />
                                Guardar configuración cifrada
                            </Button>
                        </div>
                    </form>
                </CardContent>
            </Card>
        </AppLayout>
    );
}
