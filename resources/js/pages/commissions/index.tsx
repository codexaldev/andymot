import { Link, router } from '@inertiajs/react';
import { Award, Filter } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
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
import { AppLayout } from '@/layouts/app-layout';
import { formatMoney } from '@/lib/decimal';
import {
    COMMISSION_ACCRUAL_MODE_LABELS,
    COMMISSION_ENTRY_TYPE_LABELS,
    COMMISSION_TYPE_LABELS,
} from '@/lib/labels';
import { index as commissionsIndex } from '@/routes/commissions';
import { show as invoicesShow } from '@/routes/invoices';
import { show as serviceOrdersShow } from '@/routes/service-orders';
import type {
    CommissionAccrualModeCode,
    CommissionEntryTypeCode,
    CommissionTypeCode,
    PaginatedData,
} from '@/types';

type CommissionRow = {
    id: number;
    branch_name: string;
    employee_name: string;
    order_code: string;
    service_order_id: number;
    invoice_id: number;
    invoice_number: string;
    item_description: string;
    entry_type: CommissionEntryTypeCode;
    commission_type: CommissionTypeCode;
    commission_rate_or_value: string;
    labor_base_amount: string;
    collected_ratio: string;
    commission_amount: string;
    occurred_at: string;
    notes: string | null;
};

type CommissionsPageProps = {
    commissions: PaginatedData<CommissionRow>;
    employeeSummaries: Array<{
        employee_id: number;
        full_name: string;
        specialty: string;
        accrued_total: string;
        reversed_total: string;
        net_total: string;
    }>;
    totals: {
        accrued: string;
        reversed: string;
        net: string;
    };
    employees: Array<{
        id: number;
        full_name: string;
        commission_type: CommissionTypeCode;
        commission_value: string;
    }>;
    accrualMode: CommissionAccrualModeCode;
    currencySymbol: string;
    filters: {
        employee_id: string;
        entry_type: string;
        date_from: string;
        date_to: string;
    };
};

