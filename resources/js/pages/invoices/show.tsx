import { Link, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    FileCheck2,
    Plus,
    Printer,
    Receipt,
    RotateCcw,
    ShieldCheck,
    Wallet,
    Wrench,
} from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { ElectronicInvoicePanel } from '@/components/billing/electronic-invoice-panel';
import { WhatsappPdfShareActions } from '@/components/billing/whatsapp-pdf-share-actions';
import { InputError } from '@/components/input-error';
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
    SERVICE_ORDER_ITEM_TYPE_LABELS,
    TAX_REGIME_LABELS,
} from '@/lib/labels';
import { index as invoicesIndex } from '@/routes/invoices';
import { store as invoiceReturnsStore } from '@/routes/invoices/returns';
import { store as paymentsCustomerStore } from '@/routes/payments/customer';
import { show as serviceOrdersShow } from '@/routes/service-orders';
import type {
    BankOption,
    InvoiceDetail,
    PaymentMethodCode,
    PdfShareLinkItem,
    WhatsappLinkData,
    YapeAccountOption,
} from '@/types';

type InvoiceShowPageProps = {
    invoice: InvoiceDetail;
    canViewCosts: boolean;
    canRecordPayment: boolean;
    canCreateReturn: boolean;
    canResendElectronic: boolean;
    canEmitElectronicNotes: boolean;
    canVoidElectronic: boolean;
    canManagePdfLinks: boolean;
    pdfShareLinks: PdfShareLinkItem[];
    whatsappLink: WhatsappLinkData;
    banks: BankOption[];
    yapeAccounts: YapeAccountOption[];
};

const PAYMENT_METHODS: readonly PaymentMethodCode[] = [
    'cash',
    'yape',
    'plin',
    'bank_transfer',
    'card',
];

