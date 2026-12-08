import { router, useForm } from '@inertiajs/react';
import { AlertTriangle, CreditCard, Plus, Search } from 'lucide-react';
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
    INVOICE_PAYMENT_STATUS_LABELS,
    PAYMENT_CONDITION_LABELS,
    PAYMENT_METHOD_LABELS,
} from '@/lib/labels';
import { index as payablesIndex } from '@/routes/accounts-payable';
import { store as paymentsSupplierStore } from '@/routes/payments/supplier';
import type {
    BankOption,
    PayableRow,
    PaymentMethodCode,
    YapeAccountOption,
} from '@/types';

type AccountsPayablePageProps = {
    payables: PayableRow[];
    kpis: {
        total_payable: string;
        overdue_total: string;
        overdue_count: number;
        open_count: number;
    };
    banks: BankOption[];
    yapeAccounts: YapeAccountOption[];
    canPaySupplier: boolean;
    filters: {
        search: string;
        open: boolean;
    };
};

const PAYMENT_METHODS: readonly PaymentMethodCode[] = [
    'bank_transfer',
    'cash',
    'yape',
    'plin',
    'card',
];

export default function AccountsPayableIndex({
    payables,
    kpis,
    banks,
    yapeAccounts,
    canPaySupplier,
    filters,
}: AccountsPayablePageProps) {
    const [search, setSearch] = useState(filters.search);
    const [onlyOpen, setOnlyOpen] = useState(filters.open);
    const [payTarget, setPayTarget] = useState<PayableRow | null>(null);

    const payForm = useForm({
        payment_method: 'bank_transfer' as PaymentMethodCode,
        bank_id: banks[0] ? String(banks[0].id) : '',
        yape_account_id: yapeAccounts[0] ? String(yapeAccounts[0].id) : '',
        amount: '',
        reference_number: '',
        notes: '',
    });

    function applyFilter(nextOpen?: boolean): void {
        const openFlag = nextOpen ?? onlyOpen;
        const query: Record<string, string> = {};
        if (search.trim() !== '') {
            query.search = search.trim();
        }
        if (!openFlag) {
            query.open = '0';
        }
        router.get(
            payablesIndex.url({ query }),
            {},
            { preserveState: true, replace: true },
        );
    }

    function openPayDialog(row: PayableRow): void {
        setPayTarget(row);
        payForm.setData({
            payment_method: banks.length > 0 ? 'bank_transfer' : 'cash',
            bank_id: banks[0] ? String(banks[0].id) : '',
            yape_account_id: yapeAccounts[0] ? String(yapeAccounts[0].id) : '',
            amount: row.balance_due_pen,
            reference_number: '',
            notes: '',
        });
        payForm.clearErrors();
    }

    function submitSupplierPayment(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        if (!payTarget) {
            return;
        }

        payForm.transform((data) => ({
            supplier_id: payTarget.supplier_id,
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
                    purchase_id: payTarget.id,
                    amount: data.amount,
                },
            ],
        }));

        payForm.post(paymentsSupplierStore.url(), {
            preserveScroll: true,
            onSuccess: () => setPayTarget(null),
        });
    }

    return (
        <AppLayout
            title="Cuentas por Pagar (CxP)"
            subtitle="Obligaciones con proveedores en soles (PEN), devoluciones aplicadas y abonos auditados"
        >
            {kpis.overdue_count > 0 && (
                <Alert variant="warning">
                    <AlertTriangle />
                    <AlertDescription className="text-xs">
                        Tienes{' '}
                        <strong>
                            {kpis.overdue_count} factura(s) de proveedor
                            vencida(s)
                        </strong>{' '}
                        por{' '}
                        <strong className="font-mono">
                            {formatMoney(kpis.overdue_total, 'S/')}
                        </strong>
                        .
                    </AlertDescription>
                </Alert>
            )}

            <div className="grid gap-3 sm:grid-cols-3">
                <Card>
                    <CardContent className="py-3">
                        <p className="text-xs text-muted-foreground">
                            Saldo CxP pendiente
                        </p>
                        <p className="mt-1 font-mono text-xl font-bold text-primary">
                            {formatMoney(kpis.total_payable, 'S/')}
                        </p>
                        <p className="text-[11px] text-muted-foreground">
                            {kpis.open_count} compra(s) con saldo
                        </p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent className="py-3">
                        <p className="text-xs text-muted-foreground">
                            CxP vencida
                        </p>
                        <p className="mt-1 font-mono text-xl font-bold text-destructive">
                            {formatMoney(kpis.overdue_total, 'S/')}
                        </p>
                        <p className="text-[11px] text-muted-foreground">
                            {kpis.overdue_count} vencidas
                        </p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent className="py-3">
                        <p className="text-xs text-muted-foreground">Vista</p>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            className="mt-1.5 w-full"
                            onClick={() => {
                                const next = !onlyOpen;
                                setOnlyOpen(next);
                                applyFilter(next);
                            }}
                        >
                            {onlyOpen
                                ? 'Mostrar también canceladas'
                                : 'Mostrar solo pendientes'}
                        </Button>
                    </CardContent>
                </Card>
            </div>

            <Card>
                <CardHeader className="pb-3">
                    <CardTitle className="flex items-center gap-2 text-base">
                        <CreditCard className="size-5 text-primary" />
                        Compras y saldos a proveedores ({payables.length})
                    </CardTitle>
                    <CardDescription>
                        Las devoluciones a proveedor registradas en Compras
                        reducen automáticamente el saldo CxP en soles.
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
                                placeholder="Buscar por proveedor, RUC o comprobante..."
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
                        aria-label="Tabla de cuentas por pagar"
                        className="overflow-x-auto rounded-lg border"
                    >
                        <table className="w-full text-left text-xs">
                            <thead className="border-b bg-muted/50 text-muted-foreground uppercase">
                                <tr>
                                    <th scope="col" className="px-3 py-2.5">
                                        Comprobante / Vencimiento
                                    </th>
                                    <th scope="col" className="px-3 py-2.5">
                                        Proveedor
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-3 py-2.5 text-right"
                                    >
                                        Total / Dev. / Pagado
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-3 py-2.5 text-right"
                                    >
                                        Saldo CxP
                                    </th>
                                    {canPaySupplier && (
                                        <th
                                            scope="col"
                                            className="px-3 py-2.5 text-right"
                                        >
                                            Acción
                                        </th>
                                    )}
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {payables.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={canPaySupplier ? 5 : 4}
                                            className="px-4 py-8 text-center text-muted-foreground"
                                        >
                                            No se registran compras pendientes
                                            de pago.
                                        </td>
                                    </tr>
                                ) : (
                                    payables.map((row) => (
                                        <tr key={row.id}>
                                            <td className="px-3 py-2.5">
                                                <div className="flex flex-wrap items-center gap-1.5">
                                                    <span className="font-mono font-bold">
                                                        {
                                                            row.full_document_number
                                                        }
                                                    </span>
                                                    <Badge variant="outline">
                                                        {
                                                            PAYMENT_CONDITION_LABELS[
                                                                row
                                                                    .payment_condition
                                                            ]
                                                        }
                                                    </Badge>
                                                    {row.due_date && (
                                                        <Badge
                                                            variant={
                                                                row.is_overdue
                                                                    ? 'destructive'
                                                                    : 'secondary'
                                                            }
                                                            className="font-mono"
                                                        >
                                                            Vence:{' '}
                                                            {row.due_date}
                                                        </Badge>
                                                    )}
                                                </div>
                                                <p className="mt-0.5 font-mono text-[11px] text-muted-foreground">
                                                    {row.branch_code} · Emisión:{' '}
                                                    {row.issued_at}
                                                </p>
                                            </td>
                                            <td className="px-3 py-2.5">
                                                <p className="font-medium">
                                                    {row.supplier_name}
                                                </p>
                                                <p className="font-mono text-[11px] text-muted-foreground">
                                                    RUC {row.supplier_ruc}
                                                </p>
                                            </td>
                                            <td className="px-3 py-2.5 text-right font-mono whitespace-nowrap">
                                                <p>
                                                    {formatMoney(
                                                        row.total_pen,
                                                        'S/',
                                                    )}
                                                </p>
                                                {Number(
                                                    row.returned_total_pen,
                                                ) > 0 && (
                                                    <p className="text-[11px] text-amber-700">
                                                        Dev.: -
                                                        {formatMoney(
                                                            row.returned_total_pen,
                                                            'S/',
                                                        )}
                                                    </p>
                                                )}
                                                <p className="text-[11px] text-emerald-700">
                                                    Pagado:{' '}
                                                    {formatMoney(
                                                        row.paid_amount_pen,
                                                        'S/',
                                                    )}
                                                </p>
                                            </td>
                                            <td className="px-3 py-2.5 text-right font-mono whitespace-nowrap">
                                                <p className="text-sm font-bold text-primary">
                                                    {formatMoney(
                                                        row.balance_due_pen,
                                                        'S/',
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
                                            {canPaySupplier && (
                                                <td className="px-3 py-2.5 text-right">
                                                    {Number(
                                                        row.balance_due_pen,
                                                    ) > 0 && (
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
                                                            Abonar
                                                        </Button>
                                                    )}
                                                </td>
                                            )}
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
                            Abonar a proveedor (
                            {payTarget?.full_document_number})
                        </DialogTitle>
                        <DialogDescription>
                            {payTarget?.supplier_name} · Saldo CxP:{' '}
                            <strong className="font-mono">
                                {formatMoney(
                                    payTarget?.balance_due_pen ?? '0',
                                    'S/',
                                )}
                            </strong>
                        </DialogDescription>
                    </DialogHeader>
                    <form
                        onSubmit={submitSupplierPayment}
                        className="space-y-3"
                        noValidate
                    >
                        <div className="grid gap-3 sm:grid-cols-2">
                            <div className="space-y-1">
                                <Label htmlFor="ap_method">Medio *</Label>
                                <Select
                                    value={payForm.data.payment_method}
                                    onValueChange={(v) =>
                                        payForm.setData(
                                            'payment_method',
                                            v as PaymentMethodCode,
                                        )
                                    }
                                >
                                    <SelectTrigger id="ap_method">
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
                                <Label htmlFor="ap_amount">Monto (S/) *</Label>
                                <Input
                                    id="ap_amount"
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
                                <Label htmlFor="ap_bank">Banco *</Label>
                                <Select
                                    value={payForm.data.bank_id}
                                    onValueChange={(v) =>
                                        payForm.setData('bank_id', v)
                                    }
                                >
                                    <SelectTrigger id="ap_bank">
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
                                <Label htmlFor="ap_yape">
                                    Cuenta Yape / Plin *
                                </Label>
                                <Select
                                    value={payForm.data.yape_account_id}
                                    onValueChange={(v) =>
                                        payForm.setData('yape_account_id', v)
                                    }
                                >
                                    <SelectTrigger id="ap_yape">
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
                            <Label htmlFor="ap_ref">
                                N° operación / constancia
                            </Label>
                            <Input
                                id="ap_ref"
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
                            <Label htmlFor="ap_notes">Notas</Label>
                            <Textarea
                                id="ap_notes"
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
                                Registrar abono CxP
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
