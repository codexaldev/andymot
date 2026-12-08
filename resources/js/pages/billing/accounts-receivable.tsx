import { Link, router, useForm } from '@inertiajs/react';
import {
    AlertTriangle,
    CalendarClock,
    Eye,
    Plus,
    Search,
    Wallet,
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
import { Textarea } from '@/components/ui/textarea';
import { AppLayout } from '@/layouts/app-layout';
import { formatMoney } from '@/lib/decimal';
import {
    INVOICE_ORIGIN_LABELS,
    INVOICE_PAYMENT_STATUS_LABELS,
    PAYMENT_METHOD_LABELS,
} from '@/lib/labels';
import { index as receivablesIndex } from '@/routes/accounts-receivable';
import { store as paymentsCustomerStore } from '@/routes/payments/customer';
import type {
    BankOption,
    PaymentMethodCode,
    ReceivableRow,
    YapeAccountOption,
} from '@/types';

type AccountsReceivablePageProps = {
    receivables: ReceivableRow[];
    kpis: {
        total_receivable: string;
        overdue_total: string;
        overdue_count: number;
        due_soon_count: number;
        open_count: number;
    };
    banks: BankOption[];
    yapeAccounts: YapeAccountOption[];
    canRecordPayment: boolean;
    filters: {
        search: string;
        overdue: boolean;
    };
};

const PAYMENT_METHODS: readonly PaymentMethodCode[] = [
    'cash',
    'yape',
    'plin',
    'bank_transfer',
    'card',
];

export default function AccountsReceivableIndex({
    receivables,
    kpis,
    banks,
    yapeAccounts,
    canRecordPayment,
    filters,
}: AccountsReceivablePageProps) {
    const [search, setSearch] = useState(filters.search);
    const [onlyOverdue, setOnlyOverdue] = useState(filters.overdue);
    const [payTarget, setPayTarget] = useState<ReceivableRow | null>(null);

    const payForm = useForm({
        payment_method: 'cash' as PaymentMethodCode,
        bank_id: banks[0] ? String(banks[0].id) : '',
        yape_account_id: yapeAccounts[0] ? String(yapeAccounts[0].id) : '',
        amount: '',
        reference_number: '',
        notes: '',
    });

    function applyFilter(nextOverdue?: boolean): void {
        const overdueFlag = nextOverdue ?? onlyOverdue;
        const query: Record<string, string> = {};
        if (search.trim() !== '') {
            query.search = search.trim();
        }
        if (overdueFlag) {
            query.overdue = '1';
        }
        router.get(
            receivablesIndex.url({ query }),
            {},
            { preserveState: true, replace: true },
        );
    }

    function openPayDialog(row: ReceivableRow): void {
        setPayTarget(row);
        payForm.setData({
            payment_method: 'cash',
            bank_id: banks[0] ? String(banks[0].id) : '',
            yape_account_id: yapeAccounts[0] ? String(yapeAccounts[0].id) : '',
            amount: row.balance_due,
            reference_number: '',
            notes: '',
        });
        payForm.clearErrors();
    }

    function submitPayment(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        if (!payTarget) {
            return;
        }

        payForm.transform((data) => ({
            client_id: payTarget.client_id,
            payment_method: data.payment_method,
            bank_id:
                data.payment_method === 'bank_transfer' && data.bank_id !== ''
                    ? Number(data.bank_id)
                    : null,
            yape_account_id:
                (data.payment_method === 'yape' ||
                    data.payment_method === 'plin') &&
                data.yape_account_id !== ''
                    ? Number(data.yape_account_id)
                    : null,
            amount: data.amount,
            reference_number:
                data.reference_number.trim() === ''
                    ? null
                    : data.reference_number.trim(),
            notes: data.notes.trim() === '' ? null : data.notes.trim(),
            allocations: [
                {
                    invoice_id: payTarget.id,
                    amount: data.amount,
                },
            ],
        }));

        payForm.post(paymentsCustomerStore.url(), {
            preserveScroll: true,
            onSuccess: () => setPayTarget(null),
        });
    }

    return (
        <AppLayout
            title="Cuentas por Cobrar (CxC)"
            subtitle="Cartera pendiente derivada de imputaciones de pagos, con control de vencimientos y alertas"
        >
            {kpis.overdue_count > 0 && (
                <Alert variant="destructive">
                    <AlertTriangle />
                    <AlertDescription className="text-xs">
                        Existen{' '}
                        <strong>
                            {kpis.overdue_count} cuenta(s) vencida(s)
                        </strong>{' '}
                        por un total de{' '}
                        <strong className="font-mono">
                            {formatMoney(kpis.overdue_total, 'S/')}
                        </strong>
                        . Prioriza su gestión de cobranza.
                    </AlertDescription>
                </Alert>
            )}

            <div className="grid gap-3 sm:grid-cols-4">
                <Card>
                    <CardContent className="py-3">
                        <p className="text-xs text-muted-foreground">
                            Saldo CxC total
                        </p>
                        <p className="mt-1 font-mono text-xl font-bold text-primary">
                            {formatMoney(kpis.total_receivable, 'S/')}
                        </p>
                        <p className="text-[11px] text-muted-foreground">
                            {kpis.open_count} comprobante(s) abiertos
                        </p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent className="py-3">
                        <p className="text-xs text-muted-foreground">
                            Cartera vencida
                        </p>
                        <p className="mt-1 font-mono text-xl font-bold text-destructive">
                            {formatMoney(kpis.overdue_total, 'S/')}
                        </p>
                        <p className="text-[11px] text-muted-foreground">
                            {kpis.overdue_count} documento(s) vencidos
                        </p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent className="py-3">
                        <p className="text-xs text-muted-foreground">
                            Por vencer (≤ 3 días)
                        </p>
                        <p className="mt-1 font-mono text-xl font-bold text-amber-600">
                            {kpis.due_soon_count}
                        </p>
                        <p className="text-[11px] text-muted-foreground">
                            Alertas preventivas
                        </p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent className="py-3">
                        <p className="text-xs text-muted-foreground">
                            Filtro rápido
                        </p>
                        <Button
                            type="button"
                            size="sm"
                            className="mt-1.5 w-full"
                            variant={onlyOverdue ? 'destructive' : 'outline'}
                            onClick={() => {
                                const next = !onlyOverdue;
                                setOnlyOverdue(next);
                                applyFilter(next);
                            }}
                        >
                            <CalendarClock className="size-4" />
                            {onlyOverdue
                                ? 'Mostrando solo vencidas'
                                : 'Ver solo vencidas'}
                        </Button>
                    </CardContent>
                </Card>
            </div>

            <Card>
                <CardHeader className="pb-3">
                    <CardTitle className="flex items-center gap-2 text-base">
                        <Wallet className="size-5 text-primary" />
                        Comprobantes con saldo pendiente ({receivables.length})
                    </CardTitle>
                    <CardDescription>
                        Cada saldo se deriva en tiempo real desde{' '}
                        <code>payment_allocations</code> y devoluciones internas
                        sin mutar el comprobante.
                    </CardDescription>
                </CardHeader>
                <CardContent className="space-y-4">
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            applyFilter();
                        }}
                        className="flex max-w-md gap-2"
                    >
                        <div className="relative flex-1">
                            <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                            <Input
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="Buscar por comprobante, cliente o DNI/RUC..."
                                className="pl-9"
                            />
                        </div>
                        <Button type="submit" variant="outline">
                            Buscar
                        </Button>
                    </form>

                    <div
                        tabIndex={0}
                        role="region"
                        aria-label="Tabla de cuentas por cobrar"
                        className="overflow-x-auto rounded-lg border"
                    >
                        <table className="w-full text-left text-xs">
                            <thead className="border-b bg-muted/50 text-muted-foreground uppercase">
                                <tr>
                                    <th scope="col" className="px-3 py-2.5">
                                        Comprobante / Crédito
                                    </th>
                                    <th scope="col" className="px-3 py-2.5">
                                        Cliente
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-3 py-2.5 text-right"
                                    >
                                        Total / Abonado
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-3 py-2.5 text-right"
                                    >
                                        Saldo CxC
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-3 py-2.5 text-right"
                                    >
                                        Acciones
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {receivables.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={5}
                                            className="px-4 py-8 text-center text-muted-foreground"
                                        >
                                            No hay cuentas por cobrar pendientes
                                            con los filtros actuales.
                                        </td>
                                    </tr>
                                ) : (
                                    receivables.map((row) => (
                                        <tr key={row.id}>
                                            <td className="px-3 py-2.5">
                                                <div className="flex flex-wrap items-center gap-1.5">
                                                    <span className="font-mono text-sm font-bold">
                                                        {row.full_number}
                                                    </span>
                                                    <Badge variant="outline">
                                                        {
                                                            INVOICE_ORIGIN_LABELS[
                                                                row.origin
                                                            ]
                                                        }
                                                    </Badge>
                                                    {row.credit_badge && (
                                                        <Badge
                                                            variant={
                                                                row.is_overdue
                                                                    ? 'destructive'
                                                                    : row.is_due_soon
                                                                      ? 'warning'
                                                                      : 'secondary'
                                                            }
                                                            className="font-mono"
                                                        >
                                                            {row.credit_badge}
                                                        </Badge>
                                                    )}
                                                    {row.is_overdue && (
                                                        <Badge variant="destructive">
                                                            VENCIDO (
                                                            {row.days_overdue}d)
                                                        </Badge>
                                                    )}
                                                </div>
                                                <p className="mt-0.5 font-mono text-[11px] text-muted-foreground">
                                                    {row.branch_code} ·{' '}
                                                    {row.issued_at}
                                                    {row.service_order_code
                                                        ? ` · Orden ${row.service_order_code}`
                                                        : ''}
                                                </p>
                                            </td>
                                            <td className="px-3 py-2.5">
                                                <p className="font-medium">
                                                    {row.client_name}
                                                </p>
                                                <p className="font-mono text-[11px] text-muted-foreground">
                                                    {row.client_document_number}
                                                </p>
                                            </td>
                                            <td className="px-3 py-2.5 text-right font-mono whitespace-nowrap">
                                                <p>
                                                    {formatMoney(
                                                        row.total,
                                                        row.currency_symbol,
                                                    )}
                                                </p>
                                                <p className="text-[11px] text-emerald-700">
                                                    Pagado:{' '}
                                                    {formatMoney(
                                                        row.paid_amount,
                                                        row.currency_symbol,
                                                    )}
                                                </p>
                                            </td>
                                            <td className="px-3 py-2.5 text-right font-mono whitespace-nowrap">
                                                <p className="text-sm font-bold text-primary">
                                                    {formatMoney(
                                                        row.balance_due,
                                                        row.currency_symbol,
                                                    )}
                                                </p>
                                                <Badge variant="outline">
                                                    {
                                                        INVOICE_PAYMENT_STATUS_LABELS[
                                                            row.payment_status
                                                        ]
                                                    }
                                                </Badge>
                                            </td>
                                            <td className="px-3 py-2.5 text-right whitespace-nowrap">
                                                <div className="inline-flex gap-1">
                                                    {canRecordPayment && (
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            className="h-7 px-2 text-[11px]"
                                                            onClick={() =>
                                                                openPayDialog(
                                                                    row,
                                                                )
                                                            }
                                                        >
                                                            <Plus className="size-3.5" />
                                                            Cobrar
                                                        </Button>
                                                    )}
                                                    <Button
                                                        variant="outline"
                                                        size="sm"
                                                        className="h-7 px-2 text-[11px]"
                                                        asChild
                                                    >
                                                        <Link
                                                            href={row.show_url}
                                                        >
                                                            <Eye className="size-3.5" />
                                                            Ver
                                                        </Link>
                                                    </Button>
                                                </div>
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>
                </CardContent>
            </Card>

            <Dialog
                open={payTarget !== null}
                onOpenChange={(o) => {
                    if (!o) {
                        setPayTarget(null);
                    }
                }}
            >
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>
                            Registrar cobro para {payTarget?.full_number}
                        </DialogTitle>
                        <DialogDescription>
                            Cliente: {payTarget?.client_name} · Saldo pendiente:{' '}
                            <strong className="font-mono">
                                {formatMoney(
                                    payTarget?.balance_due ?? '0',
                                    'S/',
                                )}
                            </strong>
                        </DialogDescription>
                    </DialogHeader>
                    <form
                        onSubmit={submitPayment}
                        className="space-y-3"
                        noValidate
                    >
                        <div className="grid gap-3 sm:grid-cols-2">
                            <div className="space-y-1">
                                <Label htmlFor="ar_method">
                                    Medio de pago *
                                </Label>
                                <Select
                                    value={payForm.data.payment_method}
                                    onValueChange={(v) =>
                                        payForm.setData(
                                            'payment_method',
                                            v as PaymentMethodCode,
                                        )
                                    }
                                >
                                    <SelectTrigger id="ar_method">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {PAYMENT_METHODS.map((m) => (
                                            <SelectItem key={m} value={m}>
                                                {PAYMENT_METHOD_LABELS[m]}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                            <div className="space-y-1">
                                <Label htmlFor="ar_amount">Monto (S/) *</Label>
                                <Input
                                    id="ar_amount"
                                    type="number"
                                    step="0.01"
                                    min="0.01"
                                    className="font-mono"
                                    value={payForm.data.amount}
                                    onChange={(e) =>
                                        payForm.setData(
                                            'amount',
                                            e.target.value,
                                        )
                                    }
                                />
                                <InputError message={payForm.errors.amount} />
                            </div>
                        </div>
                        {payForm.data.payment_method === 'bank_transfer' && (
                            <div className="space-y-1">
                                <Label htmlFor="ar_bank">Banco *</Label>
                                <Select
                                    value={payForm.data.bank_id}
                                    onValueChange={(v) =>
                                        payForm.setData('bank_id', v)
                                    }
                                >
                                    <SelectTrigger id="ar_bank">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {banks.map((b) => (
                                            <SelectItem
                                                key={b.id}
                                                value={String(b.id)}
                                            >
                                                {b.short_name} ({b.code})
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                        )}
                        {(payForm.data.payment_method === 'yape' ||
                            payForm.data.payment_method === 'plin') && (
                            <div className="space-y-1">
                                <Label htmlFor="ar_yape">
                                    Cuenta Yape / Plin *
                                </Label>
                                <Select
                                    value={payForm.data.yape_account_id}
                                    onValueChange={(v) =>
                                        payForm.setData('yape_account_id', v)
                                    }
                                >
                                    <SelectTrigger id="ar_yape">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {yapeAccounts.map((a) => (
                                            <SelectItem
                                                key={a.id}
                                                value={String(a.id)}
                                            >
                                                {a.alias} ({a.phone_number})
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                        )}
                        <div className="space-y-1">
                            <Label htmlFor="ar_ref">N° operación</Label>
                            <Input
                                id="ar_ref"
                                value={payForm.data.reference_number}
                                onChange={(e) =>
                                    payForm.setData(
                                        'reference_number',
                                        e.target.value,
                                    )
                                }
                            />
                        </div>
                        <div className="space-y-1">
                            <Label htmlFor="ar_notes">Notas</Label>
                            <Textarea
                                id="ar_notes"
                                rows={2}
                                value={payForm.data.notes}
                                onChange={(e) =>
                                    payForm.setData('notes', e.target.value)
                                }
                            />
                        </div>
                        <DialogFooter>
                            <DialogClose asChild>
                                <Button type="button" variant="outline">
                                    Cancelar
                                </Button>
                            </DialogClose>
                            <Button type="submit" disabled={payForm.processing}>
                                Confirmar cobro
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
