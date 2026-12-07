import { AlertTriangle, Building2, Eye, FileSpreadsheet } from 'lucide-react';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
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
    ACTIVE_STATUS_LABELS,
    TAX_REGIME_DESCRIPTIONS,
    TAX_REGIME_LABELS,
} from '@/lib/labels';
import type { CurrencyCodeValue, TaxRegimeCode } from '@/types';

type FiscalOverviewProps = {
    isGlobalFiscalScope: boolean;
    companyFiscal: {
        business_name: string;
        trade_name: string;
        ruc: string;
        tax_regime: TaxRegimeCode;
        allows_facturas: boolean;
        discriminates_igv: boolean;
        currency_code: CurrencyCodeValue;
        currency_symbol: string;
    };
    branches: Array<{
        id: number;
        code: string;
        name: string;
        fiscal_address: string;
        ubigeo: string;
        sunat_establishment_code: string;
        is_main: boolean;
        is_active: boolean;
    }>;
    taxRates: Array<{
        id: number;
        code: string;
        name: string;
        rate: string;
        sunat_code: string;
        is_default: boolean;
        is_active: boolean;
    }>;
};

export default function FiscalOverview({
    isGlobalFiscalScope,
    companyFiscal,
    branches,
    taxRates,
}: FiscalOverviewProps) {
    const isNrus = companyFiscal.tax_regime === 'NRUS';

    return (
        <AppLayout
            title="Vista fiscal y tributaria"
            subtitle={
                isGlobalFiscalScope
                    ? 'Consulta consolidada de todas las sucursales (solo lectura)'
                    : 'Consulta tributaria restringida a la sucursal activa (solo lectura)'
            }
        >
            <div className="flex flex-wrap items-center gap-2">
                <Badge variant="outline" className="gap-1.5">
                    <Eye className="size-3.5" />
                    {isGlobalFiscalScope
                        ? 'Vista Fiscal Global (Solo lectura)'
                        : 'Vista Fiscal por Sucursal (Solo lectura)'}
                </Badge>
                <Badge variant="secondary">
                    {TAX_REGIME_LABELS[companyFiscal.tax_regime]}
                </Badge>
            </div>

            {isNrus && (
                <Alert variant="warning">
                    <AlertTriangle />
                    <AlertTitle>Régimen NRUS</AlertTitle>
                    <AlertDescription>
                        El Nuevo RUS bloquea la emisión de Facturas y oculta el
                        IGV estimado referencial.
                    </AlertDescription>
                </Alert>
            )}

            <Card>
                <CardHeader>
                    <CardTitle className="flex items-center gap-2">
                        <Building2 className="size-5 text-primary" />
                        Resumen tributario de la empresa
                    </CardTitle>
                    <CardDescription>
                        {TAX_REGIME_DESCRIPTIONS[companyFiscal.tax_regime]}
                    </CardDescription>
                </CardHeader>
                <CardContent className="grid gap-4 sm:grid-cols-3">
                    <div>
                        <p className="text-xs text-muted-foreground">
                            Razón social
                        </p>
                        <p className="font-medium">
                            {companyFiscal.business_name}
                        </p>
                    </div>
                    <div>
                        <p className="text-xs text-muted-foreground">RUC</p>
                        <p className="font-mono font-medium">
                            {companyFiscal.ruc}
                        </p>
                    </div>
                    <div>
                        <p className="text-xs text-muted-foreground">
                            Facturas / IGV discriminado
                        </p>
                        <p className="font-medium">
                            {companyFiscal.allows_facturas
                                ? 'Permitido'
                                : 'Bloqueado (NRUS)'}
                        </p>
                    </div>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle className="flex items-center gap-2">
                        <FileSpreadsheet className="size-5 text-primary" />
                        Establecimientos SUNAT en alcance ({branches.length})
                    </CardTitle>
                    <CardDescription>
                        Direcciones fiscales, códigos de establecimiento anexo y
                        UBIGEO habilitados en este ámbito.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full text-left text-sm">
                            <thead className="border-b bg-muted/50 text-xs text-muted-foreground uppercase">
                                <tr>
                                    <th className="px-4 py-3">Código</th>
                                    <th className="px-4 py-3">Sucursal</th>
                                    <th className="px-4 py-3">Estab. SUNAT</th>
                                    <th className="px-4 py-3">UBIGEO</th>
                                    <th className="px-4 py-3">
                                        Dirección fiscal
                                    </th>
                                    <th className="px-4 py-3">Estado</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {branches.map((branch) => (
                                    <tr key={branch.id}>
                                        <td className="px-4 py-3 font-mono text-xs font-semibold">
                                            {branch.code}
                                        </td>
                                        <td className="px-4 py-3 font-medium">
                                            {branch.name}{' '}
                                            {branch.is_main && (
                                                <Badge variant="default">
                                                    Principal
                                                </Badge>
                                            )}
                                        </td>
                                        <td className="px-4 py-3 font-mono">
                                            {branch.sunat_establishment_code}
                                        </td>
                                        <td className="px-4 py-3 font-mono text-xs">
                                            {branch.ubigeo}
                                        </td>
                                        <td className="px-4 py-3 text-muted-foreground">
                                            {branch.fiscal_address}
                                        </td>
                                        <td className="px-4 py-3">
                                            <Badge
                                                variant={
                                                    branch.is_active
                                                        ? 'success'
                                                        : 'secondary'
                                                }
                                            >
                                                {branch.is_active
                                                    ? ACTIVE_STATUS_LABELS.active
                                                    : ACTIVE_STATUS_LABELS.inactive}
                                            </Badge>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </CardContent>
            </Card>

            {!isNrus && (
                <Card>
                    <CardHeader>
                        <CardTitle>Tasas tributarias configuradas</CardTitle>
                        <CardDescription>
                            IGV estimado (referencial — no sustituye declaración
                            SUNAT).
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <div className="flex flex-wrap gap-3">
                            {taxRates.map((rate) => (
                                <div
                                    key={rate.id}
                                    className="rounded-lg border bg-muted/30 px-4 py-2.5 text-sm"
                                >
                                    <p className="font-semibold">
                                        {rate.name}{' '}
                                        <span className="font-mono text-xs text-muted-foreground">
                                            ({rate.code})
                                        </span>
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        Tasa: {roundTotal(rate.rate)}% · SUNAT:{' '}
                                        {rate.sunat_code}
                                    </p>
                                </div>
                            ))}
                        </div>
                    </CardContent>
                </Card>
            )}
        </AppLayout>
    );
}
