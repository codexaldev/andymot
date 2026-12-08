import { Link } from '@inertiajs/react';
import {
    ArrowLeft,
    FileCheck2,
    Printer,
    Receipt,
    ShieldCheck,
    Wrench,
} from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { AppLayout } from '@/layouts/app-layout';
import { formatMoney, formatQuantity } from '@/lib/decimal';
import {
    DOCUMENT_SERIES_TYPE_LABELS,
    DOCUMENT_TYPE_LABELS,
    INVOICE_ELECTRONIC_STATUS_LABELS,
    INVOICE_PAYMENT_STATUS_LABELS,
    INVOICE_STATUS_LABELS,
    SERVICE_ORDER_ITEM_TYPE_LABELS,
    TAX_REGIME_LABELS,
} from '@/lib/labels';
import { index as invoicesIndex } from '@/routes/invoices';
import { show as serviceOrdersShow } from '@/routes/service-orders';
import type { InvoiceDetail } from '@/types';

type InvoiceShowPageProps = {
    invoice: InvoiceDetail;
    canViewCosts: boolean;
};

export default function InvoiceShow({
    invoice,
    canViewCosts,
}: InvoiceShowPageProps) {
    const currency = invoice.currency_symbol;

    return (
        <AppLayout
            title={`Comprobante ${invoice.full_number}`}
            subtitle={`${DOCUMENT_SERIES_TYPE_LABELS[invoice.document_type]} · ${invoice.branch_code} — ${invoice.branch_name}`}
        >
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="flex flex-wrap items-center gap-2">
                    <Button variant="outline" size="sm" asChild>
                        <Link href={invoicesIndex.url()}>
                            <ArrowLeft className="size-4" />
                            Comprobantes
                        </Link>
                    </Button>
                    <Badge
                        variant={
                            invoice.status === 'issued'
                                ? 'success'
                                : 'destructive'
                        }
                    >
                        {INVOICE_STATUS_LABELS[invoice.status]}
                    </Badge>
                    <Badge
                        variant={
                            invoice.payment_status === 'paid'
                                ? 'success'
                                : invoice.payment_status === 'partial'
                                  ? 'warning'
                                  : 'outline'
                        }
                    >
                        {INVOICE_PAYMENT_STATUS_LABELS[invoice.payment_status]}
                    </Badge>
                    <Badge variant="secondary">
                        {
                            INVOICE_ELECTRONIC_STATUS_LABELS[
                                invoice.electronic_status
                            ]
                        }
                    </Badge>
                </div>

                <div className="flex flex-wrap items-center gap-2">
                    {invoice.service_order && (
                        <Button variant="outline" size="sm" asChild>
                            <Link
                                href={serviceOrdersShow.url(
                                    invoice.service_order.id,
                                )}
                            >
                                Ver orden {invoice.service_order.order_code}
                            </Link>
                        </Button>
                    )}
                    <Button variant="outline" size="sm" asChild>
                        <a
                            href={invoice.pdf_a4_url}
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            <Printer className="size-4" />
                            PDF A4
                        </a>
                    </Button>
                    <Button size="sm" asChild>
                        <a
                            href={invoice.pdf_80mm_url}
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            <Receipt className="size-4" />
                            Ticket 80 mm (PDF)
                        </a>
                    </Button>
                </div>
            </div>

            <div className="grid gap-4 md:grid-cols-2">
                <Card>
                    <CardHeader className="pb-2">
                        <CardTitle className="flex items-center gap-2 text-sm">
                            <FileCheck2 className="size-4 text-primary" />
                            Datos del documento inmutable
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="grid grid-cols-2 gap-2 text-xs">
                        <div>
                            <p className="text-muted-foreground">Número</p>
                            <p className="font-mono font-bold">
                                {invoice.full_number}
                            </p>
                        </div>
                        <div>
                            <p className="text-muted-foreground">Emisión</p>
                            <p className="font-mono">{invoice.issued_at}</p>
                        </div>
                        <div>
                            <p className="text-muted-foreground">
                                Régimen al emitir
                            </p>
                            <p className="font-medium">
                                {TAX_REGIME_LABELS[invoice.tax_regime_snapshot]}
                            </p>
                        </div>
                        <div>
                            <p className="text-muted-foreground">Emitido por</p>
                            <p className="font-medium">{invoice.issuer_name}</p>
                        </div>
                        {invoice.service_order && (
                            <div className="col-span-2">
                                <p className="text-muted-foreground">
                                    Orden y mototaxi
                                </p>
                                <p className="font-medium">
                                    <span className="font-mono">
                                        {invoice.service_order.order_code}
                                    </span>{' '}
                                    ·{' '}
                                    {invoice.service_order.vehicle_plate ??
                                        'SIN PLACA'}{' '}
                                    ({invoice.service_order.vehicle_label})
                                </p>
                            </div>
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader className="pb-2">
                        <CardTitle className="text-sm">
                            Snapshot fiscal del cliente
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="grid grid-cols-2 gap-2 text-xs">
                        <div className="col-span-2">
                            <p className="text-muted-foreground">
                                Nombre / Razón social
                            </p>
                            <p className="font-medium">{invoice.client_name}</p>
                        </div>
                        <div>
                            <p className="text-muted-foreground">Documento</p>
                            <p className="font-mono">
                                {
                                    DOCUMENT_TYPE_LABELS[
                                        invoice.client_document_type
                                    ]
                                }{' '}
                                {invoice.client_document_number}
                            </p>
                        </div>
                        <div>
                            <p className="text-muted-foreground">Dirección</p>
                            <p>{invoice.client_address || '—'}</p>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <Card>
                <CardHeader className="pb-3">
                    <CardTitle className="text-base">
                        Detalle de líneas emitidas ({invoice.items.length})
                    </CardTitle>
                    <CardDescription>
                        Incluye valor unitario base (`unit_base`) a 6 decimales
                        y totales calculados en aritmética decimal exacta.
                    </CardDescription>
                </CardHeader>
                <CardContent className="space-y-4">
                    <div
                        tabIndex={0}
                        role="region"
                        aria-label="Líneas del comprobante"
                        className="overflow-x-auto rounded-lg border"
                    >
                        <table className="w-full text-left text-xs">
                            <thead className="border-b bg-muted/50 text-muted-foreground uppercase">
                                <tr>
                                    <th scope="col" className="px-3 py-2.5">
                                        Descripción
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-3 py-2.5 text-right"
                                    >
                                        Cant.
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-3 py-2.5 text-right"
                                    >
                                        V. Unit. base
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-3 py-2.5 text-right"
                                    >
                                        P. Unit.
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-3 py-2.5 text-right"
                                    >
                                        Total línea
                                    </th>
                                    {canViewCosts && (
                                        <th
                                            scope="col"
                                            className="px-3 py-2.5 text-right"
                                        >
                                            Costo int.
                                        </th>
                                    )}
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {invoice.items.map((item) => (
                                    <tr key={item.id}>
                                        <td className="px-3 py-2.5">
                                            <div className="flex flex-wrap items-center gap-1.5">
                                                <Badge variant="outline">
                                                    {
                                                        SERVICE_ORDER_ITEM_TYPE_LABELS[
                                                            item.item_type
                                                        ]
                                                    }
                                                </Badge>
                                                {item.is_warranty_covered && (
                                                    <Badge variant="warning">
                                                        <ShieldCheck className="mr-1 size-3" />
                                                        Garantía / Seguro
                                                    </Badge>
                                                )}
                                            </div>
                                            <p className="mt-1 font-medium text-foreground">
                                                {item.description}
                                            </p>
                                            <div className="mt-0.5 flex flex-wrap gap-3 text-[11px] text-muted-foreground">
                                                {item.code && (
                                                    <span className="font-mono">
                                                        {item.code}
                                                    </span>
                                                )}
                                                {item.employee_name && (
                                                    <span className="inline-flex items-center gap-1">
                                                        <Wrench className="size-3" />
                                                        {item.employee_name}
                                                    </span>
                                                )}
                                            </div>
                                        </td>
                                        <td className="px-3 py-2.5 text-right font-mono whitespace-nowrap">
                                            {formatQuantity(item.quantity)}{' '}
                                            <span className="text-[10px] text-muted-foreground">
                                                {item.sunat_unit_code}
                                            </span>
                                        </td>
                                        <td className="px-3 py-2.5 text-right font-mono text-[11px] whitespace-nowrap text-muted-foreground">
                                            {item.unit_base}
                                        </td>
                                        <td className="px-3 py-2.5 text-right font-mono whitespace-nowrap">
                                            {formatMoney(
                                                item.unit_price,
                                                currency,
                                            )}
                                        </td>
                                        <td className="px-3 py-2.5 text-right font-mono font-semibold whitespace-nowrap">
                                            {formatMoney(
                                                item.line_total,
                                                currency,
                                            )}
                                        </td>
                                        {canViewCosts && (
                                            <td className="px-3 py-2.5 text-right font-mono whitespace-nowrap text-muted-foreground">
                                                {item.internal_cost !==
                                                undefined
                                                    ? formatMoney(
                                                          item.internal_cost,
                                                          currency,
                                                      )
                                                    : '—'}
                                            </td>
                                        )}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>

                    <div className="ml-auto max-w-sm space-y-1.5 rounded-lg border bg-muted/30 p-4 text-xs">
                        {invoice.discriminates_igv && (
                            <>
                                <div className="flex justify-between">
                                    <span className="text-muted-foreground">
                                        Op. gravada
                                    </span>
                                    <span className="font-mono">
                                        {formatMoney(
                                            invoice.taxable_amount,
                                            currency,
                                        )}
                                    </span>
                                </div>
                                <div className="flex justify-between">
                                    <span className="text-muted-foreground">
                                        IGV (
                                        {formatQuantity(
                                            invoice.tax_rate_percent,
                                        )}
                                        %)
                                    </span>
                                    <span className="font-mono">
                                        {formatMoney(
                                            invoice.tax_amount,
                                            currency,
                                        )}
                                    </span>
                                </div>
                            </>
                        )}
                        <div className="flex justify-between border-t pt-2 text-sm font-bold">
                            <span>Total comprobante</span>
                            <span className="font-mono text-primary">
                                {formatMoney(invoice.total, currency)}
                            </span>
                        </div>
                        <div className="flex justify-between text-muted-foreground">
                            <span>Pagado</span>
                            <span className="font-mono">
                                {formatMoney(invoice.paid_amount, currency)}
                            </span>
                        </div>
                        <div className="flex justify-between font-semibold">
                            <span>Saldo pendiente</span>
                            <span className="font-mono">
                                {formatMoney(invoice.balance_due, currency)}
                            </span>
                        </div>
                        {canViewCosts &&
                            invoice.internal_cost_total !== undefined && (
                                <div className="flex justify-between border-t pt-2 text-muted-foreground">
                                    <span>Costo interno total</span>
                                    <span className="font-mono">
                                        {formatMoney(
                                            invoice.internal_cost_total,
                                            currency,
                                        )}
                                    </span>
                                </div>
                            )}
                    </div>

                    {invoice.notes && (
                        <div className="rounded-lg border bg-muted/20 p-3 text-xs">
                            <p className="font-medium text-foreground">
                                Observaciones
                            </p>
                            <p className="mt-1 text-muted-foreground">
                                {invoice.notes}
                            </p>
                        </div>
                    )}
                </CardContent>
            </Card>
        </AppLayout>
    );
}