export default function InvoiceShow({
    invoice,
    canViewCosts,
    canRecordPayment,
    canCreateReturn,
    canResendElectronic,
    canEmitElectronicNotes,
    canVoidElectronic,
    canManagePdfLinks,
    pdfShareLinks,
    whatsappLink,
    banks,
    yapeAccounts,
}: InvoiceShowPageProps) {
    const currency = invoice.currency_symbol;

    // Quick payment modal
    const [payOpen, setPayOpen] = useState(false);
    const payForm = useForm({
        payment_method: 'cash' as PaymentMethodCode,
        bank_id: banks[0] ? String(banks[0].id) : '',
        yape_account_id: yapeAccounts[0] ? String(yapeAccounts[0].id) : '',
        amount: invoice.balance_due,
        reference_number: '',
        notes: '',
    });

    // Internal customer return modal
    const [returnOpen, setReturnOpen] = useState(false);
    const returnableItems = invoice.items.filter(
        (item) => Number(item.returnable_quantity) > 0,
    );
    const [returnQuantities, setReturnQuantities] = useState<
        Record<number, string>
    >({});
    const returnForm = useForm({
        reason: '',
        refund_method: 'cash' as PaymentMethodCode,
        refund_bank_id: banks[0] ? String(banks[0].id) : '',
        refund_yape_account_id: yapeAccounts[0]
            ? String(yapeAccounts[0].id)
            : '',
        refund_reference_number: '',
        items: [] as Array<{ invoice_item_id: number; quantity: string }>,
    });

    function openPayModal(): void {
        payForm.setData({
            payment_method: 'cash',
            bank_id: banks[0] ? String(banks[0].id) : '',
            yape_account_id: yapeAccounts[0] ? String(yapeAccounts[0].id) : '',
            amount: invoice.balance_due,
            reference_number: '',
            notes: '',
        });
        payForm.clearErrors();
        setPayOpen(true);
    }

    function submitPayment(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        payForm.transform((data) => ({
            client_id: invoice.client_id,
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
                    invoice_id: invoice.id,
                    amount: data.amount,
                },
            ],
        }));

        payForm.post(paymentsCustomerStore.url(), {
            preserveScroll: true,
            onSuccess: () => setPayOpen(false),
        });
    }

    function openReturnModal(): void {
        const initQty: Record<number, string> = {};
        for (const item of returnableItems) {
            initQty[item.id] = '0';
        }
        setReturnQuantities(initQty);
        returnForm.setData({
            reason: '',
            refund_method: 'cash',
            refund_bank_id: banks[0] ? String(banks[0].id) : '',
            refund_yape_account_id: yapeAccounts[0]
                ? String(yapeAccounts[0].id)
                : '',
            refund_reference_number: '',
            items: [],
        });
        returnForm.clearErrors();
        setReturnOpen(true);
    }

    function submitReturn(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();

        const selectedItems = Object.entries(returnQuantities)
            .filter(([, qty]) => Number(qty || 0) > 0)
            .map(([id, qty]) => ({
                invoice_item_id: Number(id),
                quantity: qty,
            }));

        returnForm.transform((data) => ({
            reason: data.reason,
            refund_method: data.refund_method,
            refund_bank_id:
                data.refund_method === 'bank_transfer' &&
                data.refund_bank_id !== ''
                    ? Number(data.refund_bank_id)
                    : null,
            refund_yape_account_id:
                (data.refund_method === 'yape' ||
                    data.refund_method === 'plin') &&
                data.refund_yape_account_id !== ''
                    ? Number(data.refund_yape_account_id)
                    : null,
            refund_reference_number:
                data.refund_reference_number.trim() === ''
                    ? null
                    : data.refund_reference_number.trim(),
            items: selectedItems,
        }));

        returnForm.post(invoiceReturnsStore.url(invoice.id), {
            preserveScroll: true,
            onSuccess: () => setReturnOpen(false),
        });
    }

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
                    <Badge variant="outline">
                        {INVOICE_ORIGIN_LABELS[invoice.origin]}
                    </Badge>
                    <Badge
                        variant={
                            invoice.status === 'issued'
                                ? 'success'
                                : invoice.status === 'draft'
                                  ? 'secondary'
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
                    {invoice.credit_badge && (
                        <Badge
                            variant={
                                invoice.is_overdue ? 'destructive' : 'warning'
                            }
                            className="font-mono"
                        >
                            {invoice.credit_badge}
                        </Badge>
                    )}
                </div>

                <div className="flex flex-wrap items-center gap-2">
                    {canRecordPayment && (
                        <Button
                            type="button"
                            size="sm"
                            variant="default"
                            onClick={openPayModal}
                        >
                            <Plus className="size-4" />
                            Registrar pago
                        </Button>
                    )}
                    {canCreateReturn && returnableItems.length > 0 && (
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={openReturnModal}
                        >
                            <RotateCcw className="size-4" />
                            Devolución interna
                        </Button>
                    )}
                    {invoice.service_order && (
                        <Button variant="outline" size="sm" asChild>
                            <Link
                                href={serviceOrdersShow.url(
                                    invoice.service_order.id,
                                )}
                            >
                                Orden {invoice.service_order.order_code}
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
                            Ticket 80 mm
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
                            <p className="text-muted-foreground">Condición</p>
                            <p className="font-medium">
                                {
                                    PAYMENT_CONDITION_LABELS[
                                        invoice.payment_condition
                                    ]
                                }
                                {invoice.payment_term_name
                                    ? ` (${invoice.payment_term_name})`
                                    : ''}
                            </p>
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
                            <div>
                                <p className="text-muted-foreground">
                                    Orden y mototaxi
                                </p>
                                <p className="font-medium">
                                    <span className="font-mono">
                                        {invoice.service_order.order_code}
                                    </span>{' '}
                                    ·{' '}
                                    {invoice.service_order.vehicle_plate ??
                                        'SIN PLACA'}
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
                                    BUYER_DOCUMENT_TYPE_LABELS[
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

            <ElectronicInvoicePanel
                invoice={invoice}
                canResendElectronic={canResendElectronic}
                canEmitElectronicNotes={canEmitElectronicNotes}
                canVoidElectronic={canVoidElectronic}
            />

            <Card>
                <CardHeader className="pb-3">
                    <CardTitle className="text-base">
                        Detalle de líneas emitidas ({invoice.items.length})
                    </CardTitle>
                    <CardDescription>
                        El comprobante nunca se muta al cobrar o devolver: el
                        saldo y estado de pago se derivan de{' '}
                        <code>payment_allocations</code> y devoluciones.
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
                                                {Number(
                                                    item.returned_quantity,
                                                ) > 0 && (
                                                    <Badge variant="secondary">
                                                        Devuelto:{' '}
                                                        {formatQuantity(
                                                            item.returned_quantity,
                                                        )}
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
                            <span>Total emitido</span>
                            <span className="font-mono text-primary">
                                {formatMoney(invoice.total, currency)}
                            </span>
                        </div>
                        {Number(invoice.returned_total) > 0 && (
                            <div className="flex justify-between text-amber-700">
                                <span>Devoluciones internas</span>
                                <span className="font-mono">
                                    -
                                    {formatMoney(
                                        invoice.returned_total,
                                        currency,
                                    )}
                                </span>
                            </div>
                        )}
                        <div className="flex justify-between text-emerald-700">
                            <span>Pagado (imputaciones activas)</span>
                            <span className="font-mono">
                                {formatMoney(invoice.paid_amount, currency)}
                            </span>
                        </div>
                        <div className="flex justify-between font-bold">
                            <span>Saldo pendiente derivado</span>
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
                </CardContent>
            </Card>

            {/* Payments & Returns audit panels */}
            <WhatsappPdfShareActions
                targetType="invoice"
                targetId={invoice.id}
                defaultFormat="a4"
                whatsappLink={whatsappLink}
                pdfShareLinks={pdfShareLinks}
                canManagePdfLinks={canManagePdfLinks}
            />

            <div className="grid gap-4 md:grid-cols-2">
                <Card>
                    <CardHeader className="pb-2">
                        <CardTitle className="flex items-center gap-2 text-sm">
                            <Wallet className="size-4 text-primary" />
                            Pagos imputados ({invoice.allocations.length})
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        {invoice.allocations.length === 0 ? (
                            <p className="text-xs text-muted-foreground">
                                Aún no se han imputado pagos a este comprobante.
                            </p>
                        ) : (
                            <ul className="divide-y text-xs">
                                {invoice.allocations.map((al) => (
                                    <li
                                        key={al.id}
                                        className="flex items-center justify-between gap-2 py-2"
                                    >
                                        <div>
                                            <div className="flex items-center gap-1.5">
                                                <span className="font-mono font-bold">
                                                    {al.payment_code}
                                                </span>
                                                {al.payment_status && (
                                                    <Badge
                                                        variant={
                                                            al.payment_status ===
                                                            'active'
                                                                ? 'success'
                                                                : 'destructive'
                                                        }
                                                    >
                                                        {
                                                            PAYMENT_STATUS_LABELS[
                                                                al
                                                                    .payment_status
                                                            ]
                                                        }
                                                    </Badge>
                                                )}
                                            </div>
                                            <p className="text-[11px] text-muted-foreground">
                                                {al.payment_method
                                                    ? PAYMENT_METHOD_LABELS[
                                                          al.payment_method
                                                      ]
                                                    : ''}
                                                {al.account_label
                                                    ? ` · ${al.account_label}`
                                                    : ''}{' '}
                                                · {al.allocated_at}
                                            </p>
                                        </div>
                                        <span className="font-mono font-bold">
                                            {formatMoney(al.amount, currency)}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader className="pb-2">
                        <CardTitle className="flex items-center gap-2 text-sm">
                            <RotateCcw className="size-4 text-primary" />
                            Devoluciones internas ({invoice.returns.length})
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        {invoice.returns.length === 0 ? (
                            <p className="text-xs text-muted-foreground">
                                No se registran devoluciones sobre este
                                comprobante.
                            </p>
                        ) : (
                            <ul className="divide-y text-xs">
                                {invoice.returns.map((ret) => (
                                    <li key={ret.id} className="space-y-1 py-2">
                                        <div className="flex items-center justify-between">
                                            <span className="font-mono font-bold">
                                                {ret.return_code}
                                            </span>
                                            <span className="font-mono font-bold text-amber-700">
                                                -
                                                {formatMoney(
                                                    ret.total_amount,
                                                    currency,
                                                )}
                                            </span>
                                        </div>
                                        <p className="text-[11px] text-muted-foreground">
                                            CxC:{' '}
                                            {formatMoney(
                                                ret.credit_applied_amount,
                                                currency,
                                            )}{' '}
                                            · Reembolso:{' '}
                                            {formatMoney(
                                                ret.refund_amount,
                                                currency,
                                            )}
                                            {ret.refund_payment_code
                                                ? ` (${ret.refund_payment_code})`
                                                : ''}
                                        </p>
                                        <p className="text-[11px] text-muted-foreground">
                                            {ret.reason} · {ret.returner_name} (
                                            {ret.returned_at})
                                        </p>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </CardContent>
                </Card>
            </div>

            {/* Quick payment dialog */}
            <Dialog open={payOpen} onOpenChange={setPayOpen}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>
                            Registrar cobro para {invoice.full_number}
                        </DialogTitle>
                        <DialogDescription>
                            Saldo pendiente:{' '}
                            <strong className="font-mono">
                                {formatMoney(invoice.balance_due, currency)}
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
                                <Label htmlFor="inv_pay_method">Medio *</Label>
                                <Select
                                    value={payForm.data.payment_method}
                                    onValueChange={(v) =>
                                        payForm.setData(
                                            'payment_method',
                                            v as PaymentMethodCode,
                                        )
                                    }
                                >
                                    <SelectTrigger id="inv_pay_method">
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
                                <Label htmlFor="inv_pay_amount">
                                    Monto ({currency}) *
                                </Label>
                                <Input
                                    id="inv_pay_amount"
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
                            <Select
                                value={payForm.data.bank_id}
                                onValueChange={(v) =>
                                    payForm.setData('bank_id', v)
                                }
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Banco..." />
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
                        )}
                        {(payForm.data.payment_method === 'yape' ||
                            payForm.data.payment_method === 'plin') && (
                            <Select
                                value={payForm.data.yape_account_id}
                                onValueChange={(v) =>
                                    payForm.setData('yape_account_id', v)
                                }
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Cuenta Yape/Plin..." />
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
                        )}
                        <Input
                            value={payForm.data.reference_number}
                            onChange={(e) =>
                                payForm.setData(
                                    'reference_number',
                                    e.target.value,
                                )
                            }
                            placeholder="N° de operación / voucher (opcional)"
                        />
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

            {/* Internal customer return dialog */}
            <Dialog open={returnOpen} onOpenChange={setReturnOpen}>
                <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>
                            Devolución interna sobre {invoice.full_number}
                        </DialogTitle>
                        <DialogDescription>
                            Los repuestos de almacén reingresan al Kardex al{' '}
                            <code>cost_price_snapshot</code> original
                            recalculando CPP y ajustando CxC o generando
                            reembolso automáticamente.
                        </DialogDescription>
                    </DialogHeader>
                    <form
                        onSubmit={submitReturn}
                        className="space-y-3"
                        noValidate
                    >
                        <div className="space-y-2 rounded-lg border p-2.5">
                            <p className="text-xs font-semibold">
                                Cantidades a devolver
                            </p>
                            {returnableItems.map((item) => (
                                <div
                                    key={item.id}
                                    className="flex items-center justify-between gap-3 border-b pb-2 text-xs last:border-b-0 last:pb-0"
                                >
                                    <div className="min-w-0">
                                        <p className="truncate font-medium">
                                            {item.description}
                                        </p>
                                        <p className="font-mono text-[11px] text-muted-foreground">
                                            Máx. retornable:{' '}
                                            {formatQuantity(
                                                item.returnable_quantity,
                                            )}{' '}
                                            · P.U.{' '}
                                            {formatMoney(
                                                item.unit_price,
                                                currency,
                                            )}
                                        </p>
                                    </div>
                                    <Input
                                        type="number"
                                        step="any"
                                        min="0"
                                        max={item.returnable_quantity}
                                        className="h-8 w-24 font-mono text-xs"
                                        value={returnQuantities[item.id] ?? '0'}
                                        onChange={(e) =>
                                            setReturnQuantities((prev) => ({
                                                ...prev,
                                                [item.id]: e.target.value,
                                            }))
                                        }
                                    />
                                </div>
                            ))}
                            <InputError message={returnForm.errors.items} />
                        </div>

                        <div className="space-y-1">
                            <Label htmlFor="ret_reason">
                                Motivo de la devolución *
                            </Label>
                            <Textarea
                                id="ret_reason"
                                rows={2}
                                value={returnForm.data.reason}
                                onChange={(e) =>
                                    returnForm.setData('reason', e.target.value)
                                }
                                placeholder="Repuesto incompatible, devolución dentro de plazo..."
                            />
                            <InputError message={returnForm.errors.reason} />
                        </div>

                        <div className="space-y-1">
                            <Label htmlFor="ret_refund_method">
                                Medio de reembolso (si excede saldo CxC)
                            </Label>
                            <Select
                                value={returnForm.data.refund_method}
                                onValueChange={(v) =>
                                    returnForm.setData(
                                        'refund_method',
                                        v as PaymentMethodCode,
                                    )
                                }
                            >
                                <SelectTrigger id="ret_refund_method">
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

                        <DialogFooter>
                            <DialogClose asChild>
                                <Button type="button" variant="outline">
                                    Cancelar
                                </Button>
                            </DialogClose>
                            <Button
                                type="submit"
                                disabled={returnForm.processing}
                            >
                                Confirmar devolución
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
