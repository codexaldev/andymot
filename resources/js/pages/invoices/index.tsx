import { Link, router } from '@inertiajs/react';
import {
    Eye,
    FileCheck2,
    FilterX,
    Minus,
    Plus,
    Printer,
    Receipt,
    Search,
} from 'lucide-react';
import type { FormEvent } from 'react';
import { Fragment, useState } from 'react';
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
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { AppLayout } from '@/layouts/app-layout';
import { formatMoney, formatQuantity } from '@/lib/decimal';
import {
    BUYER_DOCUMENT_TYPE_LABELS,
    DOCUMENT_SERIES_TYPE_LABELS,
    INVOICE_ELECTRONIC_STATUS_LABELS,
    INVOICE_ORIGIN_LABELS,
    INVOICE_PAYMENT_STATUS_LABELS,
    INVOICE_STATUS_LABELS,
    PAYMENT_CONDITION_LABELS,
    PAYMENT_METHOD_LABELS,
    PAYMENT_STATUS_LABELS,
} from '@/lib/labels';
import {
    index as invoicesIndex,
    show as invoicesShow,
} from '@/routes/invoices';
import type {
    InvoiceListItem,
    InvoicePaymentStatusCode,
    InvoiceStatusCode,
} from '@/types';

type PaginatedInvoices = {
    data: InvoiceListItem[];
    current_page: number;
    last_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

type InvoicesIndexPageProps = {
    invoices: PaginatedInvoices;
    canViewCosts: boolean;
    filters: {
        origin: string;
        document_type: string;
        status: string;
        payment_status: string;
        payment_condition: string;
        date_from: string;
        date_to: string;
        search: string;
    };
};

function commercialStatusVariant(
    status: InvoiceStatusCode,
): 'success' | 'destructive' | 'secondary' {
    switch (status) {
        case 'issued':
            return 'success';
        case 'cancelled':
            return 'destructive';
        case 'draft':
            return 'secondary';
    }
}

function paymentStatusVariant(
    status: InvoicePaymentStatusCode,
): 'success' | 'warning' | 'outline' {
    switch (status) {
        case 'paid':
            return 'success';
        case 'partial':
            return 'warning';
        case 'unpaid':
            return 'outline';
    }
}

export default function InvoicesIndex({
    invoices,
    canViewCosts,
    filters,
}: InvoicesIndexPageProps) {
    const [search, setSearch] = useState(filters.search);
    const [origin, setOrigin] = useState(filters.origin || 'all');
    const [documentType, setDocumentType] = useState(
        filters.document_type || 'all',
    );
    const [paymentStatus, setPaymentStatus] = useState(
        filters.payment_status || 'all',
    );
    const [paymentCondition, setPaymentCondition] = useState(
        filters.payment_condition || 'all',
    );
    const [dateFrom, setDateFrom] = useState(filters.date_from);
    const [dateTo, setDateTo] = useState(filters.date_to);
    const [expandedIds, setExpandedIds] = useState<number[]>([]);

    function toggleExpand(id: number): void {
        setExpandedIds((prev) =>
            prev.includes(id)
                ? prev.filter((item) => item !== id)
                : [...prev, id],
        );
    }

    function applyFilters(next?: {
        origin?: string;
        document_type?: string;
        payment_status?: string;
        payment_condition?: string;
    }): void {
        const query: Record<string, string> = {};
        const o = next?.origin ?? origin;
        const dt = next?.document_type ?? documentType;
        const ps = next?.payment_status ?? paymentStatus;
        const pc = next?.payment_condition ?? paymentCondition;

        if (search.trim() !== '') {
            query.search = search.trim();
        }
        if (o !== 'all') {
            query.origin = o;
        }
        if (dt !== 'all') {
            query.document_type = dt;
        }
        if (ps !== 'all') {
            query.payment_status = ps;
        }
        if (pc !== 'all') {
            query.payment_condition = pc;
        }
        if (dateFrom !== '') {
            query.date_from = dateFrom;
        }
        if (dateTo !== '') {
            query.date_to = dateTo;
        }

        router.get(
            invoicesIndex.url({ query }),
            {},
            { preserveState: true, replace: true },
        );
    }

    function handleSearchSubmit(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        applyFilters();
    }

    function handleReset(): void {
        setSearch('');
        setOrigin('all');
        setDocumentType('all');
        setPaymentStatus('all');
        setPaymentCondition('all');
        setDateFrom('');
        setDateTo('');
        router.get(invoicesIndex.url(), {}, { replace: true });
    }

    const colSpan = canViewCosts ? 7 : 6;

    return (
        <AppLayout
            title="Comprobantes y liquidaciones"
            subtitle="Listado moderno con fila expandible (+), 3 estados independientes, crédito y detalle inmediato de ítems y pagos"
        >
            <Card>
                <CardHeader className="pb-3">
                    <CardTitle className="flex items-center gap-2 text-base">
                        <FileCheck2 className="size-5 text-primary" />
                        Comprobantes emitidos ({invoices.total})
                    </CardTitle>
                    <CardDescription>
                        Usa el botón <strong>+</strong> de cada fila para
                        desplegar fecha/hora, serie, estados, crédito, cliente,
                        ítems y pagos imputados.
                    </CardDescription>
                </CardHeader>
                <CardContent className="space-y-4">
                    <form
                        onSubmit={handleSearchSubmit}
                        className="grid gap-2.5 sm:grid-cols-12"
                    >
                        <div className="relative sm:col-span-4">
                            <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                            <Input
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="Serie/número, orden OS, cliente o DNI/RUC..."
                                className="h-9 pl-9 text-xs"
                                aria-label="Buscar comprobantes"
                            />
                        </div>

                        <div className="sm:col-span-2">
                            <Select
                                value={origin}
                                onValueChange={(v) => {
                                    setOrigin(v);
                                    applyFilters({ origin: v });
                                }}
                            >
                                <SelectTrigger className="h-9 text-xs">
                                    <SelectValue placeholder="Origen" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">
                                        Todo origen
                                    </SelectItem>
                                    <SelectItem value="workshop">
                                        Taller
                                    </SelectItem>
                                    <SelectItem value="pos">
                                        POS Mostrador
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="sm:col-span-2">
                            <Select
                                value={paymentStatus}
                                onValueChange={(v) => {
                                    setPaymentStatus(v);
                                    applyFilters({ payment_status: v });
                                }}
                            >
                                <SelectTrigger className="h-9 text-xs">
                                    <SelectValue placeholder="Pago" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">
                                        Todo pago
                                    </SelectItem>
                                    <SelectItem value="unpaid">
                                        Pendiente
                                    </SelectItem>
                                    <SelectItem value="partial">
                                        Parcial
                                    </SelectItem>
                                    <SelectItem value="paid">Pagado</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="sm:col-span-2">
                            <Select
                                value={paymentCondition}
                                onValueChange={(v) => {
                                    setPaymentCondition(v);
                                    applyFilters({ payment_condition: v });
                                }}
                            >
                                <SelectTrigger className="h-9 text-xs">
                                    <SelectValue placeholder="Condición" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">
                                        Contado y crédito
                                    </SelectItem>
                                    <SelectItem value="cash">
                                        Contado
                                    </SelectItem>
                                    <SelectItem value="credit">
                                        Crédito
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="flex gap-1.5 sm:col-span-2">
                            <Button
                                type="submit"
                                variant="outline"
                                size="sm"
                                className="h-9 flex-1"
                            >
                                Filtrar
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                className="size-9"
                                aria-label="Limpiar filtros"
                                onClick={handleReset}
                            >
                                <FilterX className="size-4" />
                            </Button>
                        </div>

                        <div className="sm:col-span-3">
                            <Select
                                value={documentType}
                                onValueChange={(v) => {
                                    setDocumentType(v);
                                    applyFilters({ document_type: v });
                                }}
                            >
                                <SelectTrigger className="h-8 text-xs">
                                    <SelectValue placeholder="Tipo de documento" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">
                                        Todos los tipos
                                    </SelectItem>
                                    <SelectItem value="internal_sale_note">
                                        Nota de venta interna (NV)
                                    </SelectItem>
                                    <SelectItem value="quote">
                                        Cotización POS (COT)
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                        <div className="sm:col-span-2">
                            <Input
                                type="date"
                                value={dateFrom}
                                onChange={(e) => setDateFrom(e.target.value)}
                                className="h-8 text-xs"
                                aria-label="Fecha desde"
                            />
                        </div>
                        <div className="sm:col-span-2">
                            <Input
                                type="date"
                                value={dateTo}
                                onChange={(e) => setDateTo(e.target.value)}
                                className="h-8 text-xs"
                                aria-label="Fecha hasta"
                            />
                        </div>
                    </form>

                    <div
                        tabIndex={0}
                        role="region"
                        aria-label="Listado moderno de comprobantes"
                        className="overflow-x-auto rounded-lg border"
                    >
                        <table className="w-full text-left text-xs">
                            <thead className="border-b bg-muted/50 text-muted-foreground uppercase">
                                <tr>
                                    <th
                                        scope="col"
                                        className="w-10 px-2 py-2.5 text-center"
                                    >
                                        <span className="sr-only">
                                            Expandir
                                        </span>
                                    </th>
                                    <th scope="col" className="px-3 py-2.5">
                                        Comprobante / Sede
                                    </th>
                                    <th scope="col" className="px-3 py-2.5">
                                        Cliente / Orden
                                    </th>
                                    <th scope="col" className="px-3 py-2.5">
                                        Estados / Crédito
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-3 py-2.5 text-right"
                                    >
                                        Total / Saldo
                                    </th>
                                    {canViewCosts && (
                                        <th
                                            scope="col"
                                            className="px-3 py-2.5 text-right"
                                        >
                                            Costo int.
                                        </th>
                                    )}
                                    <th
                                        scope="col"
                                        className="px-3 py-2.5 text-right"
                                    >
                                        Acciones
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {invoices.data.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={colSpan}
                                            className="px-4 py-8 text-center text-muted-foreground"
                                        >
                                            No se encontraron comprobantes con
                                            los criterios seleccionados.
                                        </td>
                                    </tr>
                                ) : (
                                    invoices.data.map((inv) => {
                                        const isExpanded = expandedIds.includes(
                                            inv.id,
                                        );

                                        return (
                                            <Fragment key={inv.id}>
                                                <tr>
                                                    <td className="px-2 py-2.5 text-center">
                                                        <Button
                                                            type="button"
                                                            variant="ghost"
                                                            size="icon"
                                                            className="size-7"
                                                            aria-expanded={
                                                                isExpanded
                                                            }
                                                            aria-label={
                                                                isExpanded
                                                                    ? `Contraer detalle de ${inv.full_number}`
                                                                    : `Expandir detalle de ${inv.full_number}`
                                                            }
                                                            onClick={() =>
                                                                toggleExpand(
                                                                    inv.id,
                                                                )
                                                            }
                                                        >
                                                            {isExpanded ? (
                                                                <Minus className="size-3.5" />
                                                            ) : (
                                                                <Plus className="size-3.5" />
                                                            )}
                                                        </Button>
                                                    </td>
                                                    <td className="px-3 py-2.5">
                                                        <div className="flex flex-wrap items-center gap-1.5">
                                                            <span className="font-mono text-sm font-bold">
                                                                {
                                                                    inv.full_number
                                                                }
                                                            </span>
                                                            <Badge variant="outline">
                                                                {
                                                                    INVOICE_ORIGIN_LABELS[
                                                                        inv
                                                                            .origin
                                                                    ]
                                                                }
                                                            </Badge>
                                                        </div>
                                                        <p className="text-[11px] text-muted-foreground">
                                                            {
                                                                DOCUMENT_SERIES_TYPE_LABELS[
                                                                    inv
                                                                        .document_type
                                                                ]
                                                            }
                                                        </p>
                                                        <p className="font-mono text-[11px] text-muted-foreground">
                                                            {inv.branch_code} ·{' '}
                                                            {inv.issued_at}
                                                        </p>
                                                    </td>

                                                    <td className="px-3 py-2.5">
                                                        <p className="font-medium text-foreground">
                                                            {inv.client_name}
                                                        </p>
                                                        <p className="font-mono text-[11px] text-muted-foreground">
                                                            {
                                                                BUYER_DOCUMENT_TYPE_LABELS[
                                                                    inv
                                                                        .client_document_type
                                                                ]
                                                            }{' '}
                                                            {
                                                                inv.client_document_number
                                                            }
                                                        </p>
                                                        {inv.service_order_code && (
                                                            <p className="font-mono text-[11px] text-primary">
                                                                Orden:{' '}
                                                                {
                                                                    inv.service_order_code
                                                                }
                                                                {inv.vehicle_plate
                                                                    ? ` (${inv.vehicle_plate})`
                                                                    : ''}
                                                            </p>
                                                        )}
                                                    </td>

                                                    <td className="px-3 py-2.5">
                                                        <div className="flex flex-wrap gap-1">
                                                            <Badge
                                                                variant={commercialStatusVariant(
                                                                    inv.status,
                                                                )}
                                                            >
                                                                {
                                                                    INVOICE_STATUS_LABELS[
                                                                        inv
                                                                            .status
                                                                    ]
                                                                }
                                                            </Badge>
                                                            <Badge
                                                                variant={paymentStatusVariant(
                                                                    inv.payment_status,
                                                                )}
                                                            >
                                                                {
                                                                    INVOICE_PAYMENT_STATUS_LABELS[
                                                                        inv
                                                                            .payment_status
                                                                    ]
                                                                }
                                                            </Badge>
                                                            <Badge variant="secondary">
                                                                {
                                                                    INVOICE_ELECTRONIC_STATUS_LABELS[
                                                                        inv
                                                                            .electronic_status
                                                                    ]
                                                                }
                                                            </Badge>
                                                            {inv.credit_badge && (
                                                                <Badge
                                                                    variant={
                                                                        inv.is_overdue
                                                                            ? 'destructive'
                                                                            : 'warning'
                                                                    }
                                                                    className="font-mono"
                                                                >
                                                                    {
                                                                        inv.credit_badge
                                                                    }
                                                                </Badge>
                                                            )}
                                                        </div>
                                                    </td>

                                                    <td className="px-3 py-2.5 text-right font-mono whitespace-nowrap">
                                                        <p className="font-bold text-foreground">
                                                            {formatMoney(
                                                                inv.total,
                                                                inv.currency_symbol,
                                                            )}
                                                        </p>
                                                        <p className="text-[11px] text-muted-foreground">
                                                            Saldo:{' '}
                                                            {formatMoney(
                                                                inv.balance_due,
                                                                inv.currency_symbol,
                                                            )}
                                                        </p>
                                                    </td>

                                                    {canViewCosts && (
                                                        <td className="px-3 py-2.5 text-right font-mono whitespace-nowrap text-muted-foreground">
                                                            {inv.internal_cost_total !==
                                                            undefined
                                                                ? formatMoney(
                                                                      inv.internal_cost_total,
                                                                      inv.currency_symbol,
                                                                  )
                                                                : '—'}
                                                        </td>
                                                    )}

                                                    <td className="px-3 py-2.5 text-right whitespace-nowrap">
                                                        <div className="inline-flex items-center gap-1">
                                                            <Button
                                                                variant="outline"
                                                                size="sm"
                                                                className="h-7 px-2 text-[11px]"
                                                                asChild
                                                            >
                                                                <Link
                                                                    href={invoicesShow.url(
                                                                        inv.id,
                                                                    )}
                                                                >
                                                                    <Eye className="size-3.5" />
                                                                    Detalle
                                                                </Link>
                                                            </Button>
                                                            <Button
                                                                variant="ghost"
                                                                size="sm"
                                                                className="h-7 px-2 text-[11px]"
                                                                asChild
                                                            >
                                                                <a
                                                                    href={
                                                                        inv.pdf_a4_url
                                                                    }
                                                                    target="_blank"
                                                                    rel="noopener noreferrer"
                                                                >
                                                                    <Printer className="size-3.5" />
                                                                    A4
                                                                </a>
                                                            </Button>
                                                            <Button
                                                                variant="ghost"
                                                                size="sm"
                                                                className="h-7 px-2 text-[11px]"
                                                                asChild
                                                            >
                                                                <a
                                                                    href={
                                                                        inv.pdf_80mm_url
                                                                    }
                                                                    target="_blank"
                                                                    rel="noopener noreferrer"
                                                                >
                                                                    <Receipt className="size-3.5" />
                                                                    80 mm
                                                                </a>
                                                            </Button>
                                                        </div>
                                                    </td>
                                                </tr>

                                                {isExpanded && (
                                                    <tr className="bg-muted/25">
                                                        <td
                                                            colSpan={colSpan}
                                                            className="px-4 py-3"
                                                        >
                                                            <div className="grid gap-4 md:grid-cols-2">
                                                                <div className="space-y-1.5">
                                                                    <p className="text-[11px] font-semibold text-muted-foreground uppercase">
                                                                        Ítems
                                                                        emitidos
                                                                        (
                                                                        {
                                                                            inv
                                                                                .items_preview
                                                                                .length
                                                                        }
                                                                        ) ·
                                                                        Condición:{' '}
                                                                        {
                                                                            PAYMENT_CONDITION_LABELS[
                                                                                inv
                                                                                    .payment_condition
                                                                            ]
                                                                        }
                                                                    </p>
                                                                    <ul className="space-y-1 rounded-md border bg-card p-2 text-[11px]">
                                                                        {inv.items_preview.map(
                                                                            (
                                                                                line,
                                                                            ) => (
                                                                                <li
                                                                                    key={
                                                                                        line.id
                                                                                    }
                                                                                    className="flex items-center justify-between gap-2"
                                                                                >
                                                                                    <span>
                                                                                        <span className="font-mono font-semibold">
                                                                                            {formatQuantity(
                                                                                                line.quantity,
                                                                                            )}{' '}
                                                                                            {
                                                                                                line.sunat_unit_code
                                                                                            }
                                                                                        </span>{' '}
                                                                                        —{' '}
                                                                                        {
                                                                                            line.description
                                                                                        }
                                                                                    </span>
                                                                                    <span className="font-mono font-semibold">
                                                                                        {formatMoney(
                                                                                            line.line_total,
                                                                                            inv.currency_symbol,
                                                                                        )}
                                                                                    </span>
                                                                                </li>
                                                                            ),
                                                                        )}
                                                                    </ul>
                                                                </div>

                                                                <div className="space-y-1.5">
                                                                    <p className="text-[11px] font-semibold text-muted-foreground uppercase">
                                                                        Pagos
                                                                        imputados
                                                                        (
                                                                        {
                                                                            inv
                                                                                .payments_preview
                                                                                .length
                                                                        }
                                                                        ) ·
                                                                        Abonado:{' '}
                                                                        {formatMoney(
                                                                            inv.paid_amount,
                                                                            inv.currency_symbol,
                                                                        )}
                                                                        {inv.returns_count >
                                                                        0
                                                                            ? ` · Devuelto: ${formatMoney(inv.returned_total, inv.currency_symbol)}`
                                                                            : ''}
                                                                    </p>
                                                                    <div className="rounded-md border bg-card p-2 text-[11px]">
                                                                        {inv
                                                                            .payments_preview
                                                                            .length ===
                                                                        0 ? (
                                                                            <p className="text-muted-foreground">
                                                                                Sin
                                                                                pagos
                                                                                imputados
                                                                                aún.
                                                                            </p>
                                                                        ) : (
                                                                            <ul className="space-y-1">
                                                                                {inv.payments_preview.map(
                                                                                    (
                                                                                        p,
                                                                                    ) => (
                                                                                        <li
                                                                                            key={
                                                                                                p.id
                                                                                            }
                                                                                            className="flex items-center justify-between gap-2"
                                                                                        >
                                                                                            <span>
                                                                                                <span className="font-mono font-semibold">
                                                                                                    {
                                                                                                        p.payment_code
                                                                                                    }
                                                                                                </span>{' '}
                                                                                                ·{' '}
                                                                                                {
                                                                                                    PAYMENT_METHOD_LABELS[
                                                                                                        p
                                                                                                            .payment_method
                                                                                                    ]
                                                                                                }{' '}
                                                                                                (
                                                                                                {
                                                                                                    PAYMENT_STATUS_LABELS[
                                                                                                        p
                                                                                                            .payment_status
                                                                                                    ]
                                                                                                }
                                                                                                )
                                                                                                ·{' '}
                                                                                                {
                                                                                                    p.allocated_at
                                                                                                }
                                                                                            </span>
                                                                                            <span className="font-mono font-semibold">
                                                                                                {formatMoney(
                                                                                                    p.amount,
                                                                                                    inv.currency_symbol,
                                                                                                )}
                                                                                            </span>
                                                                                        </li>
                                                                                    ),
                                                                                )}
                                                                            </ul>
                                                                        )}
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                )}
                                            </Fragment>
                                        );
                                    })
                                )}
                            </tbody>
                        </table>
                    </div>

                    {invoices.last_page > 1 && (
                        <div className="flex items-center justify-between text-xs text-muted-foreground">
                            <span>
                                Página {invoices.current_page} de{' '}
                                {invoices.last_page}
                            </span>
                            <div className="flex gap-2">
                                {invoices.prev_page_url && (
                                    <Button variant="outline" size="sm" asChild>
                                        <Link href={invoices.prev_page_url}>
                                            Anterior
                                        </Link>
                                    </Button>
                                )}
                                {invoices.next_page_url && (
                                    <Button variant="outline" size="sm" asChild>
                                        <Link href={invoices.next_page_url}>
                                            Siguiente
                                        </Link>
                                    </Button>
                                )}
                            </div>
                        </div>
                    )}
                </CardContent>
            </Card>
        </AppLayout>
    );
}
