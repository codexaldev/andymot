import { Link, useForm, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowDownCircle,
    ArrowUpCircle,
    CheckCircle2,
    Lock,
    LockOpen,
    PlusCircle,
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
    SharedPageProps,
} from '@/types';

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
    openRegister: OpenCashRegisterDetail | null;
    activeMovements: CashMovementRow[];
    history: PaginatedHistory;
};

export default function CashRegistersPage({
    isGlobalReadOnly,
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

    return (
        <AppLayout
            title="Caja chica"
            subtitle="Control de apertura, cobros en efectivo, ingresos/egresos manuales con sustento y arqueo al cierre por sucursal"
        >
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
        </AppLayout>
    );
}