export default function CommissionsIndex({
    commissions,
    employeeSummaries,
    totals,
    employees,
    accrualMode,
    currencySymbol,
    filters,
}: CommissionsPageProps) {
    const [employeeId, setEmployeeId] = useState(filters.employee_id || 'all');
    const [entryType, setEntryType] = useState(filters.entry_type || 'all');
    const [dateFrom, setDateFrom] = useState(filters.date_from);
    const [dateTo, setDateTo] = useState(filters.date_to);

    function handleFilter(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        router.get(
            commissionsIndex.url(),
            {
                employee_id: employeeId === 'all' ? '' : employeeId,
                entry_type: entryType === 'all' ? '' : entryType,
                date_from: dateFrom,
                date_to: dateTo,
            },
            { preserveState: true },
        );
    }

    return (
        <AppLayout
            title="Comisiones de mecánicos"
            subtitle={`Libro inmutable de comisiones sobre mano de obra — Regla activa: ${COMMISSION_ACCRUAL_MODE_LABELS[accrualMode]}`}
        >
            <div className="grid gap-4 sm:grid-cols-3">
                <Card>
                    <CardHeader className="pb-2">
                        <CardDescription>Total devengado (+)</CardDescription>
                        <CardTitle className="text-2xl text-emerald-700">
                            {formatMoney(totals.accrued, currencySymbol)}
                        </CardTitle>
                    </CardHeader>
                </Card>
                <Card>
                    <CardHeader className="pb-2">
                        <CardDescription>
                            Reversas compensatorias (−)
                        </CardDescription>
                        <CardTitle className="text-2xl text-destructive">
                            {formatMoney(totals.reversed, currencySymbol)}
                        </CardTitle>
                    </CardHeader>
                </Card>
                <Card>
                    <CardHeader className="pb-2">
                        <CardDescription>Comisión neta a pagar</CardDescription>
                        <CardTitle className="text-2xl">
                            {formatMoney(totals.net, currencySymbol)}
                        </CardTitle>
                    </CardHeader>
                </Card>
            </div>

            <Card>
                <CardHeader>
                    <CardTitle className="flex items-center gap-2 text-base">
                        <Filter className="size-4" />
                        Filtros del reporte
                    </CardTitle>
                </CardHeader>
                <CardContent>
                    <form
                        onSubmit={handleFilter}
                        className="grid gap-3 sm:grid-cols-2 lg:grid-cols-5"
                    >
                        <div className="space-y-1">
                            <Label>Mecánico</Label>
                            <Select
                                value={employeeId}
                                onValueChange={setEmployeeId}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Todos" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">Todos</SelectItem>
                                    {employees.map((emp) => (
                                        <SelectItem
                                            key={emp.id}
                                            value={String(emp.id)}
                                        >
                                            {emp.full_name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="space-y-1">
                            <Label>Tipo de asiento</Label>
                            <Select
                                value={entryType}
                                onValueChange={setEntryType}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Todos" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">Todos</SelectItem>
                                    <SelectItem value="accrual">
                                        Devengo (+)
                                    </SelectItem>
                                    <SelectItem value="reversal">
                                        Reversa (−)
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="space-y-1">
                            <Label htmlFor="comm_from">Desde</Label>
                            <Input
                                id="comm_from"
                                type="date"
                                value={dateFrom}
                                onChange={(e) => setDateFrom(e.target.value)}
                            />
                        </div>

                        <div className="space-y-1">
                            <Label htmlFor="comm_to">Hasta</Label>
                            <Input
                                id="comm_to"
                                type="date"
                                value={dateTo}
                                onChange={(e) => setDateTo(e.target.value)}
                            />
                        </div>

                        <div className="flex items-end">
                            <Button type="submit" className="w-full">
                                Aplicar filtros
                            </Button>
                        </div>
                    </form>
                </CardContent>
            </Card>

            {employeeSummaries.length > 0 && (
                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2 text-base">
                            <Award className="size-4 text-primary" />
                            Resumen neto por mecánico
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead>
                                <tr className="border-b text-xs text-muted-foreground">
                                    <th className="py-2 pr-3">Mecánico</th>
                                    <th className="py-2 pr-3 text-right">
                                        Devengado
                                    </th>
                                    <th className="py-2 pr-3 text-right">
                                        Reversas
                                    </th>
                                    <th className="py-2 text-right">Neto</th>
                                </tr>
                            </thead>
                            <tbody>
                                {employeeSummaries.map((row) => (
                                    <tr
                                        key={row.employee_id}
                                        className="border-b last:border-0"
                                    >
                                        <td className="py-2 pr-3 font-medium">
                                            {row.full_name}
                                        </td>
                                        <td className="py-2 pr-3 text-right text-emerald-700">
                                            {formatMoney(
                                                row.accrued_total,
                                                currencySymbol,
                                            )}
                                        </td>
                                        <td className="py-2 pr-3 text-right text-destructive">
                                            {formatMoney(
                                                row.reversed_total,
                                                currencySymbol,
                                            )}
                                        </td>
                                        <td className="py-2 text-right font-semibold">
                                            {formatMoney(
                                                row.net_total,
                                                currencySymbol,
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </CardContent>
                </Card>
            )}

            <Card>
                <CardHeader>
                    <CardTitle className="text-base">
                        Asientos inmutables de comisiones
                    </CardTitle>
                    <CardDescription>
                        Las anulaciones y notas de crédito generan asientos
                        compensatorios negativos sin borrar el historial.
                    </CardDescription>
                </CardHeader>
                <CardContent className="overflow-x-auto">
                    {commissions.data.length === 0 ? (
                        <p className="py-8 text-center text-sm text-muted-foreground">
                            No hay asientos de comisiones con los filtros
                            actuales.
                        </p>
                    ) : (
                        <table className="w-full text-left text-xs">
                            <thead>
                                <tr className="border-b text-muted-foreground">
                                    <th className="py-2 pr-3">Fecha</th>
                                    <th className="py-2 pr-3">Mecánico</th>
                                    <th className="py-2 pr-3">Orden / Doc.</th>
                                    <th className="py-2 pr-3">Servicio</th>
                                    <th className="py-2 pr-3">Tipo</th>
                                    <th className="py-2 pr-3 text-right">
                                        Base M.O.
                                    </th>
                                    <th className="py-2 text-right">
                                        Comisión
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {commissions.data.map((entry) => (
                                    <tr
                                        key={entry.id}
                                        className="border-b last:border-0"
                                    >
                                        <td className="py-2 pr-3 whitespace-nowrap">
                                            {entry.occurred_at}
                                        </td>
                                        <td className="py-2 pr-3 font-medium">
                                            {entry.employee_name}
                                        </td>
                                        <td className="py-2 pr-3">
                                            <div className="flex flex-col">
                                                <Link
                                                    href={serviceOrdersShow.url(
                                                        {
                                                            serviceOrder:
                                                                entry.service_order_id,
                                                        },
                                                    )}
                                                    className="text-primary hover:underline"
                                                >
                                                    {entry.order_code}
                                                </Link>
                                                <Link
                                                    href={invoicesShow.url({
                                                        invoice:
                                                            entry.invoice_id,
                                                    })}
                                                    className="font-mono text-[11px] text-muted-foreground hover:underline"
                                                >
                                                    {entry.invoice_number}
                                                </Link>
                                            </div>
                                        </td>
                                        <td className="py-2 pr-3">
                                            <p>{entry.item_description}</p>
                                            <p className="text-[11px] text-muted-foreground">
                                                {
                                                    COMMISSION_TYPE_LABELS[
                                                        entry.commission_type
                                                    ]
                                                }{' '}
                                                (
                                                {entry.commission_rate_or_value}
                                                )
                                            </p>
                                        </td>
                                        <td className="py-2 pr-3">
                                            <Badge
                                                variant={
                                                    entry.entry_type ===
                                                    'accrual'
                                                        ? 'success'
                                                        : 'destructive'
                                                }
                                            >
                                                {
                                                    COMMISSION_ENTRY_TYPE_LABELS[
                                                        entry.entry_type
                                                    ]
                                                }
                                            </Badge>
                                        </td>
                                        <td className="py-2 pr-3 text-right">
                                            {formatMoney(
                                                entry.labor_base_amount,
                                                currencySymbol,
                                            )}
                                        </td>
                                        <td
                                            className={`py-2 text-right font-semibold ${
                                                entry.entry_type === 'reversal'
                                                    ? 'text-destructive'
                                                    : 'text-emerald-700'
                                            }`}
                                        >
                                            {formatMoney(
                                                entry.commission_amount,
                                                currencySymbol,
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    )}
                </CardContent>
            </Card>
        </AppLayout>
    );
}
