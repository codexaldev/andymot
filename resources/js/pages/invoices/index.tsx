import { Link, router } from '@inertiajs/react';
import {
    Eye,
    FileCheck2,
    FilterX,
    Printer,
    Receipt,
    Search,
} from 'lucide-react';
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
    DOCUMENT_SERIES_TYPE_LABELS,
    DOCUMENT_TYPE_LABELS,
    INVOICE_ELECTRONIC_STATUS_LABELS,
    INVOICE_PAYMENT_STATUS_LABELS,
    INVOICE_STATUS_LABELS,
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
        document_type: string;
        status: string;
        payment_status: string;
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
    const [status, setStatus] = useState(filters.status || 'all');
    const [paymentStatus, setPaymentStatus] = useState(
        filters.payment_status || 'all',
    );

    function applyFilters(next: {
        search?: string;
        status?: string;
        payment_status?: string;
    }): void {
        const s = next.search ?? search;
        const st = next.status ?? status;
        const ps = next.payment_status ?? paymentStatus;

        const query: Record<string, string> = {};
        if (s.trim() !== '') {
            query.search = s.trim();
        }
        if (st !== 'all') {
            query.status = st;
        }
        if (ps !== 'all') {
            query.payment_status = ps;
        }

        router.get(
            invoicesIndex.url({ query }),
            {},
            { preserveState: true, replace: true },
        );
    }

    function handleSearchSubmit(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        applyFilters({});
    }

    function handleReset(): void {
        setSearch('');
        setStatus('all');
        setPaymentStatus('all');
        router.get(invoicesIndex.url(), {}, { replace: true });
    }

    return (
        <AppLayout
            title="Comprobantes y liquidaciones"
            subtitle="Notas de venta internas y comprobantes emitidos por sucursal con estados comercial, pago y electrónico independientes"
        >
            <Card>
                <CardHeader className="pb-3">
                    <CardTitle className="flex items-center gap-2 text-base">
                        <FileCheck2 className="size-5 text-primary" />
                        Comprobantes emitidos ({invoices.total})
                    </CardTitle>
                    <CardDescription>
                        Documentos inmutables de la sucursal activa (o vista
                        global solo lectura). Descarga PDF A4 o Ticket térmico
                        80 mm en un clic.
                    </CardDescription>
                </CardHeader>
                <CardContent className="space-y-4">
                    <form
                        onSubmit={handleSearchSubmit}
                        className="grid gap-3 sm:grid-cols-12"
                    >
                        <div className="relative sm:col-span-5">
                            <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                            <Input
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="Buscar por serie/número, orden OS, cliente o DNI/RUC..."
                                className="pl-9"
                                aria-label="Buscar comprobantes"
                            />
                        </div>

                        <div className="sm:col-span-3">
                            <Select
                                value={status}
                                onValueChange={(val) => {
                                    setStatus(val);
                                    applyFilters({ status: val });
                                }}
                            >
                                <SelectTrigger aria-label="Filtrar por estado comercial">
                                    <SelectValue placeholder="Estado comercial" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">
                                        Todos los estados
                                    </SelectItem>
                                    <SelectItem value="issued">
                                        Emitido
                                    </SelectItem>
                                    <SelectItem value="cancelled">
                                        Anulado
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="sm:col-span-2">
                            <Select
                                value={paymentStatus}
                                onValueChange={(val) => {
                                    setPaymentStatus(val);
                                    applyFilters({ payment_status: val });
                                }}
                            >
                                <SelectTrigger aria-label="Filtrar por estado de pago">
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
                                onClick={handleReset}
                            >
                                <FilterX className="size-4" />
                            </Button>
                        </div>
                    </form>

                    <div
                        tabIndex={0}
                        role="region"
                        aria-label="Listado de comprobantes emitidos"
                        className="overflow-x-auto rounded-lg border"
                    >
                        <table className="w-full text-left text-xs">
                            <thead className="border-b bg-muted/50 text-muted-foreground uppercase">
                                <tr>
                                    <th scope="col" className="px-3 py-2.5">
                                        Comprobante / Sede
                                    </th>
                                    <th scope="col" className="px-3 py-2.5">
                                        Cliente / Orden
                                    </th>
                                    <th scope="col" className="px-3 py-2.5">
                                        Estados (3 ejes)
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
                                            colSpan={canViewCosts ? 6 : 5}
                                            className="px-4 py-8 text-center text-muted-foreground"
                                        >
                                            Aún no se registran comprobantes con
                                            los criterios seleccionados.
                                        </td>
                                    </tr>
                                ) : (
                                    invoices.data.map((inv) => (
                                        <tr key={inv.id}>
                                            <td className="px-3 py-2.5">
                                                <p className="font-mono text-sm font-bold">
                                                    {inv.full_number}
                                                </p>
                                                <p className="text-[11px] text-muted-foreground">
                                                    {
                                                        DOCUMENT_SERIES_TYPE_LABELS[
                                                            inv.document_type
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
                                                        DOCUMENT_TYPE_LABELS[
                                                            inv
                                                                .client_document_type
                                                        ]
                                                    }{' '}
                                                    {inv.client_document_number}
                                                </p>
                                                {inv.service_order_code && (
                                                    <p className="font-mono text-[11px] text-primary">
                                                        Orden:{' '}
                                                        {inv.service_order_code}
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
                                                                inv.status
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
                                                            aria-label={`PDF A4 de ${inv.full_number}`}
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
                                                            aria-label={`Ticket 80 mm de ${inv.full_number}`}
                                                        >
                                                            <Receipt className="size-3.5" />
                                                            80 mm
                                                        </a>
                                                    </Button>
                                                </div>
                                            </td>
                                        </tr>
                                    ))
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
