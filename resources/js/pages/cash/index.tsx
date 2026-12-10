import { Link, useForm, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowDownCircle,
    ArrowUpCircle,
    Banknote,
    CheckCircle2,
    Lock,
    LockOpen,
    PlusCircle,
    Receipt,
    Vault,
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
import { formatMoney, subtractTotals } from '@/lib/decimal';
import {
    CASH_MOVEMENT_TYPE_LABELS,
    CASH_REGISTER_STATUS_LABELS,
    PAYMENT_METHOD_LABELS,
    PRICE_TIER_LABELS,
} from '@/lib/labels';
import {
    close as cashRegisterClose,
    open as cashRegisterOpen,
} from '@/routes/cash-registers';
import { store as cashMovementStore } from '@/routes/cash-registers/movements';
import type {
    CashMovementRow,
    CashRegisterHistoryRow,
    OpenCashRegisterDetail,
    PaymentMethodCode,
    PriceTierCode,
    SharedPageProps,
} from '@/types';

type PendingInvoiceRow = {
    id: number;
    branch_id: number;
    branch_code: string;
    branch_name: string;
    full_number: string;
    document_type: string;
    price_tier: PriceTierCode;
    client_name: string;
    vehicle_plate: string | null;
    issued_by_name: string;
    issued_at: string;
    total: string;
    paid_amount: string;
    balance_due: string;
    items: Array<{
        id: number;
        code: string;
        description: string;
        quantity: string;
        unit_price: string;
        line_total: string;
    }>;
};

type SimpleBankOption = {
    id: number;
    code: string;
    short_name: string;
};

type SimpleYapeOption = {
    id: number;
    provider: string;
    alias: string;
    phone_number: string;
};

const COLLECT_METHODS: readonly PaymentMethodCode[] = [
    'cash',
    'yape',
    'plin',
    'bank_transfer',
    'card',
];

type PaginatedHistory = {
    data: CashRegisterHistoryRow[];
    current_page: number;
    last_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

type CashRegisterPageProps = {
    isGlobalReadOnly: boolean;
    canCollect: boolean;
    pendingInvoices: PendingInvoiceRow[];
    banks: SimpleBankOption[];
    yapeAccounts: SimpleYapeOption[];
    openRegister: OpenCashRegisterDetail | null;
    activeMovements: CashMovementRow[];
    history: PaginatedHistory;
};

export default function CashRegistersPage({
    isGlobalReadOnly,
    canCollect,
    pendingInvoices,
    banks,
    yapeAccounts,
    openRegister,
    activeMovements,
    history,
}: CashRegisterPageProps) {
    const { auth, company, branchContext } = usePage<SharedPageProps>().props;
    const isAllBranchesMode = branchContext?.is_global ?? false;
    const defaultBranchId = branchContext?.default_branch_id
        ? String(branchContext.default_branch_id)
        : branchContext?.available_branches[0]
          ? String(branchContext.available_branches[0].id)
          : '';
    const symbol = company.currency_symbol;

    const [openDialog, setOpenDialog] = useState(false);
    const [movementDialog, setMovementDialog] = useState(false);
    const [closeDialog, setCloseDialog] = useState(false);
    const [collectingInvoice, setCollectingInvoice] =
        useState<PendingInvoiceRow | null>(null);

    const collectForm = useForm<{
        payment_method: PaymentMethodCode;
        bank_id: string;
        yape_account_id: string;
        reference_number: string;
        notes: string;
    }>({
        payment_method: 'cash',
        bank_id: banks[0] ? String(banks[0].id) : '',
        yape_account_id: yapeAccounts[0] ? String(yapeAccounts[0].id) : '',
        reference_number: '',
        notes: '',
    });

    const openForm = useForm({
        branch_id: defaultBranchId,
        opening_amount: '0.00',
        opening_notes: '',
    });

    const movementForm = useForm<{
        direction: 'in' | 'out';
        amount: string;
        concept: string;
        reference_document: string;
        notes: string;
    }>({
        direction: 'out',
        amount: '',
        concept: '',
        reference_document: '',
        notes: '',
    });

    const closeForm = useForm({
        counted_closing_amount:
            openRegister?.summary?.expected_balance ?? '0.00',
        closing_notes: '',
    });

    const expectedBalance = openRegister?.summary?.expected_balance ?? '0.00';
    const previewDiscrepancy = subtractTotals(
        closeForm.data.counted_closing_amount || '0',
        expectedBalance,
    );
    const hasPreviewDiscrepancy = previewDiscrepancy !== '0.00';

    function handleOpenRegister(event: FormEvent): void {
        event.preventDefault();
        openForm.post(cashRegisterOpen.url(), {
            preserveScroll: true,
            onSuccess: () => {
                openForm.reset();
                setOpenDialog(false);
            },
        });
    }

    function handleStoreMovement(event: FormEvent): void {
        event.preventDefault();
        if (!openRegister) {
            return;
        }

        movementForm.post(cashMovementStore.url(openRegister.id), {
            preserveScroll: true,
            onSuccess: () => {
                movementForm.reset();
                setMovementDialog(false);
            },
        });
    }

    function handleCloseRegister(event: FormEvent): void {
        event.preventDefault();
        if (!openRegister) {
            return;
        }

        closeForm.post(cashRegisterClose.url(openRegister.id), {
            preserveScroll: true,
            onSuccess: () => {
                closeForm.reset();
                setCloseDialog(false);
            },
        });
    }

    function handleLaunchCloseDialog(): void {
        closeForm.setData({
            counted_closing_amount: expectedBalance,
            closing_notes: '',
        });
        closeForm.clearErrors();
        setCloseDialog(true);
    }

    function openCollectDialog(inv: PendingInvoiceRow): void {
        setCollectingInvoice(inv);
        collectForm.setData({
            payment_method: 'cash',
            bank_id: banks[0] ? String(banks[0].id) : '',
            yape_account_id: yapeAccounts[0] ? String(yapeAccounts[0].id) : '',
            reference_number: '',
            notes: '',
        });
        collectForm.clearErrors();
    }

    function handleCollectSubmit(event: FormEvent): void {
        event.preventDefault();
        if (!collectingInvoice) {
            return;
        }

        collectForm.transform((data) => ({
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
            reference_number:
                data.reference_number.trim() === ''
                    ? null
                    : data.reference_number.trim(),
            notes: data.notes.trim() === '' ? null : data.notes.trim(),
        }));

        collectForm.post(
            `/cash-registers/invoices/${collectingInvoice.id}/collect`,
            {
                preserveScroll: true,
                onSuccess: () => {
                    setCollectingInvoice(null);
                },
            },
        );
    }

    return (
        <AppLayout
            title="Caja"
            subtitle="Bandeja de boletas pendientes de pago enviadas desde Venta, cobro exclusivo y control de caja chica"
        >
            {/* Pending receipts inbox from Venta */}
            <Card className="border-primary/30">
                <CardHeader>
                    <CardTitle className="flex items-center gap-2 text-base">
                        <Receipt className="size-5 text-primary" />
                        Boletas pendientes de pago ({pendingInvoices.length})
                    </CardTitle>
                    <CardDescription>
                        Boletas emitidas desde el módulo Venta listas para
                        cobrar y cerrar en Caja (precios bloqueados, sin IGV).
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    {pendingInvoices.length === 0 ? (
                        <p className="py-6 text-center text-sm text-muted-foreground">
                            No hay boletas pendientes de pago en este momento.
                        </p>
                    ) : (
                        <div className="overflow-x-auto rounded-lg border">
                            <table className="w-full text-left text-sm">
                                <thead className="border-b bg-muted/50 text-xs text-muted-foreground uppercase">
                                    <tr>
                                        <th className="px-4 py-3">N° Boleta</th>
                                        <th className="px-4 py-3">
                                            Cliente / Vehículo
                                        </th>
                                        <th className="px-4 py-3">Tarifa</th>
                                        <th className="px-4 py-3">
                                            Emitida por
                                        </th>
                                        <th className="px-4 py-3 text-right">
                                            Total a cobrar
                                        </th>
                                        <th className="px-4 py-3 text-right">
                                            Acción
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {pendingInvoices.map((inv) => (
                                        <tr key={inv.id}>
                                            <td className="px-4 py-3">
                                                <p className="font-mono font-semibold text-foreground">
                                                    #{inv.full_number}
                                                </p>
                                                <p className="text-[11px] text-muted-foreground">
                                                    {inv.branch_code} ·{' '}
                                                    {inv.issued_at}
                                                </p>
                                            </td>
                                            <td className="px-4 py-3">
                                                <p className="font-medium">
                                                    {inv.client_name}
                                                </p>
                                                {inv.vehicle_plate && (
                                                    <Badge variant="outline">
                                                        {inv.vehicle_plate}
                                                    </Badge>
                                                )}
                                            </td>
                                            <td className="px-4 py-3">
                                                <Badge variant="secondary">
                                                    {
                                                        PRICE_TIER_LABELS[
                                                            inv.price_tier
                                                        ]
                                                    }
                                                </Badge>
                                            </td>
                                            <td className="px-4 py-3 text-xs text-muted-foreground">
                                                {inv.issued_by_name}
                                            </td>
                                            <td className="px-4 py-3 text-right font-mono text-sm font-bold text-primary">
                                                {formatMoney(
                                                    inv.balance_due,
                                                    symbol,
                                                )}
                                            </td>
                                            <td className="px-4 py-3 text-right">
                                                {canCollect && (
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        onClick={() =>
                                                            openCollectDialog(
                                                                inv,
                                                            )
                                                        }
                                                    >
                                                        <Banknote className="size-4" />
                                                        Cobrar boleta
                                                    </Button>
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </CardContent>
            </Card>
            {/* Active Register Banner / Summary */}
            {openRegister && openRegister.summary ? (
                <div className="space-y-4">
                    <Card className="border-emerald-200 bg-emerald-50/40 dark:border-emerald-900 dark:bg-emerald-950/20">
                        <CardHeader className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div className="space-y-1">
                                <div className="flex flex-wrap items-center gap-2">
                                    <Badge variant="success" className="gap-1">
                                        <LockOpen className="size-3" />
                                        Caja abierta
                                    </Badge>
                                    <span className="font-mono text-sm font-semibold">
                                        {openRegister.register_code}
                                    </span>
                                    <span className="text-xs text-muted-foreground">
                                        {openRegister.branch_code} —{' '}
                                        {openRegister.branch_name}
                                    </span>
                                </div>
                                <CardTitle className="text-base">
                                    Turno abierto por{' '}
                                    {openRegister.opened_by_name} el{' '}
                                    {openRegister.opened_at}
                                </CardTitle>
                                {openRegister.opening_notes && (
                                    <CardDescription>
                                        Nota de apertura:{' '}
                                        {openRegister.opening_notes}
                                    </CardDescription>
                                )}
                            </div>

                            {!isGlobalReadOnly && (
                                <div className="flex flex-wrap gap-2">
                                    {auth.can.manage_cash_movements && (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            onClick={() => {
                                                movementForm.clearErrors();
                                                setMovementDialog(true);
                                            }}
                                        >
                                            <PlusCircle className="size-4" />
                                            Movimiento manual
                                        </Button>
                                    )}
                                    {auth.can.close_cash_registers && (
                                        <Button
                                            type="button"
                                            variant="destructive"
                                            onClick={handleLaunchCloseDialog}
                                        >
                                            <Lock className="size-4" />
                                            Arqueo y cierre
                                        </Button>
                                    )}
                                </div>
                            )}
                        </CardHeader>
                        <CardContent>
                            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                                <div className="rounded-lg border bg-card p-3">
                                    <p className="text-xs text-muted-foreground">
                                        Monto inicial
                                    </p>
                                    <p className="mt-1 text-lg font-bold">
                                        {formatMoney(
                                            openRegister.summary.opening_amount,
                                            symbol,
                                        )}
                                    </p>
                                </div>
                                <div className="rounded-lg border bg-card p-3">
                                    <p className="text-xs text-muted-foreground">
                                        Total ingresos en efectivo
                                    </p>
                                    <p className="mt-1 text-lg font-bold text-emerald-700 dark:text-emerald-400">
                                        +{' '}
                                        {formatMoney(
                                            openRegister.summary.total_in,
                                            symbol,
                                        )}
                                    </p>
                                    <p className="text-[11px] text-muted-foreground">
                                        Cobros:{' '}
                                        {formatMoney(
                                            openRegister.summary
                                                .customer_cash_in,
                                            symbol,
                                        )}{' '}
                                        · Manuales:{' '}
                                        {formatMoney(
                                            openRegister.summary.manual_in,
                                            symbol,
                                        )}
                                    </p>
                                </div>
                                <div className="rounded-lg border bg-card p-3">
                                    <p className="text-xs text-muted-foreground">
                                        Total egresos en efectivo
                                    </p>
                                    <p className="mt-1 text-lg font-bold text-rose-700 dark:text-rose-400">
                                        −{' '}
                                        {formatMoney(
                                            openRegister.summary.total_out,
                                            symbol,
                                        )}
                                    </p>
                                    <p className="text-[11px] text-muted-foreground">
                                        Manuales:{' '}
                                        {formatMoney(
                                            openRegister.summary.manual_out,
                                            symbol,
                                        )}{' '}
                                        · Otros:{' '}
                                        {formatMoney(
                                            openRegister.summary
                                                .supplier_and_refund_out,
                                            symbol,
                                        )}
                                    </p>
                                </div>
                                <div className="rounded-lg border border-primary/40 bg-card p-3">
                                    <p className="text-xs text-muted-foreground">
                                        Saldo teórico en caja
                                    </p>
                                    <p className="mt-1 text-xl font-extrabold text-primary">
                                        {formatMoney(
                                            openRegister.summary
                                                .expected_balance,
                                            symbol,
                                        )}
                                    </p>
                                    <p className="text-[11px] text-muted-foreground">
                                        {openRegister.summary.movements_count}{' '}
                                        movimiento(s) registrado(s)
                                    </p>
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    {/* Active Register Movements */}
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">
                                Movimientos de la caja activa
                            </CardTitle>
                            <CardDescription>
                                Libro de caja inmutable (cobros automáticos en
                                efectivo y movimientos manuales con sustento).
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            {activeMovements.length === 0 ? (
                                <p className="py-6 text-center text-sm text-muted-foreground">
                                    Aún no hay movimientos registrados en este
                                    turno.
                                </p>
                            ) : (
                                <div className="overflow-x-auto">
                                    <table className="w-full text-sm">
                                        <thead>
                                            <tr className="border-b text-left text-xs text-muted-foreground">
                                                <th className="py-2 pr-3">
                                                    Fecha y hora
                                                </th>
                                                <th className="py-2 pr-3">
                                                    Tipo
                                                </th>
                                                <th className="py-2 pr-3">
                                                    Concepto / Sustento
                                                </th>
                                                <th className="py-2 pr-3">
                                                    Responsable
                                                </th>
                                                <th className="py-2 text-right">
                                                    Importe
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y">
                                            {activeMovements.map((mov) => (
                                                <tr key={mov.id}>
                                                    <td className="py-2.5 pr-3 text-xs whitespace-nowrap text-muted-foreground">
                                                        {mov.occurred_at}
                                                    </td>
                                                    <td className="py-2.5 pr-3">
                                                        <Badge
                                                            variant={
                                                                mov.direction ===
                                                                'in'
                                                                    ? 'success'
                                                                    : 'secondary'
                                                            }
                                                            className="gap-1"
                                                        >
                                                            {mov.direction ===
                                                            'in' ? (
                                                                <ArrowUpCircle className="size-3" />
                                                            ) : (
                                                                <ArrowDownCircle className="size-3" />
                                                            )}
                                                            {
                                                                CASH_MOVEMENT_TYPE_LABELS[
                                                                    mov
                                                                        .movement_type
                                                                ]
                                                            }
                                                        </Badge>
                                                    </td>
                                                    <td className="py-2.5 pr-3">
                                                        <p className="font-medium">
                                                            {mov.concept}
                                                        </p>
                                                        {mov.reference_document && (
                                                            <p className="text-xs text-muted-foreground">
                                                                Sustento:{' '}
                                                                {
                                                                    mov.reference_document
                                                                }
                                                            </p>
                                                        )}
                                                        {mov.notes && (
                                                            <p className="text-xs text-muted-foreground">
                                                                {mov.notes}
                                                            </p>
                                                        )}
                                                    </td>
                                                    <td className="py-2.5 pr-3 text-xs">
                                                        {mov.recorded_by_name}
                                                    </td>
                                                    <td
                                                        className={`py-2.5 text-right font-mono font-semibold whitespace-nowrap ${
                                                            mov.direction ===
                                                            'in'
                                                                ? 'text-emerald-700 dark:text-emerald-400'
                                                                : 'text-rose-700 dark:text-rose-400'
                                                        }`}
                                                    >
                                                        {mov.direction === 'in'
                                                            ? '+'
                                                            : '−'}{' '}
                                                        {formatMoney(
                                                            mov.amount,
                                                            symbol,
                                                        )}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </CardContent>
                    </Card>
                </div>
            ) : (
                <Card>
                    <CardHeader className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div className="space-y-1">
                            <CardTitle className="flex items-center gap-2 text-base">
                                <Vault className="size-5 text-muted-foreground" />
                                Sin caja abierta en la sucursal activa
                            </CardTitle>
                            <CardDescription>
                                Mientras no exista una caja abierta, el sistema
                                bloqueará cualquier cobro o egreso en efectivo
                                desde POS, pagos y devoluciones.
                            </CardDescription>
                        </div>

                        {!isGlobalReadOnly && auth.can.open_cash_registers && (
                            <Button
                                type="button"
                                onClick={() => {
                                    openForm.clearErrors();
                                    setOpenDialog(true);
                                }}
                            >
                                <LockOpen className="size-4" />
                                Abrir caja
                            </Button>
                        )}
                    </CardHeader>
                </Card>
            )}

            {/* Historical Registers */}
            <Card>
                <CardHeader>
                    <CardTitle className="text-base">
                        Historial de turnos y arqueos
                    </CardTitle>
                    <CardDescription>
                        Registro auditable de aperturas, cierres y descuadres
                        por sucursal ({history.total} turno(s)).
                    </CardDescription>
                </CardHeader>
                <CardContent className="space-y-4">
                    {history.data.length === 0 ? (
                        <p className="py-6 text-center text-sm text-muted-foreground">
                            Aún no existen turnos de caja registrados.
                        </p>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead>
                                    <tr className="border-b text-left text-xs text-muted-foreground">
                                        <th className="py-2 pr-3">Código</th>
                                        <th className="py-2 pr-3">Sucursal</th>
                                        <th className="py-2 pr-3">Estado</th>
                                        <th className="py-2 pr-3">Apertura</th>
                                        <th className="py-2 pr-3">Cierre</th>
                                        <th className="py-2 pr-3 text-right">
                                            Esperado
                                        </th>
                                        <th className="py-2 pr-3 text-right">
                                            Contado
                                        </th>
                                        <th className="py-2 text-right">
                                            Descuadre
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {history.data.map((row) => {
                                        const isDiscrepancy =
                                            row.discrepancy_amount !== null &&
                                            row.discrepancy_amount !== '0.00';

                                        return (
                                            <tr key={row.id}>
                                                <td className="py-2.5 pr-3 font-mono text-xs font-semibold">
                                                    {row.register_code}
                                                </td>
                                                <td className="py-2.5 pr-3 text-xs">
                                                    {row.branch_code}
                                                </td>
                                                <td className="py-2.5 pr-3">
                                                    <Badge
                                                        variant={
                                                            row.status ===
                                                            'open'
                                                                ? 'success'
                                                                : 'secondary'
                                                        }
                                                    >
                                                        {
                                                            CASH_REGISTER_STATUS_LABELS[
                                                                row.status
                                                            ]
                                                        }
                                                    </Badge>
                                                </td>
                                                <td className="py-2.5 pr-3 text-xs">
                                                    <div>{row.opened_at}</div>
                                                    <div className="text-muted-foreground">
                                                        {row.opened_by_name} ·{' '}
                                                        {formatMoney(
                                                            row.opening_amount,
                                                            symbol,
                                                        )}
                                                    </div>
                                                </td>
                                                <td className="py-2.5 pr-3 text-xs">
                                                    {row.closed_at ? (
                                                        <>
                                                            <div>
                                                                {row.closed_at}
                                                            </div>
                                                            <div className="text-muted-foreground">
                                                                {
                                                                    row.closed_by_name
                                                                }
                                                            </div>
                                                        </>
                                                    ) : (
                                                        <span className="text-muted-foreground">
                                                            En curso
                                                        </span>
                                                    )}
                                                </td>
                                                <td className="py-2.5 pr-3 text-right font-mono text-xs">
                                                    {row.expected_closing_amount !==
                                                    null
                                                        ? formatMoney(
                                                              row.expected_closing_amount,
                                                              symbol,
                                                          )
                                                        : '—'}
                                                </td>
                                                <td className="py-2.5 pr-3 text-right font-mono text-xs">
                                                    {row.counted_closing_amount !==
                                                    null
                                                        ? formatMoney(
                                                              row.counted_closing_amount,
                                                              symbol,
                                                          )
                                                        : '—'}
                                                </td>
                                                <td className="py-2.5 text-right font-mono text-xs">
                                                    {row.discrepancy_amount !==
                                                    null ? (
                                                        <div className="space-y-0.5">
                                                            <Badge
                                                                variant={
                                                                    isDiscrepancy
                                                                        ? 'destructive'
                                                                        : 'success'
                                                                }
                                                            >
                                                                {formatMoney(
                                                                    row.discrepancy_amount,
                                                                    symbol,
                                                                )}
                                                            </Badge>
                                                            {row.closing_notes && (
                                                                <p className="max-w-48 truncate text-[11px] text-muted-foreground">
                                                                    {
                                                                        row.closing_notes
                                                                    }
                                                                </p>
                                                            )}
                                                        </div>
                                                    ) : (
                                                        '—'
                                                    )}
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
                    )}

                    {history.last_page > 1 && (
                        <div className="flex items-center justify-between pt-2">
                            <p className="text-xs text-muted-foreground">
                                Página {history.current_page} de{' '}
                                {history.last_page}
                            </p>
                            <div className="flex gap-2">
                                {history.prev_page_url && (
                                    <Button variant="outline" size="sm" asChild>
                                        <Link href={history.prev_page_url}>
                                            Anterior
                                        </Link>
                                    </Button>
                                )}
                                {history.next_page_url && (
                                    <Button variant="outline" size="sm" asChild>
                                        <Link href={history.next_page_url}>
                                            Siguiente
                                        </Link>
                                    </Button>
                                )}
                            </div>
                        </div>
                    )}
                </CardContent>
            </Card>

            {/* Open Register Dialog */}
            <Dialog open={openDialog} onOpenChange={setOpenDialog}>
                <DialogContent>
                    <form onSubmit={handleOpenRegister} className="space-y-4">
                        <DialogHeader>
                            <DialogTitle>Abrir caja chica</DialogTitle>
                            <DialogDescription>
                                Registra el fondo inicial de apertura en
                                efectivo para habilitar cobros y movimientos de
                                caja en esta sucursal.
                            </DialogDescription>
                        </DialogHeader>

                        {isAllBranchesMode &&
                            branchContext &&
                            branchContext.available_branches.length > 0 && (
                                <div className="space-y-2">
                                    <Label htmlFor="cash_open_branch">
                                        Sucursal
                                    </Label>
                                    <Select
                                        value={openForm.data.branch_id}
                                        onValueChange={(value) =>
                                            openForm.setData('branch_id', value)
                                        }
                                    >
                                        <SelectTrigger id="cash_open_branch">
                                            <SelectValue placeholder="Seleccionar sucursal..." />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {branchContext.available_branches.map(
                                                (branch) => (
                                                    <SelectItem
                                                        key={branch.id}
                                                        value={String(
                                                            branch.id,
                                                        )}
                                                    >
                                                        {branch.code} —{' '}
                                                        {branch.name}
                                                        {branch.is_main
                                                            ? ' (Principal)'
                                                            : ''}
                                                    </SelectItem>
                                                ),
                                            )}
                                        </SelectContent>
                                    </Select>
                                    <InputError
                                        message={openForm.errors.branch_id}
                                    />
                                </div>
                            )}

                        <div className="space-y-2">
                            <Label htmlFor="opening_amount">
                                Monto inicial ({symbol})
                            </Label>
                            <Input
                                id="opening_amount"
                                type="number"
                                step="0.01"
                                min="0"
                                required
                                value={openForm.data.opening_amount}
                                onChange={(e) =>
                                    openForm.setData(
                                        'opening_amount',
                                        e.target.value,
                                    )
                                }
                            />
                            <InputError
                                message={openForm.errors.opening_amount}
                            />
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="opening_notes">
                                Observaciones de apertura (opcional)
                            </Label>
                            <Textarea
                                id="opening_notes"
                                rows={2}
                                value={openForm.data.opening_notes}
                                onChange={(e) =>
                                    openForm.setData(
                                        'opening_notes',
                                        e.target.value,
                                    )
                                }
                                placeholder="Ej.: Fondo fijo para sencillo y vueltos"
                            />
                            <InputError
                                message={openForm.errors.opening_notes}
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
                                disabled={openForm.processing}
                            >
                                Confirmar apertura
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Manual Cash Movement Dialog */}
            <Dialog open={movementDialog} onOpenChange={setMovementDialog}>
                <DialogContent>
                    <form onSubmit={handleStoreMovement} className="space-y-4">
                        <DialogHeader>
                            <DialogTitle>
                                Registrar movimiento manual de caja
                            </DialogTitle>
                            <DialogDescription>
                                Todo ingreso o egreso manual requiere concepto y
                                documento de sustento y queda registrado en la
                                bitácora de auditoría.
                            </DialogDescription>
                        </DialogHeader>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="space-y-2">
                                <Label>Tipo de movimiento</Label>
                                <Select
                                    value={movementForm.data.direction}
                                    onValueChange={(val) =>
                                        movementForm.setData(
                                            'direction',
                                            val as 'in' | 'out',
                                        )
                                    }
                                >
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="in">
                                            Ingreso manual (+)
                                        </SelectItem>
                                        <SelectItem value="out">
                                            Egreso manual (−)
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <InputError
                                    message={movementForm.errors.direction}
                                />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="mov_amount">
                                    Monto ({symbol})
                                </Label>
                                <Input
                                    id="mov_amount"
                                    type="number"
                                    step="0.01"
                                    min="0.01"
                                    required
                                    value={movementForm.data.amount}
                                    onChange={(e) =>
                                        movementForm.setData(
                                            'amount',
                                            e.target.value,
                                        )
                                    }
                                />
                                <InputError
                                    message={movementForm.errors.amount}
                                />
                            </div>
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="mov_concept">Concepto</Label>
                            <Input
                                id="mov_concept"
                                required
                                value={movementForm.data.concept}
                                onChange={(e) =>
                                    movementForm.setData(
                                        'concept',
                                        e.target.value,
                                    )
                                }
                                placeholder="Ej.: Compra de gasolina para pruebas o reposición de sencillo"
                            />
                            <InputError message={movementForm.errors.concept} />
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="mov_ref">
                                Documento o sustento
                            </Label>
                            <Input
                                id="mov_ref"
                                required
                                value={movementForm.data.reference_document}
                                onChange={(e) =>
                                    movementForm.setData(
                                        'reference_document',
                                        e.target.value,
                                    )
                                }
                                placeholder="Ej.: Recibo interno #012 / Boleta B001-452"
                            />
                            <InputError
                                message={movementForm.errors.reference_document}
                            />
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="mov_notes">
                                Notas adicionales (opcional)
                            </Label>
                            <Textarea
                                id="mov_notes"
                                rows={2}
                                value={movementForm.data.notes}
                                onChange={(e) =>
                                    movementForm.setData(
                                        'notes',
                                        e.target.value,
                                    )
                                }
                            />
                            <InputError message={movementForm.errors.notes} />
                        </div>

                        <DialogFooter>
                            <DialogClose asChild>
                                <Button type="button" variant="outline">
                                    Cancelar
                                </Button>
                            </DialogClose>
                            <Button
                                type="submit"
                                disabled={movementForm.processing}
                            >
                                Registrar movimiento
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Close / Arqueo Dialog */}
            <Dialog open={closeDialog} onOpenChange={setCloseDialog}>
                <DialogContent>
                    <form onSubmit={handleCloseRegister} className="space-y-4">
                        <DialogHeader>
                            <DialogTitle>Arqueo y cierre de caja</DialogTitle>
                            <DialogDescription>
                                Ingresa el efectivo contado físicamente. El
                                servidor calculará el saldo teórico y auditará
                                cualquier diferencia.
                            </DialogDescription>
                        </DialogHeader>

                        <div className="rounded-lg border bg-muted/40 p-3 text-sm">
                            <div className="flex items-center justify-between">
                                <span className="text-muted-foreground">
                                    Saldo teórico esperado:
                                </span>
                                <span className="font-mono font-bold">
                                    {formatMoney(expectedBalance, symbol)}
                                </span>
                            </div>
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="counted_closing_amount">
                                Monto físico contado ({symbol})
                            </Label>
                            <Input
                                id="counted_closing_amount"
                                type="number"
                                step="0.01"
                                min="0"
                                required
                                value={closeForm.data.counted_closing_amount}
                                onChange={(e) =>
                                    closeForm.setData(
                                        'counted_closing_amount',
                                        e.target.value,
                                    )
                                }
                            />
                            <InputError
                                message={
                                    closeForm.errors.counted_closing_amount
                                }
                            />
                        </div>

                        <Alert
                            variant={
                                hasPreviewDiscrepancy ? 'warning' : 'success'
                            }
                        >
                            {hasPreviewDiscrepancy ? (
                                <AlertTriangle />
                            ) : (
                                <CheckCircle2 />
                            )}
                            <AlertDescription>
                                {hasPreviewDiscrepancy
                                    ? `Descuadre estimado: ${formatMoney(previewDiscrepancy, symbol)}. Debes ingresar una justificación obligatoria que quedará auditada.`
                                    : 'Arqueo cuadrado (diferencia S/ 0.00).'}
                            </AlertDescription>
                        </Alert>

                        <div className="space-y-2">
                            <Label htmlFor="closing_notes">
                                Observación de cierre{' '}
                                {hasPreviewDiscrepancy
                                    ? '(obligatoria por descuadre)'
                                    : '(opcional)'}
                            </Label>
                            <Textarea
                                id="closing_notes"
                                rows={3}
                                required={hasPreviewDiscrepancy}
                                value={closeForm.data.closing_notes}
                                onChange={(e) =>
                                    closeForm.setData(
                                        'closing_notes',
                                        e.target.value,
                                    )
                                }
                                placeholder="Detalla el motivo del sobrante/faltante o notas del turno..."
                            />
                            <InputError
                                message={closeForm.errors.closing_notes}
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
                                variant="destructive"
                                disabled={closeForm.processing}
                            >
                                Confirmar cierre de caja
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
            {/* Exclusive Collection Dialog for Pending Receipts */}
            <Dialog
                open={collectingInvoice !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setCollectingInvoice(null);
                    }
                }}
            >
                <DialogContent className="max-w-lg">
                    <form onSubmit={handleCollectSubmit} className="space-y-4">
                        <DialogHeader>
                            <DialogTitle>
                                Cobrar Boleta #{collectingInvoice?.full_number}
                            </DialogTitle>
                            <DialogDescription>
                                Cliente: {collectingInvoice?.client_name} ·
                                Tarifa{' '}
                                {collectingInvoice
                                    ? PRICE_TIER_LABELS[
                                          collectingInvoice.price_tier
                                      ]
                                    : ''}
                                . Los precios están bloqueados y sin IGV.
                            </DialogDescription>
                        </DialogHeader>

                        {collectingInvoice && (
                            <div className="space-y-2 rounded-lg border bg-muted/20 p-3 text-xs">
                                {collectingInvoice.items.map((item) => (
                                    <div
                                        key={item.id}
                                        className="flex justify-between gap-2"
                                    >
                                        <span className="truncate">
                                            {item.quantity} × {item.description}
                                        </span>
                                        <span className="font-mono font-medium">
                                            {formatMoney(
                                                item.line_total,
                                                symbol,
                                            )}
                                        </span>
                                    </div>
                                ))}
                                <div className="flex justify-between border-t pt-2 text-sm font-bold">
                                    <span>
                                        Monto final a cobrar (bloqueado)
                                    </span>
                                    <span className="font-mono text-primary">
                                        {formatMoney(
                                            collectingInvoice.balance_due,
                                            symbol,
                                        )}
                                    </span>
                                </div>
                            </div>
                        )}

                        <div className="space-y-2">
                            <Label htmlFor="col_method">Medio de pago</Label>
                            <Select
                                value={collectForm.data.payment_method}
                                onValueChange={(v) =>
                                    collectForm.setData(
                                        'payment_method',
                                        v as PaymentMethodCode,
                                    )
                                }
                            >
                                <SelectTrigger id="col_method">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {COLLECT_METHODS.map((m) => (
                                        <SelectItem key={m} value={m}>
                                            {PAYMENT_METHOD_LABELS[m]}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError
                                message={collectForm.errors.payment_method}
                            />
                        </div>

                        {collectForm.data.payment_method ===
                            'bank_transfer' && (
                            <div className="space-y-2">
                                <Label htmlFor="col_bank">Banco</Label>
                                <Select
                                    value={collectForm.data.bank_id}
                                    onValueChange={(v) =>
                                        collectForm.setData('bank_id', v)
                                    }
                                >
                                    <SelectTrigger id="col_bank">
                                        <SelectValue placeholder="Seleccionar banco..." />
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

                        {(collectForm.data.payment_method === 'yape' ||
                            collectForm.data.payment_method === 'plin') && (
                            <div className="space-y-2">
                                <Label htmlFor="col_yape">
                                    Cuenta Yape / Plin
                                </Label>
                                <Select
                                    value={collectForm.data.yape_account_id}
                                    onValueChange={(v) =>
                                        collectForm.setData(
                                            'yape_account_id',
                                            v,
                                        )
                                    }
                                >
                                    <SelectTrigger id="col_yape">
                                        <SelectValue placeholder="Seleccionar cuenta..." />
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

                        {collectForm.data.payment_method !== 'cash' && (
                            <div className="space-y-2">
                                <Label htmlFor="col_ref">
                                    N° de operación / referencia (opcional)
                                </Label>
                                <Input
                                    id="col_ref"
                                    value={collectForm.data.reference_number}
                                    onChange={(e) =>
                                        collectForm.setData(
                                            'reference_number',
                                            e.target.value,
                                        )
                                    }
                                    placeholder="Ej.: OP-123456"
                                />
                            </div>
                        )}

                        <DialogFooter>
                            <DialogClose asChild>
                                <Button type="button" variant="outline">
                                    Cancelar
                                </Button>
                            </DialogClose>
                            <Button
                                type="submit"
                                disabled={collectForm.processing}
                            >
                                {collectForm.processing
                                    ? 'Cobrando...'
                                    : 'Confirmar cobro y cerrar boleta'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
