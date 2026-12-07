import { Link, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    Building2,
    FileSpreadsheet,
    GitBranch,
    KeyRound,
    MonitorSmartphone,
    Percent,
    ScrollText,
    ShieldCheck,
    Users,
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
import {
    BRANCH_CONTEXT_MODE_LABELS,
    TAX_REGIME_DESCRIPTIONS,
    TAX_REGIME_LABELS,
    USER_ROLE_LABELS,
} from '@/lib/labels';
import { overview as fiscalOverview } from '@/routes/fiscal';
import { index as auditLogIndex } from '@/routes/settings/audit-log';
import { index as branchesIndex } from '@/routes/settings/branches';
import { edit as companyEdit } from '@/routes/settings/company';
import { edit as passwordEdit } from '@/routes/settings/password';
import { index as sessionsIndex } from '@/routes/settings/sessions';
import { edit as twoFactorEdit } from '@/routes/settings/two-factor';
import { index as usersIndex } from '@/routes/settings/users';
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
    const { auth, branchContext } = usePage<SharedPageProps>().props;
    const isNrus = companySummary.tax_regime === 'NRUS';

    return (
        <AppLayout
            title="Panel principal"
            subtitle="Núcleo administrativo multisucursal, RBAC y configuración fiscal"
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
                                Contexto y rol activo
                            </CardDescription>
                            <ShieldCheck className="size-4 text-primary" />
                        </div>
                        <CardTitle className="text-xl">
                            {auth.user?.role
                                ? USER_ROLE_LABELS[auth.user.role]
                                : 'Usuario autenticado'}
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-2 text-sm text-muted-foreground">
                        <p>
                            Contexto:{' '}
                            <span className="font-medium text-foreground">
                                {branchContext?.current_branch
                                    ? `${branchContext.current_branch.code} — ${branchContext.current_branch.name}`
                                    : branchContext
                                      ? BRANCH_CONTEXT_MODE_LABELS[
                                            branchContext.mode
                                        ]
                                      : 'Sin contexto'}
                            </span>
                        </p>
                        <div className="flex flex-wrap gap-2 pt-1">
                            {auth.user && (
                                <Badge variant="secondary">
                                    Tope desc.:{' '}
                                    {roundTotal(auth.user.max_discount_percent)}
                                    %
                                </Badge>
                            )}
                            <Badge
                                variant={
                                    auth.user?.two_factor_enabled
                                        ? 'success'
                                        : 'warning'
                                }
                            >
                                {auth.user?.two_factor_enabled
                                    ? '2FA activo'
                                    : '2FA inactivo'}
                            </Badge>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <Card>
                <CardHeader>
                    <CardTitle>Accesos rápidos</CardTitle>
                    <CardDescription>
                        Administra sucursales, personal, seguridad 2FA y
                        auditoría según tus permisos.
                    </CardDescription>
                </CardHeader>
                <CardContent className="flex flex-wrap gap-3">
                    {auth.can.manage_branches && (
                        <Button asChild>
                            <Link href={branchesIndex.url()}>
                                <GitBranch className="size-4" />
                                Sucursales
                            </Link>
                        </Button>
                    )}
                    {auth.can.manage_users && (
                        <Button variant="outline" asChild>
                            <Link href={usersIndex.url()}>
                                <Users className="size-4" />
                                Usuarios y roles
                            </Link>
                        </Button>
                    )}
                    {auth.can.manage_company_settings && (
                        <Button variant="outline" asChild>
                            <Link href={companyEdit.url()}>
                                <Building2 className="size-4" />
                                Empresa y tributos
                            </Link>
                        </Button>
                    )}
                    {auth.can.view_fiscal && (
                        <Button variant="outline" asChild>
                            <Link href={fiscalOverview.url()}>
                                <FileSpreadsheet className="size-4" />
                                Vista fiscal
                            </Link>
                        </Button>
                    )}
                    {auth.can.view_audit_log && (
                        <Button variant="outline" asChild>
                            <Link href={auditLogIndex.url()}>
                                <ScrollText className="size-4" />
                                Bitácora de auditoría
                            </Link>
                        </Button>
                    )}
                    <Button variant="outline" asChild>
                        <Link href={twoFactorEdit.url()}>
                            <ShieldCheck className="size-4" />
                            Seguridad 2FA
                        </Link>
                    </Button>
                    <Button variant="outline" asChild>
                        <Link href={sessionsIndex.url()}>
                            <MonitorSmartphone className="size-4" />
                            Sesiones activas
                        </Link>
                    </Button>
                    <Button variant="outline" asChild>
                        <Link href={passwordEdit.url()}>
                            <KeyRound className="size-4" />
                            Cambiar contraseña
                        </Link>
                    </Button>
                </CardContent>
            </Card>
        </AppLayout>
    );
}
