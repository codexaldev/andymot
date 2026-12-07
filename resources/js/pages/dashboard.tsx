import { Link, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    Building2,
    KeyRound,
    MonitorSmartphone,
    Percent,
    ShieldCheck,
} from 'lucide-react';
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
import { AppLayout } from '@/layouts/app-layout';
import { roundTotal } from '@/lib/decimal';
import { TAX_REGIME_DESCRIPTIONS, TAX_REGIME_LABELS } from '@/lib/labels';
import { edit as companyEdit } from '@/routes/settings/company';
import { edit as passwordEdit } from '@/routes/settings/password';
import { index as sessionsIndex } from '@/routes/settings/sessions';
import type {
    CurrencyCodeValue,
    SharedPageProps,
    TaxRegimeCode,
} from '@/types';

type DashboardProps = {
    companySummary: {
        business_name: string;
        trade_name: string;
        ruc: string;
        tax_regime: TaxRegimeCode;
        allows_facturas: boolean;
        discriminates_igv: boolean;
        currency_code: CurrencyCodeValue;
        currency_symbol: string;
        address: string;
        phone: string | null;
        email: string | null;
    };
    defaultTaxRate: {
        code: string;
        name: string;
        rate: string;
        sunat_code: string | null;
    } | null;
};

export default function Dashboard({
    companySummary,
    defaultTaxRate,
}: DashboardProps) {
    const { auth } = usePage<SharedPageProps>().props;
    const isNrus = companySummary.tax_regime === 'NRUS';

    return (
        <AppLayout
            title="Panel principal"
            subtitle="Núcleo administrativo y configuración base del sistema"
        >
            {isNrus && (
                <Alert variant="warning">
                    <AlertTriangle />
                    <AlertTitle>Régimen tributario NRUS activo</AlertTitle>
                    <AlertDescription>
                        En el Nuevo RUS no se permite emitir Facturas ni
                        discriminar IGV en comprobantes o reportes
                        referenciales.
                    </AlertDescription>
                </Alert>
            )}

            <div className="grid gap-4 md:grid-cols-3">
                <Card>
                    <CardHeader>
                        <div className="flex items-center justify-between">
                            <CardDescription>
                                Empresa configurada
                            </CardDescription>
                            <Building2 className="size-4 text-primary" />
                        </div>
                        <CardTitle className="text-xl">
                            {companySummary.trade_name}
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-1 text-sm text-muted-foreground">
                        <p className="font-medium text-foreground">
                            {companySummary.business_name}
                        </p>
                        <p>RUC: {companySummary.ruc}</p>
                        <p className="truncate">{companySummary.address}</p>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <div className="flex items-center justify-between">
                            <CardDescription>Régimen y moneda</CardDescription>
                            <Percent className="size-4 text-primary" />
                        </div>
                        <CardTitle className="text-xl">
                            {TAX_REGIME_LABELS[companySummary.tax_regime]}
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-2 text-sm text-muted-foreground">
                        <p>
                            {TAX_REGIME_DESCRIPTIONS[companySummary.tax_regime]}
                        </p>
                        <div className="flex flex-wrap gap-2 pt-1">
                            <Badge variant="secondary">
                                Moneda: {companySummary.currency_code} (
                                {companySummary.currency_symbol})
                            </Badge>
                            {defaultTaxRate && !isNrus && (
                                <Badge variant="outline">
                                    {defaultTaxRate.name} (
                                    {roundTotal(defaultTaxRate.rate)}%)
                                </Badge>
                            )}
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <div className="flex items-center justify-between">
                            <CardDescription>
                                Seguridad de acceso
                            </CardDescription>
                            <ShieldCheck className="size-4 text-primary" />
                        </div>
                        <CardTitle className="text-xl">
                            Sesión protegida
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-2 text-sm text-muted-foreground">
                        <p>
                            Registro público deshabilitado, limitación de
                            intentos de acceso y sesiones almacenadas en base de
                            datos.
                        </p>
                        <Badge variant="success">Entorno operativo</Badge>
                    </CardContent>
                </Card>
            </div>

            <Card>
                <CardHeader>
                    <CardTitle>Accesos rápidos</CardTitle>
                    <CardDescription>
                        Administra los parámetros de identidad, tributos y
                        seguridad de tu cuenta.
                    </CardDescription>
                </CardHeader>
                <CardContent className="flex flex-wrap gap-3">
                    {auth.can.manage_company_settings && (
                        <Button asChild>
                            <Link href={companyEdit.url()}>
                                <Building2 className="size-4" />
                                Configurar empresa y tributos
                            </Link>
                        </Button>
                    )}
                    <Button variant="outline" asChild>
                        <Link href={sessionsIndex.url()}>
                            <MonitorSmartphone className="size-4" />
                            Gestionar sesiones activas
                        </Link>
                    </Button>
                    <Button variant="outline" asChild>
                        <Link href={passwordEdit.url()}>
                            <KeyRound className="size-4" />
                            Cambiar mi contraseña
                        </Link>
                    </Button>
                </CardContent>
            </Card>
        </AppLayout>
    );
}
