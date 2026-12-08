import { Link, router, useForm } from '@inertiajs/react';
import {
    Ban,
    Download,
    FileMinus2,
    FilePlus2,
    RefreshCw,
    ShieldCheck,
} from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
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
import { formatMoney } from '@/lib/decimal';
import {
    BOLETA_DISPATCH_MODE_LABELS,
    DOCUMENT_SERIES_TYPE_LABELS,
    ELECTRONIC_ENVIRONMENT_LABELS,
    ELECTRONIC_PROVIDER_LABELS,
    ELECTRONIC_VOID_TYPE_LABELS,
    INVOICE_ELECTRONIC_STATUS_LABELS,
    SUNAT_CREDIT_NOTE_REASONS,
    SUNAT_DEBIT_NOTE_REASONS,
} from '@/lib/labels';
import { show as invoicesShow } from '@/routes/invoices';
import { resend as electronicResend } from '@/routes/invoices/electronic';
import { store as creditNoteStore } from '@/routes/invoices/electronic/credit-notes';
import { store as debitNoteStore } from '@/routes/invoices/electronic/debit-notes';
import { store as electronicVoidStore } from '@/routes/invoices/electronic/void';
import type { InvoiceDetail } from '@/types';

type ElectronicInvoicePanelProps = {
    invoice: InvoiceDetail;
    canResendElectronic: boolean;
    canEmitElectronicNotes: boolean;
    canVoidElectronic: boolean;
};

