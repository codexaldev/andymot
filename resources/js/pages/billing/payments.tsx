import { Link, router, useForm } from '@inertiajs/react';
import {
    AlertTriangle,
    Ban,
    FilterX,
    Link2,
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
    PAYMENT_DIRECTION_LABELS,
    PAYMENT_METHOD_LABELS,
    PAYMENT_STATUS_LABELS,
    PAYMENT_TARGET_TYPE_LABELS,
} from '@/lib/labels';
import { index as cashRegistersIndex } from '@/routes/cash-registers';
import paymentsRoutes, {
    allocate as paymentsAllocate,
    index as paymentsIndex,
} from '@/routes/payments';
import { store as paymentsCustomerStore } from '@/routes/payments/customer';
import type {
    BankOption,
    OpenCashRegisterBadge,
    PaymentListItem,
    PaymentMethodCode,
    YapeAccountOption,
} from '@/types';

type OpenInvoiceOption = {
    id: number;
    full_number: string;
    client_id: number;
    client_name: string;
    total: string;
    balance_due: string;
    due_date: string | null;
};

type PaginatedPayments = {
    data: PaymentListItem[];
    current_page: number;
    last_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

type PaymentsPageProps = {
    payments: PaginatedPayments;
    openInvoices: OpenInvoiceOption[];
    clients: Array<{ id: number; document_number: string; full_name: string }>;
    banks: BankOption[];
    yapeAccounts: YapeAccountOption[];
    openCashRegister: OpenCashRegisterBadge | null;
    canCreate: boolean;
    canVoid: boolean;
    filters: {
        direction: string;
        status: string;
        payment_method: string;
        search: string;
    };
};

const PAYMENT_METHODS: readonly PaymentMethodCode[] = [
    'cash',
    'yape',
    'plin',
    'bank_transfer',
    'card',
];

export default function PaymentsIndex({
    payments,
    openInvoices,
    banks,
    yapeAccounts,
    openCashRegister,
    canCreate,
    canVoid,
    filters,
}: PaymentsPageProps) {
    const [search, setSearch] = useState(filters.search);
    const [direction, setDirection] = useState(filters.direction || 'all');
    const [status, setStatus] = useState(filters.status || 'all');

    // Create customer payment dialog
    const [createOpen, setCreateOpen] = useState(false);
    const createForm = useForm({
        payment_method: 'cash' as PaymentMethodCode,
        bank_id: banks[0] ? String(banks[0].id) : '',
        yape_account_id: yapeAccounts[0] ? String(yapeAccounts[0].id) : '',
        amount: '',
        reference_number: '',
        notes: '',
        allocations: [
            {
                invoice_id: openInvoices[0] ? String(openInvoices[0].id) : '',
                amount: openInvoices[0] ? openInvoices[0].balance_due : '',
            },
        ],
    });

    // Allocate existing advance payment dialog
    const [allocateTarget, setAllocateTarget] =
        useState<PaymentListItem | null>(null);
    const allocateForm = useForm({
        notes: '',
        allocations: [
            {
                invoice_id: openInvoices[0] ? String(openInvoices[0].id) : '',
                amount: '',
            },
        ],
    });

    // Void payment dialog
    const [voidTarget, setVoidTarget] = useState<PaymentListItem | null>(null);
    const voidForm = useForm({
        void_reason: '',
    });

    function applyFilters(next: {
        search?: string;
        direction?: string;
        status?: string;
    }): void {
        const s = next.search ?? search;
        const d = next.direction ?? direction;
        const st = next.status ?? status;
        const query: Record<string, string> = {};
        if (s.trim() !== '') {
            query.search = s.trim();
        }
        if (d !== 'all') {
            query.direction = d;
        }
        if (st !== 'all') {
            query.status = st;
        }
        router.get(
            paymentsIndex.url({ query }),
            {},
            { preserveState: true, replace: true },
        );
    }

    function openCreateModal(): void {
        const firstInv = openInvoices[0];
        createForm.setData({
            payment_method: 'cash',
            bank_id: banks[0] ? String(banks[0].id) : '',
            yape_account_id: yapeAccounts[0] ? String(yapeAccounts[0].id) : '',
            amount: firstInv ? firstInv.balance_due : '',
            reference_number: '',
            notes: '',
            allocations: firstInv
                ? [
                      {
                          invoice_id: String(firstInv.id),
                          amount: firstInv.balance_due,
                      },
                  ]
                : [{ invoice_id: '', amount: '' }],
        });
        createForm.clearErrors();
        setCreateOpen(true);
    }

    function submitCreate(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        createForm.transform((data) => ({
            ...data,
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
            allocations: data.allocations
                .filter((a) => a.invoice_id !== '' && Number(a.amount) > 0)
                .map((a) => ({
                    invoice_id: Number(a.invoice_id),
                    amount: a.amount,
                })),
        }));

        createForm.post(paymentsCustomerStore.url(), {
            preserveScroll: true,
            onSuccess: () => setCreateOpen(false),
        });
    }

    function openAllocateModal(payment: PaymentListItem): void {
        setAllocateTarget(payment);
        const matchingInv =
            openInvoices.find((inv) => inv.client_id === payment.client_id) ??
            openInvoices[0];
        allocateForm.setData({
            notes: '',
            allocations: [
                {
                    invoice_id: matchingInv ? String(matchingInv.id) : '',
                    amount: payment.unallocated_amount,
                },
            ],
        });
        allocateForm.clearErrors();
    }

    function submitAllocate(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        if (!allocateTarget) {
            return;
        }
        allocateForm.transform((data) => ({
            ...data,
            allocations: data.allocations
                .filter((a) => a.invoice_id !== '' && Number(a.amount) > 0)
                .map((a) => ({
                    invoice_id: Number(a.invoice_id),
                    amount: a.amount,
                })),
        }));

        allocateForm.post(paymentsAllocate.url(allocateTarget.id), {
            preserveScroll: true,
            onSuccess: () => setAllocateTarget(null),
        });
    }

    function submitVoid(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        if (!voidTarget) {
            return;
        }

        voidForm.post(paymentsRoutes.void.url(voidTarget.id), {
            preserveScroll: true,
            onSuccess: () => {
                setVoidTarget(null);
                voidForm.reset();
            },
        });
    }

    return (
        <AppLayout
            title="Pagos, adelantos e imputaciones"
            subtitle="Registro inmutable de cobros, adelantos de órdenes, abonos CxP y anulaciones auditadas sin mutar comprobantes"
        >
            {canCreate && !openCashRegister && (
                <Alert variant="warning">
                    <AlertTriangle />
                    <AlertDescription className="flex flex-wrap items-center justify-between gap-2 text-xs">
                        <span>
                            Sin caja chica abierta en esta sucursal. Los cobros
                            o egresos en <strong>Efectivo</strong> serán
                            rechazados hasta abrir un turno de caja.
                        </span>
                        <Button variant="outline" size="sm" asChild>
                            <Link href={cashRegistersIndex.url()}>
                                Abrir caja chica
                            </Link>
                        </Button>
                    </AlertDescription>
                </Alert>
            )}

            <Card>
                <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-2 pb-3">
                    <div>
                        <CardTitle className="flex items-center gap-2 text-base">
                            <Wallet className="size-5 text-primary" />
                            Movimientos de pagos ({payments.total})
                        </CardTitle>
                        <CardDescription>
                            Un pago puede imputarse a uno o varios comprobantes
                            de la misma sucursal; los pagos anulados liberan el
                            saldo derivado automáticamente.
                        </CardDescription>
                    </div>
                    {canCreate && (
                        <Button
                            type="button"
                            size="sm"
                            disabled={openInvoices.length === 0}
                            onClick={openCreateModal}
                        >
                            <Plus className="size-4" />
                            Registrar cobro a cliente
                        </Button>
                    )}
                </CardHeader>
                <CardContent className="space-y-4">
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            applyFilters({});
                        }}
                        className="grid gap-3 sm:grid-cols-12"
                    >
                        <div className="relative sm:col-span-5">
                            <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                            <Input
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="Buscar por código PAG, cliente, proveedor o N° operación..."
                                className="pl-9"
                            />
                        </div>
                        <div className="sm:col-span-3">
                            <Select
                                value={direction}
                                onValueChange={(v) => {
                                    setDirection(v);
                                    applyFilters({ direction: v });
                                }}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Dirección" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">
                                        Ingresos y egresos
                                    </SelectItem>
                                    <SelectItem value="in">
                                        Ingresos (Clientes)
                                    </SelectItem>
                                    <SelectItem value="out">
                                        Egresos (Proveedores / Reembolsos)
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                        <div className="sm:col-span-2">
                            <Select
                                value={status}
                                onValueChange={(v) => {
                                    setStatus(v);
                                    applyFilters({ status: v });
                                }}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Estado" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">Todos</SelectItem>
                                    <SelectItem value="active">
                                        Vigentes
                                    </SelectItem>
                                    <SelectItem value="voided">
                                        Anulados
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                        <div className="flex gap-2 sm:col-span-2">
                            <Button
                                type="submit"
                                variant="outline"
                                className="flex-1"
                            >
                                Filtrar
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                aria-label="Limpiar filtros"
                                onClick={() => {
                                    setSearch('');
                                    setDirection('all');
                                    setStatus('all');
                                    router.get(
                                        paymentsIndex.url(),
                                        {},
                                        { replace: true },
                                    );
                                }}
                            >
                                <FilterX className="size-4" />
                            </Button>
                        </div>
                    </form>

                    <div
                        tabIndex={0}
                        role="region"
                        aria-label="Historial de pagos e imputaciones"
                        className="overflow-x-auto rounded-lg border"
                    >
                        <table className="w-full text-left text-xs">
                            <thead className="border-b bg-muted/50 text-muted-foreground uppercase">
                                <tr>
                                    <th scope="col" className="px-3 py-2.5">
                                        Código / Fecha
                                    </th>
                                    <th scope="col" className="px-3 py-2.5">
                                        Cliente / Proveedor
                                    </th>
                                    <th scope="col" className="px-3 py-2.5">
                                        Medio / Imputaciones
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-3 py-2.5 text-right"
                                    >
                                        Importe / Libre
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
                                {payments.data.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={5}
                                            className="px-4 py-8 text-center text-muted-foreground"
                                        >
                                            No se registran pagos con los
                                            filtros aplicados.
                                        </td>
                                    </tr>
                                ) : (
                                    payments.data.map((pay) => (
                                        <tr
                                            key={pay.id}
                                            className={
                                                pay.status === 'voided'
                                                    ? 'bg-muted/30 opacity-65'
                                                    : undefined
                                            }
                                        >
                                            <td className="px-3 py-2.5">
                                                <div className="flex flex-wrap items-center gap-1.5">
                                                    <span className="font-mono font-bold">
                                                        {pay.payment_code}
                                                    </span>
                                                    <Badge
                                                        variant={
                                                            pay.direction ===
                                                            'in'
                                                                ? 'success'
                                                                : 'secondary'
                                                        }
                                                    >
                                                        {
                                                            PAYMENT_DIRECTION_LABELS[
                                                                pay.direction
                                                            ]
                                                        }
                                                    </Badge>
                                                    <Badge
                                                        variant={
                                                            pay.status ===
                                                            'active'
                                                                ? 'outline'
                                                                : 'destructive'
                                                        }
                                                    >
                                                        {
                                                            PAYMENT_STATUS_LABELS[
                                                                pay.status
                                                            ]
                                                        }
                                                    </Badge>
                                                </div>
                                                <p className="mt-0.5 font-mono text-[11px] text-muted-foreground">
                                                    {pay.branch_code} ·{' '}
                                                    {pay.paid_at}
                                                </p>
                                            </td>
                                            <td className="px-3 py-2.5">
                                                <p className="font-medium">
                                                    {pay.party_name}
                                                </p>
                                                <p className="text-[11px] text-muted-foreground">
                                                    {
                                                        PAYMENT_TARGET_TYPE_LABELS[
                                                            pay.target_type
                                                        ]
                                                    }
                                                </p>
                                                {pay.service_order_code && (
                                                    <Badge
                                                        variant="outline"
                                                        className="mt-1 font-mono"
                                                    >
                                                        Adelanto{' '}
                                                        {pay.service_order_code}
                                                    </Badge>
                                                )}
                                            </td>
                                            <td className="px-3 py-2.5">
                                                <p className="font-medium">
                                                    {
                                                        PAYMENT_METHOD_LABELS[
                                                            pay.payment_method
                                                        ]
                                                    }
                                                    {pay.account_label
                                                        ? ` · ${pay.account_label}`
                                                        : ''}
                                                </p>
                                                {pay.reference_number && (
                                                    <p className="font-mono text-[11px] text-muted-foreground">
                                                        Op.:{' '}
                                                        {pay.reference_number}
                                                    </p>
                                                )}
                                                {pay.allocations.length > 0 && (
                                                    <div className="mt-1 flex flex-wrap gap-1">
                                                        {pay.allocations.map(
                                                            (al) => (
                                                                <Badge
                                                                    key={al.id}
                                                                    variant="secondary"
                                                                    className="font-mono text-[10px]"
                                                                >
                                                                    {
                                                                        al.document_number
                                                                    }
                                                                    :{' '}
                                                                    {formatMoney(
                                                                        al.amount,
                                                                        'S/',
                                                                    )}
                                                                </Badge>
                                                            ),
                                                        )}
                                                    </div>
                                                )}
                                                {pay.void_reason && (
                                                    <p className="mt-1 text-[11px] text-destructive">
                                                        Anulado:{' '}
                                                        {pay.void_reason}
                                                    </p>
                                                )}
                                            </td>
                                            <td className="px-3 py-2.5 text-right font-mono whitespace-nowrap">
                                                <p className="font-bold">
                                                    {formatMoney(
                                                        pay.amount_pen,
                                                        'S/',
                                                    )}
                                                </p>
                                                {Number(
                                                    pay.unallocated_amount,
                                                ) > 0 && (
                                                    <p className="text-[11px] text-amber-700">
                                                        Libre:{' '}
                                                        {formatMoney(
                                                            pay.unallocated_amount,
                                                            'S/',
                                                        )}
                                                    </p>
                                                )}
                                            </td>
                                            <td className="px-3 py-2.5 text-right whitespace-nowrap">
                                                <div className="inline-flex gap-1">
                                                    {canCreate &&
                                                        pay.status ===
                                                            'active' &&
                                                        pay.direction ===
                                                            'in' &&
                                                        Number(
                                                            pay.unallocated_amount,
                                                        ) > 0 &&
                                                        openInvoices.length >
                                                            0 && (
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                variant="outline"
                                                                className="h-7 px-2 text-[11px]"
                                                                onClick={() =>
                                                                    openAllocateModal(
                                                                        pay,
                                                                    )
                                                                }
                                                            >
                                                                <Link2 className="size-3.5" />
                                                                Imputar
                                                            </Button>
                                                        )}
                                                    {canVoid &&
                                                        pay.status ===
                                                            'active' &&
                                                        pay.target_type !==
                                                            'customer_refund' && (
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                variant="ghost"
                                                                className="h-7 px-2 text-[11px] text-destructive"
                                                                onClick={() => {
                                                                    setVoidTarget(
                                                                        pay,
                                                                    );
                                                                    voidForm.setData(
                                                                        'void_reason',
                                                                        '',
                                                                    );
                                                                    voidForm.clearErrors();
                                                                }}
                                                            >
                                                                <Ban className="size-3.5" />
                                                                Anular
                                                            </Button>
                                                        )}
                                                </div>
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>

                    {payments.last_page > 1 && (
                        <div className="flex items-center justify-between text-xs text-muted-foreground">
                            <span>
                                Página {payments.current_page} de{' '}
                                {payments.last_page}
                            </span>
                            <div className="flex gap-2">
                                {payments.prev_page_url && (
                                    <Button variant="outline" size="sm" asChild>
                                        <Link href={payments.prev_page_url}>
                                            Anterior
                                        </Link>
                                    </Button>
                                )}
                                {payments.next_page_url && (
                                    <Button variant="outline" size="sm" asChild>
                                        <Link href={payments.next_page_url}>
                                            Siguiente
                                        </Link>
                                    </Button>
                                )}
                            </div>
                        </div>
                    )}
                </CardContent>
            </Card>

            {/* Record Customer Payment Dialog */}
            <Dialog open={createOpen} onOpenChange={setCreateOpen}>
                <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>Registrar cobro a cliente</DialogTitle>
                        <DialogDescription>
                            Puedes imputar un solo pago a uno o varios
                            comprobantes de la misma sucursal.
                        </DialogDescription>
                    </DialogHeader>
                    <form
                        onSubmit={submitCreate}
                        className="space-y-3"
                        noValidate
                    >
                        <div className="grid gap-3 sm:grid-cols-2">
                            <div className="space-y-1">
                                <Label htmlFor="pay_method">
                                    Medio de pago *
                                </Label>
                                <Select
                                    value={createForm.data.payment_method}
                                    onValueChange={(v) =>
                                        createForm.setData(
                                            'payment_method',
                                            v as PaymentMethodCode,
                                        )
                                    }
                                >
                                    <SelectTrigger id="pay_method">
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
                                <Label htmlFor="pay_amount">
                                    Monto total (S/) *
                                </Label>
                                <Input
                                    id="pay_amount"
                                    type="number"
                                    step="0.01"
                                    min="0.01"
                                    className="font-mono"
                                    value={createForm.data.amount}
                                    onChange={(e) =>
                                        createForm.setData(
                                            'amount',
                                            e.target.value,
                                        )
                                    }
                                />
                                <InputError
                                    message={createForm.errors.amount}
                                />
                            </div>
                        </div>

                        {createForm.data.payment_method === 'bank_transfer' && (
                            <div className="space-y-1">
                                <Label htmlFor="pay_bank">Banco *</Label>
                                <Select
                                    value={createForm.data.bank_id}
                                    onValueChange={(v) =>
                                        createForm.setData('bank_id', v)
                                    }
                                >
                                    <SelectTrigger id="pay_bank">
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
                                <InputError
                                    message={createForm.errors.bank_id}
                                />
                            </div>
                        )}

                        {(createForm.data.payment_method === 'yape' ||
                            createForm.data.payment_method === 'plin') && (
                            <div className="space-y-1">
                                <Label htmlFor="pay_yape">
                                    Cuenta Yape / Plin *
                                </Label>
                                <Select
                                    value={createForm.data.yape_account_id}
                                    onValueChange={(v) =>
                                        createForm.setData('yape_account_id', v)
                                    }
                                >
                                    <SelectTrigger id="pay_yape">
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
                                <InputError
                                    message={createForm.errors.yape_account_id}
                                />
                            </div>
                        )}

                        <div className="space-y-1">
                            <Label htmlFor="pay_ref">
                                N° operación / referencia
                            </Label>
                            <Input
                                id="pay_ref"
                                value={createForm.data.reference_number}
                                onChange={(e) =>
                                    createForm.setData(
                                        'reference_number',
                                        e.target.value,
                                    )
                                }
                            />
                        </div>

                        <div className="space-y-2 rounded-lg border p-2.5">
                            <div className="flex items-center justify-between">
                                <span className="text-xs font-semibold">
                                    Comprobantes a imputar
                                </span>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    onClick={() =>
                                        createForm.setData('allocations', [
                                            ...createForm.data.allocations,
                                            { invoice_id: '', amount: '' },
                                        ])
                                    }
                                >
                                    <Plus className="size-3.5" />
                                    Añadir comprobante
                                </Button>
                            </div>
                            <InputError
                                message={createForm.errors.allocations}
                            />
                            {createForm.data.allocations.map((row, idx) => (
                                <div
                                    key={idx}
                                    className="grid grid-cols-12 gap-2"
                                >
                                    <div className="col-span-8">
                                        <Select
                                            value={row.invoice_id}
                                            onValueChange={(v) => {
                                                const inv = openInvoices.find(
                                                    (i) => String(i.id) === v,
                                                );
                                                const next =
                                                    createForm.data.allocations.map(
                                                        (r, i) =>
                                                            i === idx
                                                                ? {
                                                                      invoice_id:
                                                                          v,
                                                                      amount:
                                                                          inv?.balance_due ??
                                                                          r.amount,
                                                                  }
                                                                : r,
                                                    );
                                                createForm.setData(
                                                    'allocations',
                                                    next,
                                                );
                                            }}
                                        >
                                            <SelectTrigger className="h-8 text-xs">
                                                <SelectValue placeholder="Comprobante..." />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {openInvoices.map((inv) => (
                                                    <SelectItem
                                                        key={inv.id}
                                                        value={String(inv.id)}
                                                    >
                                                        {inv.full_number} —{' '}
                                                        {inv.client_name} (Saldo
                                                        S/ {inv.balance_due})
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    </div>
                                    <div className="col-span-4">
                                        <Input
                                            type="number"
                                            step="0.01"
                                            min="0.01"
                                            className="h-8 font-mono text-xs"
                                            value={row.amount}
                                            onChange={(e) => {
                                                const next =
                                                    createForm.data.allocations.map(
                                                        (r, i) =>
                                                            i === idx
                                                                ? {
                                                                      ...r,
                                                                      amount: e
                                                                          .target
                                                                          .value,
                                                                  }
                                                                : r,
                                                    );
                                                createForm.setData(
                                                    'allocations',
                                                    next,
                                                );
                                            }}
                                            placeholder="0.00"
                                        />
                                    </div>
                                </div>
                            ))}
                        </div>

                        <div className="space-y-1">
                            <Label htmlFor="pay_notes">Observaciones</Label>
                            <Textarea
                                id="pay_notes"
                                rows={2}
                                value={createForm.data.notes}
                                onChange={(e) =>
                                    createForm.setData('notes', e.target.value)
                                }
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
                                disabled={createForm.processing}
                            >
                                Registrar e imputar
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Allocate Existing Payment Dialog */}
            <Dialog
                open={allocateTarget !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setAllocateTarget(null);
                    }
                }}
            >
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>
                            Imputar saldo de {allocateTarget?.payment_code}
                        </DialogTitle>
                        <DialogDescription>
                            Saldo disponible para imputar:{' '}
                            <strong className="font-mono">
                                {formatMoney(
                                    allocateTarget?.unallocated_amount ?? '0',
                                    'S/',
                                )}
                            </strong>
                        </DialogDescription>
                    </DialogHeader>
                    <form
                        onSubmit={submitAllocate}
                        className="space-y-3"
                        noValidate
                    >
                        {allocateForm.data.allocations.map((row, idx) => (
                            <div key={idx} className="space-y-2">
                                <Label>Comprobante de la misma sucursal</Label>
                                <Select
                                    value={row.invoice_id}
                                    onValueChange={(v) =>
                                        allocateForm.setData('allocations', [
                                            { ...row, invoice_id: v },
                                        ])
                                    }
                                >
                                    <SelectTrigger>
                                        <SelectValue placeholder="Seleccionar comprobante..." />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {openInvoices.map((inv) => (
                                            <SelectItem
                                                key={inv.id}
                                                value={String(inv.id)}
                                            >
                                                {inv.full_number} —{' '}
                                                {inv.client_name} (Saldo S/{' '}
                                                {inv.balance_due})
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <Label>Monto a imputar (S/)</Label>
                                <Input
                                    type="number"
                                    step="0.01"
                                    min="0.01"
                                    className="font-mono"
                                    value={row.amount}
                                    onChange={(e) =>
                                        allocateForm.setData('allocations', [
                                            { ...row, amount: e.target.value },
                                        ])
                                    }
                                />
                            </div>
                        ))}
                        <InputError message={allocateForm.errors.allocations} />
                        <DialogFooter>
                            <DialogClose asChild>
                                <Button type="button" variant="outline">
                                    Cancelar
                                </Button>
                            </DialogClose>
                            <Button
                                type="submit"
                                disabled={allocateForm.processing}
                            >
                                Confirmar imputación
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Void Payment Dialog */}
            <Dialog
                open={voidTarget !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setVoidTarget(null);
                    }
                }}
            >
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>
                            Anular pago {voidTarget?.payment_code}
                        </DialogTitle>
                        <DialogDescription>
                            El pago no se elimina físicamente: quedará en estado
                            Anulado y el saldo de los comprobantes imputados se
                            recalculará automáticamente sin mutar el
                            comprobante.
                        </DialogDescription>
                    </DialogHeader>
                    <form
                        onSubmit={submitVoid}
                        className="space-y-3"
                        noValidate
                    >
                        <div className="space-y-1">
                            <Label htmlFor="void_reason">
                                Motivo de anulación *
                            </Label>
                            <Textarea
                                id="void_reason"
                                rows={3}
                                value={voidForm.data.void_reason}
                                onChange={(e) =>
                                    voidForm.setData(
                                        'void_reason',
                                        e.target.value,
                                    )
                                }
                                placeholder="Operación duplicada, transferencia rechazada por el banco..."
                            />
                            <InputError message={voidForm.errors.void_reason} />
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
                                disabled={voidForm.processing}
                            >
                                Confirmar anulación
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
