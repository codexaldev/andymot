import { Link, router, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    Banknote,
    BellRing,
    Boxes,
    Building2,
    Calendar,
    ClipboardCheck,
    CreditCard,
    Receipt,
    ShieldCheck,
    TrendingUp,
    Wallet,
    Wrench,
} from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import {
    Bar,
    BarChart,
    CartesianGrid,
    Cell,
    Legend,
    Line,
    LineChart,
    Pie,
    PieChart,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';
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
import { ChartContainer } from '@/components/ui/chart';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { CHRISTMAS_THEME_ENABLED } from '@/config/theme';
import { AppLayout } from '@/layouts/app-layout';
import { formatMoney, roundTotal } from '@/lib/decimal';
import {
    BRANCH_CONTEXT_MODE_LABELS,
    PAYMENT_METHOD_LABELS,
    TAX_REGIME_LABELS,
    USER_ROLE_LABELS,
} from '@/lib/labels';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import { index as accountsPayableIndex } from '@/routes/accounts-payable';
import { index as accountsReceivableIndex } from '@/routes/accounts-receivable';
import { index as cashRegistersIndex } from '@/routes/cash-registers';
import { index as commissionsIndex } from '@/routes/commissions';
import { index as inventoryIndex } from '@/routes/inventory';
import { index as remindersIndex } from '@/routes/reminders';
import { index as serviceOrdersIndex } from '@/routes/service-orders';
import type {
    CurrencyCodeValue,
    DashboardMetrics,
    PaymentMethodCode,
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
    metrics: DashboardMetrics;
};

const PIE_COLORS = ['#1d4ed8', '#f59e0b', '#10b981', '#8b5cf6', '#ef4444'];

export default function Dashboard({
    companySummary,
    defaultTaxRate,
    metrics,
}: DashboardProps) {
    const { auth, branchContext } = usePage<SharedPageProps>().props;
    const isNrus = companySummary.tax_regime === 'NRUS';
    const currency = companySummary.currency_symbol;

    const [dateFrom, setDateFrom] = useState(metrics.filters.date_from);
    const [dateTo, setDateTo] = useState(metrics.filters.date_to);

    function handleFilterSubmit(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        router.get(
            dashboard.url(),
            {
                date_from: dateFrom,
                date_to: dateTo,
            },
            {
                preserveState: true,
                preserveScroll: true,
            },
        );
    }

    const paymentConditionData = [
        {
            name: 'Contado / Pagado',
            value: metrics.charts.payment_mix.cash_condition,
        },
        {
            name: 'Crédito',
            value: metrics.charts.payment_mix.credit_condition,
        },
    ];

    const paymentMethodsData = metrics.charts.payment_mix.methods.map(
        (item) => ({
            method:
                PAYMENT_METHOD_LABELS[item.method as PaymentMethodCode] ??
                item.method,
            amount: item.amount,
        }),
    );

    const partsVsLaborData = [
        {
            name: 'Repuestos',
            monto: Number(metrics.charts.parts_vs_labor.parts_total),
        },
        {
            name: 'Mano de Obra',
            monto: Number(metrics.charts.parts_vs_labor.labor_total),
        },
    ];

    return (
        <AppLayout
            title="Panel principal"
            subtitle="Indicadores operativos, financieros y tributarios en tiempo real"
        >
            {/* Header context & date filter */}
            <div
                className={cn(
                    'flex flex-wrap items-end justify-between gap-4 border bg-card p-4',
                    CHRISTMAS_THEME_ENABLED
                        ? 'rounded-2xl border-0 bg-white p-5 shadow-lg'
                        : 'rounded-lg',
                )}
            >
                <div className="space-y-1">
                    <div className="flex flex-wrap items-center gap-2">
                        <Badge variant="outline" className="gap-1.5">
                            <Building2 className="size-3.5" />
                            {companySummary.trade_name} (RUC{' '}
                            {companySummary.ruc})
                        </Badge>
                        <Badge variant="secondary">
                            {TAX_REGIME_LABELS[companySummary.tax_regime]}
                        </Badge>
                        {defaultTaxRate && !isNrus && (
                            <Badge variant="outline">
                                {defaultTaxRate.name}{' '}
                                {roundTotal(defaultTaxRate.rate)}%
                            </Badge>
                        )}
                        <Badge variant="outline" className="gap-1">
                            <ShieldCheck className="size-3.5" />
                            {auth.user?.role
                                ? USER_ROLE_LABELS[auth.user.role]
                                : 'Usuario'}{' '}
                            —{' '}
                            {branchContext?.current_branch
                                ? `${branchContext.current_branch.code} (${branchContext.current_branch.name})`
                                : branchContext
                                  ? BRANCH_CONTEXT_MODE_LABELS[
                                        branchContext.mode
                                    ]
                                  : 'Sin contexto'}
                        </Badge>
                    </div>
                    <p className="text-xs text-muted-foreground">
                        Período analizado: {metrics.filters.date_from} al{' '}
                        {metrics.filters.date_to}
                        {metrics.filters.is_global
                            ? ' (Todo — todas las sucursales)'
                            : ''}
                    </p>
                </div>

                <form
                    onSubmit={handleFilterSubmit}
                    className="flex flex-wrap items-end gap-2"
                >
                    <div className="space-y-1">
                        <Label htmlFor="dash_date_from" className="text-xs">
                            Desde
                        </Label>
                        <Input
                            id="dash_date_from"
                            type="date"
                            value={dateFrom}
                            onChange={(e) => setDateFrom(e.target.value)}
                            className={cn(
                                'h-9 w-36',
                                CHRISTMAS_THEME_ENABLED &&
                                    'rounded-xl border-slate-200 focus-visible:border-[#d4a853] focus-visible:ring-[#d4a853]/35',
                            )}
                        />
                    </div>
                    <div className="space-y-1">
                        <Label htmlFor="dash_date_to" className="text-xs">
                            Hasta
                        </Label>
                        <Input
                            id="dash_date_to"
                            type="date"
                            value={dateTo}
                            onChange={(e) => setDateTo(e.target.value)}
                            className={cn(
                                'h-9 w-36',
                                CHRISTMAS_THEME_ENABLED &&
                                    'rounded-xl border-slate-200 focus-visible:border-[#d4a853] focus-visible:ring-[#d4a853]/35',
                            )}
                        />
                    </div>
                    <Button
                        type="submit"
                        size="sm"
                        className={cn(
                            'h-9',
                            CHRISTMAS_THEME_ENABLED &&
                                'rounded-xl bg-[#b91c1c] px-4 font-semibold text-white shadow-sm hover:bg-[#991b1b] hover:opacity-100 focus-visible:border-[#d4a853] focus-visible:ring-[#d4a853]/40',
                        )}
                    >
                        <Calendar className="size-4" />
                        Filtrar
                    </Button>
                </form>
            </div>

            {isNrus && (
                <Alert variant="warning">
                    <AlertTriangle />
                    <AlertTitle>Régimen tributario NRUS activo</AlertTitle>
                    <AlertDescription>
                        En el Nuevo RUS solo se emiten boletas y notas de venta
                        con totales finales directos.
                    </AlertDescription>
                </Alert>
            )}

            {/* Operational KPIs */}
            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <Card
                    className={cn(
                        CHRISTMAS_THEME_ENABLED &&
                            'rounded-2xl border-0 bg-white shadow-lg',
                    )}
                >
                    <CardHeader className="pb-2">
                        <div className="flex items-center justify-between">
                            <CardDescription>
                                Mototaxis en patio
                            </CardDescription>
                            <Wrench className="size-4 text-primary" />
                        </div>
                        <CardTitle className="text-2xl">
                            {metrics.kpis.in_patio_count}
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="flex items-center justify-between text-xs text-muted-foreground">
                        <span>
                            Listas para entrega:{' '}
                            <strong className="text-emerald-600">
                                {metrics.kpis.ready_count}
                            </strong>
                        </span>
                        {auth.can.view_service_orders && (
                            <Link
                                href={serviceOrdersIndex.url()}
                                className={
                                    CHRISTMAS_THEME_ENABLED
                                        ? 'font-medium text-[#0e5c3e] hover:text-[#116140] hover:underline'
                                        : 'text-primary hover:underline'
                                }
                            >
                                Ver patio
                            </Link>
                        )}
                    </CardContent>
                </Card>

                <Card
                    className={cn(
                        CHRISTMAS_THEME_ENABLED &&
                            'rounded-2xl border-0 bg-white shadow-lg',
                    )}
                >
                    <CardHeader className="pb-2">
                        <div className="flex items-center justify-between">
                            <CardDescription>
                                Stock bajo / crítico
                            </CardDescription>
                            <Boxes className="size-4 text-amber-600" />
                        </div>
                        <CardTitle className="text-2xl">
                            {metrics.kpis.low_stock_count}
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="flex items-center justify-between text-xs text-muted-foreground">
                        <span>Repuestos en mínimo o agotados</span>
                        {auth.can.view_inventory && (
                            <Link
                                href={inventoryIndex.url()}
                                className={
                                    CHRISTMAS_THEME_ENABLED
                                        ? 'font-medium text-[#0e5c3e] hover:text-[#116140] hover:underline'
                                        : 'text-primary hover:underline'
                                }
                            >
                                Inventario
                            </Link>
                        )}
                    </CardContent>
                </Card>

                <Card
                    className={cn(
                        CHRISTMAS_THEME_ENABLED &&
                            'rounded-2xl border-0 bg-white shadow-lg',
                    )}
                >
                    <CardHeader className="pb-2">
                        <div className="flex items-center justify-between">
                            <CardDescription>
                                Recordatorios vencidos
                            </CardDescription>
                            <BellRing className="size-4 text-primary" />
                        </div>
                        <CardTitle className="text-2xl">
                            {metrics.kpis.overdue_reminders_count}
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="flex items-center justify-between text-xs text-muted-foreground">
                        <span>Mantenimientos pendientes</span>
                        {auth.can.view_reminders && (
                            <Link
                                href={remindersIndex.url()}
                                className={
                                    CHRISTMAS_THEME_ENABLED
                                        ? 'font-medium text-[#0e5c3e] hover:text-[#116140] hover:underline'
                                        : 'text-primary hover:underline'
                                }
                            >
                                Bandeja
                            </Link>
                        )}
                    </CardContent>
                </Card>

                <Card
                    className={cn(
                        CHRISTMAS_THEME_ENABLED &&
                            'rounded-2xl border-0 bg-white shadow-lg',
                    )}
                >
                    <CardHeader className="pb-2">
                        <div className="flex items-center justify-between">
                            <CardDescription>Caja del día</CardDescription>
                            <Banknote className="size-4 text-emerald-600" />
                        </div>
                        <CardTitle className="text-2xl">
                            {formatMoney(
                                metrics.kpis.today_cash_balance,
                                currency,
                            )}
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="flex items-center justify-between text-xs text-muted-foreground">
                        <span>
                            Ingresos hoy:{' '}
                            {formatMoney(
                                metrics.kpis.today_cash_inflows,
                                currency,
                            )}
                        </span>
                        {auth.can.view_cash_registers && (
                            <Link
                                href={cashRegistersIndex.url()}
                                className={
                                    CHRISTMAS_THEME_ENABLED
                                        ? 'font-medium text-[#0e5c3e] hover:text-[#116140] hover:underline'
                                        : 'text-primary hover:underline'
                                }
                            >
                                Ver caja
                            </Link>
                        )}
                    </CardContent>
                </Card>
            </div>

            {/* Financial KPIs + Referential IGV (hidden in NRUS) */}
            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <Card
                    className={cn(
                        CHRISTMAS_THEME_ENABLED &&
                            'rounded-2xl border-0 bg-white shadow-lg',
                    )}
                >
                    <CardHeader className="pb-2">
                        <div className="flex items-center justify-between">
                            <CardDescription>
                                Ventas netas del período
                            </CardDescription>
                            <TrendingUp className="size-4 text-primary" />
                        </div>
                        <CardTitle className="text-2xl">
                            {formatMoney(metrics.kpis.sales_total, currency)}
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="text-xs text-muted-foreground">
                        Comprobantes emitidos descontando Notas de Crédito
                    </CardContent>
                </Card>

                <Card
                    className={cn(
                        CHRISTMAS_THEME_ENABLED &&
                            'rounded-2xl border-0 bg-white shadow-lg',
                    )}
                >
                    <CardHeader className="pb-2">
                        <div className="flex items-center justify-between">
                            <CardDescription>
                                Cuentas por cobrar (CxC)
                            </CardDescription>
                            <Wallet className="size-4 text-amber-600" />
                        </div>
                        <CardTitle className="text-2xl">
                            {formatMoney(
                                metrics.kpis.receivables_total,
                                currency,
                            )}
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="flex items-center justify-between text-xs text-muted-foreground">
                        <span>Saldo vivo pendiente</span>
                        {auth.can.view_receivables && (
                            <Link
                                href={accountsReceivableIndex.url()}
                                className={
                                    CHRISTMAS_THEME_ENABLED
                                        ? 'font-medium text-[#b91c1c] hover:text-[#991b1b] hover:underline'
                                        : 'text-primary hover:underline'
                                }
                            >
                                Gestionar
                            </Link>
                        )}
                    </CardContent>
                </Card>

                <Card
                    className={cn(
                        CHRISTMAS_THEME_ENABLED &&
                            'rounded-2xl border-0 bg-white shadow-lg',
                    )}
                >
                    <CardHeader className="pb-2">
                        <div className="flex items-center justify-between">
                            <CardDescription>
                                Cuentas por pagar (CxP)
                            </CardDescription>
                            <Receipt className="size-4 text-destructive" />
                        </div>
                        <CardTitle className="text-2xl">
                            {formatMoney(metrics.kpis.payables_total, currency)}
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="flex items-center justify-between text-xs text-muted-foreground">
                        <span>Deuda viva a proveedores</span>
                        {auth.can.view_payables && (
                            <Link
                                href={accountsPayableIndex.url()}
                                className={
                                    CHRISTMAS_THEME_ENABLED
                                        ? 'font-medium text-[#b91c1c] hover:text-[#991b1b] hover:underline'
                                        : 'text-primary hover:underline'
                                }
                            >
                                Gestionar
                            </Link>
                        )}
                    </CardContent>
                </Card>
            </div>

            {/* Charts Grid */}
            <div className="grid gap-4 lg:grid-cols-2">
                {/* 1. Sales Evolution by Document Type */}
                <Card
                    className={cn(
                        CHRISTMAS_THEME_ENABLED &&
                            'rounded-2xl border-0 bg-white shadow-lg',
                    )}
                >
                    <CardHeader>
                        <CardTitle className="text-base">
                            Evolución de ventas por comprobante
                        </CardTitle>
                        <CardDescription>
                            Boletas, Facturas y Notas de Venta internas emitidas
                            en el período
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        {metrics.charts.sales_evolution.length === 0 ? (
                            <p className="py-12 text-center text-sm text-muted-foreground">
                                Sin ventas registradas en el rango seleccionado.
                            </p>
                        ) : (
                            <ChartContainer config={{}}>
                                <LineChart
                                    data={metrics.charts.sales_evolution}
                                >
                                    <CartesianGrid strokeDasharray="3 3" />
                                    <XAxis dataKey="label" />
                                    <YAxis />
                                    <Tooltip />
                                    <Legend />
                                    <Line
                                        type="monotone"
                                        dataKey="boleta"
                                        name="Boletas"
                                        stroke="#1d4ed8"
                                        strokeWidth={2}
                                    />
                                    <Line
                                        type="monotone"
                                        dataKey="factura"
                                        name="Facturas"
                                        stroke="#10b981"
                                        strokeWidth={2}
                                    />
                                    <Line
                                        type="monotone"
                                        dataKey="internal_sale_note"
                                        name="Notas internas (NV)"
                                        stroke="#f59e0b"
                                        strokeWidth={2}
                                    />
                                </LineChart>
                            </ChartContainer>
                        )}
                    </CardContent>
                </Card>

                {/* 2. Paid vs Credit & Payment Methods */}
                <Card
                    className={cn(
                        CHRISTMAS_THEME_ENABLED &&
                            'rounded-2xl border-0 bg-white shadow-lg',
                    )}
                >
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2 text-base">
                            <CreditCard className="size-4 text-primary" />
                            Contado vs. Crédito y medios de pago
                        </CardTitle>
                        <CardDescription>
                            Distribución de condición comercial e ingresos por
                            medio de pago
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid gap-4 md:grid-cols-2">
                        <ChartContainer config={{}} className="h-[220px]">
                            <PieChart>
                                <Pie
                                    data={paymentConditionData}
                                    dataKey="value"
                                    nameKey="name"
                                    cx="50%"
                                    cy="50%"
                                    outerRadius={70}
                                    label
                                >
                                    {paymentConditionData.map((entry, idx) => (
                                        <Cell
                                            key={entry.name}
                                            fill={
                                                PIE_COLORS[
                                                    idx % PIE_COLORS.length
                                                ]
                                            }
                                        />
                                    ))}
                                </Pie>
                                <Tooltip />
                                <Legend />
                            </PieChart>
                        </ChartContainer>

                        <ChartContainer config={{}} className="h-[220px]">
                            <BarChart data={paymentMethodsData}>
                                <CartesianGrid strokeDasharray="3 3" />
                                <XAxis dataKey="method" />
                                <YAxis />
                                <Tooltip />
                                <Bar
                                    dataKey="amount"
                                    name="Cobrado (S/)"
                                    fill="#1d4ed8"
                                    radius={[4, 4, 0, 0]}
                                />
                            </BarChart>
                        </ChartContainer>
                    </CardContent>
                </Card>

                {/* 3. Parts vs Labor (with Profit ONLY for general_admin) */}
                <Card
                    className={cn(
                        CHRISTMAS_THEME_ENABLED &&
                            'rounded-2xl border-0 bg-white shadow-lg',
                    )}
                >
                    <CardHeader>
                        <CardTitle className="text-base">
                            Repuestos vs. Mano de Obra
                        </CardTitle>
                        <CardDescription>
                            Comparativo de facturación del período
                            {metrics.charts.parts_vs_labor.can_view_profit
                                ? ' con costo interno y utilidad estimada (solo Administrador General)'
                                : ''}
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <ChartContainer config={{}} className="h-[210px]">
                            <BarChart data={partsVsLaborData}>
                                <CartesianGrid strokeDasharray="3 3" />
                                <XAxis dataKey="name" />
                                <YAxis />
                                <Tooltip />
                                <Bar
                                    dataKey="monto"
                                    name="Facturado (S/)"
                                    fill="#10b981"
                                    radius={[4, 4, 0, 0]}
                                />
                            </BarChart>
                        </ChartContainer>

                        <div className="grid grid-cols-2 gap-2 text-xs sm:grid-cols-4">
                            <div className="rounded-md border p-2">
                                <p className="text-muted-foreground">
                                    Repuestos
                                </p>
                                <p className="font-semibold">
                                    {formatMoney(
                                        metrics.charts.parts_vs_labor
                                            .parts_total,
                                        currency,
                                    )}
                                </p>
                            </div>
                            <div className="rounded-md border p-2">
                                <p className="text-muted-foreground">
                                    Mano de obra
                                </p>
                                <p className="font-semibold">
                                    {formatMoney(
                                        metrics.charts.parts_vs_labor
                                            .labor_total,
                                        currency,
                                    )}
                                </p>
                            </div>
                            {metrics.charts.parts_vs_labor.can_view_profit &&
                                metrics.charts.parts_vs_labor
                                    .internal_cost_total !== null &&
                                metrics.charts.parts_vs_labor
                                    .estimated_profit !== null && (
                                    <>
                                        <div className="rounded-md border p-2">
                                            <p className="text-muted-foreground">
                                                Costo interno
                                            </p>
                                            <p className="font-semibold">
                                                {formatMoney(
                                                    metrics.charts
                                                        .parts_vs_labor
                                                        .internal_cost_total,
                                                    currency,
                                                )}
                                            </p>
                                        </div>
                                        <div className="rounded-md border border-emerald-500/40 bg-emerald-500/5 p-2">
                                            <p className="text-muted-foreground">
                                                Utilidad estimada
                                            </p>
                                            <p className="font-semibold text-emerald-700">
                                                {formatMoney(
                                                    metrics.charts
                                                        .parts_vs_labor
                                                        .estimated_profit,
                                                    currency,
                                                )}
                                            </p>
                                        </div>
                                    </>
                                )}
                        </div>
                    </CardContent>
                </Card>

                {/* 4. Mechanic Performance */}
                <Card
                    className={cn(
                        CHRISTMAS_THEME_ENABLED &&
                            'rounded-2xl border-0 bg-white shadow-lg',
                    )}
                >
                    <CardHeader className="flex flex-row items-center justify-between">
                        <div>
                            <CardTitle className="text-base">
                                Rendimiento por mecánico
                            </CardTitle>
                            <CardDescription>
                                Mano de obra facturada y comisiones netas del
                                período
                            </CardDescription>
                        </div>
                        {auth.can.view_commissions && (
                            <Button variant="outline" size="sm" asChild>
                                <Link href={commissionsIndex.url()}>
                                    <ClipboardCheck className="size-4" />
                                    Ver comisiones
                                </Link>
                            </Button>
                        )}
                    </CardHeader>
                    <CardContent>
                        {metrics.charts.mechanic_performance.length === 0 ? (
                            <p className="py-12 text-center text-sm text-muted-foreground">
                                Sin mano de obra facturada por mecánico en este
                                período.
                            </p>
                        ) : (
                            <ChartContainer config={{}}>
                                <BarChart
                                    data={metrics.charts.mechanic_performance}
                                >
                                    <CartesianGrid strokeDasharray="3 3" />
                                    <XAxis dataKey="employee_name" />
                                    <YAxis />
                                    <Tooltip />
                                    <Legend />
                                    <Bar
                                        dataKey="labor_total"
                                        name="Mano de obra (S/)"
                                        fill="#1d4ed8"
                                        radius={[4, 4, 0, 0]}
                                    />
                                    <Bar
                                        dataKey="commission_total"
                                        name="Comisión neta (S/)"
                                        fill="#8b5cf6"
                                        radius={[4, 4, 0, 0]}
                                    />
                                </BarChart>
                            </ChartContainer>
                        )}
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