export function ElectronicInvoicePanel({
    invoice,
    canResendElectronic,
    canEmitElectronicNotes,
    canVoidElectronic,
}: ElectronicInvoicePanelProps) {
    const [resending, setResending] = useState(false);
    const [creditNoteOpen, setCreditNoteOpen] = useState(false);
    const [debitNoteOpen, setDebitNoteOpen] = useState(false);
    const [voidOpen, setVoidOpen] = useState(false);

    const creditNoteForm = useForm({
        reason_code: '01',
        reason_description: '',
    });

    const debitNoteForm = useForm({
        reason_code: '02',
        reason_description: '',
        amount: '',
    });

    const voidForm = useForm({
        reason: '',
    });

    const doc = invoice.electronic_document;
    const isElectronic = invoice.electronic_status !== 'not_applicable';

    if (!isElectronic && !doc) {
        return null;
    }

    function handleResend(): void {
        setResending(true);
        router.post(
            electronicResend.url(invoice.id),
            {},
            {
                preserveScroll: true,
                onFinish: () => setResending(false),
            },
        );
    }

    function handleCreditNoteSubmit(event: FormEvent): void {
        event.preventDefault();
        creditNoteForm.post(creditNoteStore.url(invoice.id), {
            preserveScroll: true,
            onSuccess: () => {
                creditNoteForm.reset();
                setCreditNoteOpen(false);
            },
        });
    }

    function handleDebitNoteSubmit(event: FormEvent): void {
        event.preventDefault();
        debitNoteForm.post(debitNoteStore.url(invoice.id), {
            preserveScroll: true,
            onSuccess: () => {
                debitNoteForm.reset();
                setDebitNoteOpen(false);
            },
        });
    }

    function handleVoidSubmit(event: FormEvent): void {
        event.preventDefault();
        voidForm.post(electronicVoidStore.url(invoice.id), {
            preserveScroll: true,
            onSuccess: () => {
                voidForm.reset();
                setVoidOpen(false);
            },
        });
    }

    return (
        <Card>
            <CardHeader className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div className="space-y-1">
                    <CardTitle className="flex items-center gap-2 text-base">
                        <ShieldCheck className="size-5 text-primary" />
                        Estado electrónico SUNAT y conservación legal
                    </CardTitle>
                    <CardDescription>
                        {doc
                            ? `${ELECTRONIC_PROVIDER_LABELS[doc.provider]} · ${ELECTRONIC_ENVIRONMENT_LABELS[doc.environment]} · ${BOLETA_DISPATCH_MODE_LABELS[doc.dispatch_mode]}`
                            : 'Comprobante electrónico sujeto a envío SUNAT / PSE.'}
                    </CardDescription>
                </div>

                <div className="flex flex-wrap gap-2">
                    {doc?.xml_url && (
                        <Button variant="outline" size="sm" asChild>
                            <a href={doc.xml_url}>
                                <Download className="size-3.5" />
                                XML
                            </a>
                        </Button>
                    )}
                    {doc?.cdr_url && (
                        <Button variant="outline" size="sm" asChild>
                            <a href={doc.cdr_url}>
                                <Download className="size-3.5" />
                                CDR
                            </a>
                        </Button>
                    )}
                    {canResendElectronic && (
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            disabled={resending}
                            onClick={handleResend}
                        >
                            <RefreshCw className="size-3.5" />
                            {resending ? 'Reenviando...' : 'Reenviar a SUNAT'}
                        </Button>
                    )}
                    {canEmitElectronicNotes && (
                        <>
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={() => setCreditNoteOpen(true)}
                            >
                                <FileMinus2 className="size-3.5" />
                                Nota de Crédito
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={() => setDebitNoteOpen(true)}
                            >
                                <FilePlus2 className="size-3.5" />
                                Nota de Débito
                            </Button>
                        </>
                    )}
                    {canVoidElectronic && (
                        <Button
                            type="button"
                            size="sm"
                            variant="destructive"
                            onClick={() => setVoidOpen(true)}
                        >
                            <Ban className="size-3.5" />
                            Dar de baja (SUNAT)
                        </Button>
                    )}
                </div>
            </CardHeader>

            <CardContent className="space-y-4 text-xs">
                {doc && (
                    <div className="grid gap-3 rounded-lg border bg-muted/30 p-3 sm:grid-cols-2 lg:grid-cols-4">
                        <div>
                            <span className="text-muted-foreground">
                                Estado SUNAT:
                            </span>
                            <div className="mt-1">
                                <Badge
                                    variant={
                                        doc.status === 'accepted'
                                            ? 'success'
                                            : doc.status === 'rejected' ||
                                                doc.status === 'voided'
                                              ? 'destructive'
                                              : 'warning'
                                    }
                                >
                                    {
                                        INVOICE_ELECTRONIC_STATUS_LABELS[
                                            doc.status
                                        ]
                                    }
                                </Badge>
                            </div>
                        </div>
                        <div>
                            <span className="text-muted-foreground">
                                Código / Intentos:
                            </span>
                            <div className="mt-1 font-mono font-semibold">
                                {doc.sunat_response_code ?? 'Pendiente'} ·{' '}
                                {doc.attempts} intento(s)
                            </div>
                        </div>
                        <div className="sm:col-span-2">
                            <span className="text-muted-foreground">
                                Respuesta SUNAT / PSE:
                            </span>
                            <div className="mt-1">
                                {doc.sunat_response_description ??
                                    'En cola de envío asíncrono.'}
                            </div>
                        </div>
                        {doc.digest_hash && (
                            <div className="sm:col-span-2 lg:col-span-4">
                                <span className="text-muted-foreground">
                                    Hash (DigestValue):{' '}
                                </span>
                                <span className="font-mono break-all">
                                    {doc.digest_hash}
                                </span>
                            </div>
                        )}
                    </div>
                )}

                {invoice.related_invoice && (
                    <div className="rounded-lg border p-3">
                        <span className="text-muted-foreground">
                            Comprobante modificado:{' '}
                        </span>
                        <Link
                            href={invoicesShow.url(invoice.related_invoice.id)}
                            className="font-mono font-semibold text-primary underline"
                        >
                            {invoice.related_invoice.full_number}
                        </Link>
                        {invoice.related_invoice.reason_code && (
                            <span className="ml-2 text-muted-foreground">
                                (Código {invoice.related_invoice.reason_code}:{' '}
                                {invoice.related_invoice.reason_description})
                            </span>
                        )}
                    </div>
                )}

                {invoice.child_notes && invoice.child_notes.length > 0 && (
                    <div className="space-y-2">
                        <p className="font-semibold">
                            Notas electrónicas vinculadas (NC / ND)
                        </p>
                        <div className="space-y-1.5">
                            {invoice.child_notes.map((note) => (
                                <div
                                    key={note.id}
                                    className="flex flex-wrap items-center justify-between gap-2 rounded-md border px-3 py-2"
                                >
                                    <div className="flex items-center gap-2">
                                        <Link
                                            href={invoicesShow.url(note.id)}
                                            className="font-mono font-semibold text-primary underline"
                                        >
                                            {note.full_number}
                                        </Link>
                                        <span className="text-muted-foreground">
                                            {
                                                DOCUMENT_SERIES_TYPE_LABELS[
                                                    note.document_type
                                                ]
                                            }
                                        </span>
                                    </div>
                                    <div className="flex items-center gap-2">
                                        <span className="font-mono font-semibold">
                                            {formatMoney(
                                                note.total,
                                                invoice.currency_symbol,
                                            )}
                                        </span>
                                        <Badge variant="secondary">
                                            {
                                                INVOICE_ELECTRONIC_STATUS_LABELS[
                                                    note.electronic_status
                                                ]
                                            }
                                        </Badge>
                                    </div>
                                </div>
                            ))}
                        </div>
                    </div>
                )}

                {invoice.void_requests && invoice.void_requests.length > 0 && (
                    <div className="space-y-2">
                        <p className="font-semibold">
                            Solicitudes de baja SUNAT (RA / RC)
                        </p>
                        <div className="space-y-1.5">
                            {invoice.void_requests.map((vr) => (
                                <div
                                    key={vr.id}
                                    className="flex flex-wrap items-center justify-between gap-2 rounded-md border px-3 py-2"
                                >
                                    <div>
                                        <span className="font-mono font-semibold">
                                            {vr.batch_code}
                                        </span>{' '}
                                        ·{' '}
                                        <span>
                                            {
                                                ELECTRONIC_VOID_TYPE_LABELS[
                                                    vr.void_type
                                                ]
                                            }
                                        </span>
                                        <p className="text-muted-foreground">
                                            Motivo: {vr.reason} (
                                            {vr.requested_at})
                                        </p>
                                    </div>
                                    <Badge
                                        variant={
                                            vr.status === 'accepted'
                                                ? 'destructive'
                                                : 'warning'
                                        }
                                    >
                                        {vr.status === 'accepted'
                                            ? 'Baja aceptada'
                                            : vr.status === 'rejected'
                                              ? 'Rechazada'
                                              : 'Pendiente'}
                                    </Badge>
                                </div>
                            ))}
                        </div>
                    </div>
                )}
            </CardContent>

            {/* Credit Note Dialog */}
            <Dialog open={creditNoteOpen} onOpenChange={setCreditNoteOpen}>
                <DialogContent>
                    <form
                        onSubmit={handleCreditNoteSubmit}
                        className="space-y-4"
                    >
                        <DialogHeader>
                            <DialogTitle>
                                Emitir Nota de Crédito electrónica
                            </DialogTitle>
                            <DialogDescription>
                                Generará serie{' '}
                                {invoice.document_type === 'factura'
                                    ? 'FC01'
                                    : 'BC01'}{' '}
                                sobre {invoice.full_number}. En anulación o
                                devolución reingresa automáticamente los
                                repuestos al Kardex al costo histórico.
                            </DialogDescription>
                        </DialogHeader>

                        <div className="space-y-2">
                            <Label>Motivo SUNAT (Catálogo 09)</Label>
                            <Select
                                value={creditNoteForm.data.reason_code}
                                onValueChange={(v) =>
                                    creditNoteForm.setData('reason_code', v)
                                }
                            >
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {SUNAT_CREDIT_NOTE_REASONS.map((r) => (
                                        <SelectItem key={r.code} value={r.code}>
                                            {r.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError
                                message={creditNoteForm.errors.reason_code}
                            />
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="nc_reason">
                                Sustento detallado
                            </Label>
                            <Textarea
                                id="nc_reason"
                                rows={3}
                                required
                                value={creditNoteForm.data.reason_description}
                                onChange={(e) =>
                                    creditNoteForm.setData(
                                        'reason_description',
                                        e.target.value,
                                    )
                                }
                                placeholder="Ej.: Devolución total del servicio / error de facturación..."
                            />
                            <InputError
                                message={
                                    creditNoteForm.errors.reason_description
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
                                disabled={creditNoteForm.processing}
                            >
                                Emitir Nota de Crédito
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Debit Note Dialog */}
            <Dialog open={debitNoteOpen} onOpenChange={setDebitNoteOpen}>
                <DialogContent>
                    <form
                        onSubmit={handleDebitNoteSubmit}
                        className="space-y-4"
                    >
                        <DialogHeader>
                            <DialogTitle>
                                Emitir Nota de Débito electrónica
                            </DialogTitle>
                            <DialogDescription>
                                Generará serie{' '}
                                {invoice.document_type === 'factura'
                                    ? 'FD01'
                                    : 'BD01'}{' '}
                                sobre {invoice.full_number}.
                            </DialogDescription>
                        </DialogHeader>

                        <div className="space-y-2">
                            <Label>Motivo SUNAT (Catálogo 10)</Label>
                            <Select
                                value={debitNoteForm.data.reason_code}
                                onValueChange={(v) =>
                                    debitNoteForm.setData('reason_code', v)
                                }
                            >
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {SUNAT_DEBIT_NOTE_REASONS.map((r) => (
                                        <SelectItem key={r.code} value={r.code}>
                                            {r.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError
                                message={debitNoteForm.errors.reason_code}
                            />
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="nd_amount">
                                Importe adicional ({invoice.currency_symbol})
                            </Label>
                            <Input
                                id="nd_amount"
                                type="number"
                                step="0.01"
                                min="0.01"
                                required
                                value={debitNoteForm.data.amount}
                                onChange={(e) =>
                                    debitNoteForm.setData(
                                        'amount',
                                        e.target.value,
                                    )
                                }
                            />
                            <InputError message={debitNoteForm.errors.amount} />
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="nd_reason">
                                Sustento detallado
                            </Label>
                            <Textarea
                                id="nd_reason"
                                rows={3}
                                required
                                value={debitNoteForm.data.reason_description}
                                onChange={(e) =>
                                    debitNoteForm.setData(
                                        'reason_description',
                                        e.target.value,
                                    )
                                }
                            />
                            <InputError
                                message={
                                    debitNoteForm.errors.reason_description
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
                                disabled={debitNoteForm.processing}
                            >
                                Emitir Nota de Débito
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* SUNAT Void Dialog */}
            <Dialog open={voidOpen} onOpenChange={setVoidOpen}>
                <DialogContent>
                    <form onSubmit={handleVoidSubmit} className="space-y-4">
                        <DialogHeader>
                            <DialogTitle>
                                {invoice.document_type === 'factura'
                                    ? 'Comunicación de Baja SUNAT (RA)'
                                    : 'Resumen Diario de Baja SUNAT (RC)'}
                            </DialogTitle>
                            <DialogDescription>
                                Solicita la baja formal de {invoice.full_number}{' '}
                                dentro del plazo legal configurado. Si venció el
                                plazo, emite una Nota de Crédito.
                            </DialogDescription>
                        </DialogHeader>

                        <div className="space-y-2">
                            <Label htmlFor="void_reason">
                                Motivo de baja (obligatorio)
                            </Label>
                            <Textarea
                                id="void_reason"
                                rows={3}
                                required
                                value={voidForm.data.reason}
                                onChange={(e) =>
                                    voidForm.setData('reason', e.target.value)
                                }
                                placeholder="Ej.: Error en emisión de datos del comprobante..."
                            />
                            <InputError message={voidForm.errors.reason} />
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
                                Enviar solicitud de baja
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </Card>
    );
}
