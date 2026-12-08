import { Link, router, useForm } from '@inertiajs/react';
import {
    Banknote,
    CheckCircle2,
    FileCheck2,
    FileText,
    Layers,
    Loader2,
    MessageCircle,
    Package,
    Pencil,
    Plus,
    Printer,
    Receipt,
    ShieldCheck,
    Trash2,
    Wallet,
    Wrench,
    XCircle,
} from 'lucide-react';
import type { FormEvent } from 'react';
import { useMemo, useState } from 'react';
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
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import {
    calculateDiscountedLinePreview,
    formatMoney,
    formatQuantity,
    previewTaxBreakdown,
} from '@/lib/decimal';
import {
    DOCUMENT_SERIES_TYPE_LABELS,
    INVOICE_ELECTRONIC_STATUS_LABELS,
    INVOICE_PAYMENT_STATUS_LABELS,
    INVOICE_STATUS_LABELS,
    PAYMENT_CONDITION_LABELS,
    PAYMENT_METHOD_LABELS,
    PAYMENT_STATUS_LABELS,
    SERVICE_ORDER_ITEM_APPROVAL_LABELS,
    SERVICE_ORDER_ITEM_TYPE_LABELS,
    SUNAT_UNIT_LABELS,
    TAX_AFFECTATION_LABELS,
    TAX_REGIME_LABELS,
} from '@/lib/labels';
import { store as paymentsCustomerStore } from '@/routes/payments/customer';
import {
    applyKit as serviceOrdersApplyKit,
    settle as serviceOrdersSettle,
} from '@/routes/service-orders';
import {
    approval as serviceOrderItemsApproval,
    destroy as serviceOrderItemsDestroy,
    store as serviceOrderItemsStore,
    update as serviceOrderItemsUpdate,
} from '@/routes/service-orders/items';
import type {
    BankOption,
    DocumentSeriesTypeCode,
    MaintenanceKitItemRecord,
    MechanicOption,
    OrderCatalogProductOption,
    OrderCatalogServiceOption,
    PaymentConditionCode,
    PaymentMethodCode,
    PaymentTermOption,
    ServiceOrderDetail,
    ServiceOrderItemApprovalStatusCode,
    ServiceOrderItemDetail,
    ServiceOrderItemTypeCode,
    SunatUnitCodeValue,
    TaxAffectationCode,
    TaxRegimeCode,
    YapeAccountOption,
} from '@/types';

type TaxContextProp = {
    tax_regime: TaxRegimeCode;
    discriminates_igv: boolean;
    default_igv_rate: string;
    currency_symbol: string;
};

type ServiceOrderItemsPanelProps = {
    order: ServiceOrderDetail;
    mechanics: MechanicOption[];
    maintenanceKits: MaintenanceKitItemRecord[];
    catalogProducts: OrderCatalogProductOption[];
    catalogServices: OrderCatalogServiceOption[];
    paymentTerms: PaymentTermOption[];
    banks: BankOption[];
    yapeAccounts: YapeAccountOption[];
    canUpdate: boolean;
    canSettle: boolean;
    canRecordAdvance: boolean;
    canViewCosts: boolean;
    maxDiscountPercent: string;
    taxContext: TaxContextProp;
    onConflict: (status: number) => boolean | undefined;
};

const PAYMENT_METHODS: readonly PaymentMethodCode[] = [
    'cash',
    'yape',
    'plin',
    'bank_transfer',
    'card',
];

const ITEM_TYPES: readonly ServiceOrderItemTypeCode[] = [
    'part_stock',
    'labor',
    'part_external',
    'client_supplied',
];

const SUNAT_UNITS: readonly SunatUnitCodeValue[] = [
    'NIU',
    'LTR',
    'KGM',
    'MTR',
    'ZZ',
];

const TAX_AFFECTATIONS: readonly TaxAffectationCode[] = [
    'taxed',
    'exempt',
    'unaffected',
];

function approvalBadgeVariant(
    status: ServiceOrderItemApprovalStatusCode,
): 'success' | 'warning' | 'destructive' {
    switch (status) {
        case 'approved':
            return 'success';
        case 'pending_approval':
            return 'warning';
        case 'rejected':
            return 'destructive';
    }
}

function buildPeruWhatsappUrl(rawPhone: string, message: string): string {
    const digits = rawPhone.replace(/\D/g, '');
    const normalized =
        digits.length === 9
            ? `51${digits}`
            : digits.startsWith('51') && digits.length >= 11
              ? digits
              : digits;

    const encoded = encodeURIComponent(message);

    return normalized.length >= 9
        ? `https://wa.me/${normalized}?text=${encoded}`
        : `https://wa.me/?text=${encoded}`;
}

export function ServiceOrderItemsPanel({
    order,
    mechanics,
    maintenanceKits,
    catalogProducts,
    catalogServices,
    paymentTerms,
    banks,
    yapeAccounts,
    canUpdate,
    canSettle,
    canRecordAdvance,
    canViewCosts,
    maxDiscountPercent,
    taxContext,
    onConflict,
}: ServiceOrderItemsPanelProps) {
    const currency = taxContext.currency_symbol;
    const isQuote = order.status === 'quote';
    const isWarrantyOrder = order.payer_type !== 'client';

    // 1-click kit loader state
    const [selectedKitId, setSelectedKitId] = useState<string>(
        maintenanceKits[0] ? String(maintenanceKits[0].id) : '',
    );
    const [kitApprovalMode, setKitApprovalMode] = useState<
        'approved' | 'pending_approval'
    >('approved');
    const [kitMechanicId, setKitMechanicId] = useState<string>(
        order.lead_employee_id ? String(order.lead_employee_id) : 'none',
    );
    const [applyingKit, setApplyingKit] = useState(false);

    // Item add/edit modal state
    const [itemDialogOpen, setItemDialogOpen] = useState(false);
    const [editingItem, setEditingItem] =
        useState<ServiceOrderItemDetail | null>(null);
    const [busyItemId, setBusyItemId] = useState<number | null>(null);

    // Settlement modal state
    const [settleDialogOpen, setSettleDialogOpen] = useState(false);

    // Advance payment modal state
    const [advanceDialogOpen, setAdvanceDialogOpen] = useState(false);

    const creditTerms = useMemo(
        () => paymentTerms.filter((term) => term.days > 0),
        [paymentTerms],
    );

    const advanceForm = useForm({
        client_id: order.client.id,
        service_order_id: order.id,
        payment_method: 'cash' as PaymentMethodCode,
        bank_id: '',
        yape_account_id: '',
        amount: '',
        reference_number: '',
        notes: '',
    });

    const filteredYapeAccounts = useMemo(
        () =>
            yapeAccounts.filter(
                (account) =>
                    account.provider === advanceForm.data.payment_method,
            ),
        [yapeAccounts, advanceForm.data.payment_method],
    );

    const itemForm = useForm({
        lock_version: order.lock_version,
        item_type: 'part_stock' as ServiceOrderItemTypeCode,
        approval_status: 'approved' as ServiceOrderItemApprovalStatusCode,
        product_id: '',
        service_id: '',
        employee_id: order.lead_employee_id
            ? String(order.lead_employee_id)
            : 'none',
        description: '',
        sunat_unit_code: 'NIU' as SunatUnitCodeValue,
        tax_affectation: 'taxed' as TaxAffectationCode,
        quantity: '1',
        unit_price: '',
        internal_cost_unit: '',
        discount_percent: '0',
        is_warranty_covered: isWarrantyOrder,
        notes: '',
    });

    const settleForm = useForm({
        lock_version: order.lock_version,
        document_type: 'internal_sale_note' as DocumentSeriesTypeCode,
        payment_condition: 'cash' as PaymentConditionCode,
        payment_term_id: '',
        due_date: '',
        notes: '',
    });

    const productsById = useMemo(
        () => new Map(catalogProducts.map((p) => [String(p.id), p])),
        [catalogProducts],
    );

    const servicesById = useMemo(
        () => new Map(catalogServices.map((s) => [String(s.id), s])),
        [catalogServices],
    );

    const pendingItems = useMemo(
        () =>
            order.items.filter(
                (item) => item.approval_status === 'pending_approval',
            ),
        [order.items],
    );

    const whatsappApprovalUrl = useMemo(() => {
        if (pendingItems.length === 0) {
            return null;
        }

        const lines = pendingItems.map(
            (item) =>
                `• ${formatQuantity(item.quantity)} x ${item.description} — ${formatMoney(item.client_amount, currency)}`,
        );

        const vehicleIdText = order.vehicle.plate
            ? `placa ${order.vehicle.plate}`
            : `${order.vehicle.brand} ${order.vehicle.model}`;

        const message = [
            `Hola ${order.client.full_name}, te escribimos por tu orden ${order.order_code} (${vehicleIdText}).`,
            `Solicitamos tu aprobación para los siguientes trabajos/repuestos adicionales:`,
            ...lines,
            `Total adicional estimado: ${formatMoney(order.items_summary.pending_client_total, currency)}.`,
            `Por favor respóndenos con APROBADO para proceder.`,
        ].join('\n');

        return buildPeruWhatsappUrl(order.client.phone_whatsapp, message);
    }, [pendingItems, order, currency]);

    const selectedProduct = productsById.get(itemForm.data.product_id);
    const selectedService = servicesById.get(itemForm.data.service_id);

    const effectivePreviewPrice = useMemo(() => {
        if (itemForm.data.item_type === 'client_supplied') {
            return '0.0000';
        }
        if (itemForm.data.unit_price.trim() !== '') {
            return itemForm.data.unit_price;
        }
        if (itemForm.data.item_type === 'part_stock' && selectedProduct) {
            return selectedProduct.effective_price;
        }
        if (itemForm.data.item_type === 'labor' && selectedService) {
            return selectedService.effective_price;
        }

        return '0.0000';
    }, [
        itemForm.data.item_type,
        itemForm.data.unit_price,
        selectedProduct,
        selectedService,
    ]);

    const linePreview = useMemo(() => {
        if (itemForm.data.item_type === 'client_supplied') {
            return {
                gross: '0.00',
                discountAmount: '0.00',
                netTotal: '0.00',
                clientAmount: '0.00',
            };
        }
        const calc = calculateDiscountedLinePreview(
            itemForm.data.quantity || '0',
            effectivePreviewPrice,
            itemForm.data.discount_percent || '0',
        );

        return {
            ...calc,
            clientAmount:
                itemForm.data.is_warranty_covered || isWarrantyOrder
                    ? '0.00'
                    : calc.netTotal,
        };
    }, [
        itemForm.data.item_type,
        itemForm.data.quantity,
        itemForm.data.discount_percent,
        itemForm.data.is_warranty_covered,
        effectivePreviewPrice,
        isWarrantyOrder,
    ]);

    const settlementTaxPreview = useMemo(
        () =>
            previewTaxBreakdown(
                order.items_summary.approved_client_total,
                taxContext.discriminates_igv ? taxContext.default_igv_rate : 0,
            ),
        [
            order.items_summary.approved_client_total,
            taxContext.discriminates_igv,
            taxContext.default_igv_rate,
        ],
    );

    function openAddItemDialog(): void {
        setEditingItem(null);
        itemForm.setData({
            lock_version: order.lock_version,
            item_type: 'part_stock',
            approval_status: 'approved',
            product_id: '',
            service_id: '',
            employee_id: order.lead_employee_id
                ? String(order.lead_employee_id)
                : 'none',
            description: '',
            sunat_unit_code: 'NIU',
            tax_affectation: 'taxed',
            quantity: '1',
            unit_price: '',
            internal_cost_unit: '',
            discount_percent: '0',
            is_warranty_covered: isWarrantyOrder,
            notes: '',
        });
        itemForm.clearErrors();
        setItemDialogOpen(true);
    }

    function openEditItemDialog(item: ServiceOrderItemDetail): void {
        setEditingItem(item);
        itemForm.setData({
            lock_version: order.lock_version,
            item_type: item.item_type,
            approval_status: item.approval_status,
            product_id: item.product_id ? String(item.product_id) : '',
            service_id: item.service_id ? String(item.service_id) : '',
            employee_id: item.employee_id ? String(item.employee_id) : 'none',
            description: item.description,
            sunat_unit_code: item.sunat_unit_code,
            tax_affectation: item.tax_affectation,
            quantity: formatQuantity(item.quantity),
            unit_price: item.unit_price,
            internal_cost_unit: item.cost_price_snapshot ?? '',
            discount_percent: formatQuantity(item.discount_percent),
            is_warranty_covered: item.is_warranty_covered,
            notes: item.notes,
        });
        itemForm.clearErrors();
        setItemDialogOpen(true);
    }

    function handleItemSubmit(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();

        itemForm.transform((data) => ({
            ...data,
            lock_version: order.lock_version,
            product_id:
                data.item_type === 'part_stock' && data.product_id !== ''
                    ? Number(data.product_id)
                    : null,
            service_id:
                data.item_type === 'labor' && data.service_id !== ''
                    ? Number(data.service_id)
                    : null,
            employee_id:
                data.item_type === 'labor' && data.employee_id !== 'none'
                    ? Number(data.employee_id)
                    : null,
            unit_price:
                data.item_type === 'client_supplied'
                    ? '0'
                    : data.unit_price.trim() === ''
                      ? null
                      : data.unit_price,
            internal_cost_unit:
                data.internal_cost_unit.trim() === ''
                    ? null
                    : data.internal_cost_unit,
            discount_percent:
                data.item_type === 'client_supplied'
                    ? '0'
                    : data.discount_percent || '0',
            is_warranty_covered:
                data.item_type === 'client_supplied'
                    ? false
                    : data.is_warranty_covered,
        }));

        if (editingItem) {
            itemForm.put(
                serviceOrderItemsUpdate.url({
                    serviceOrder: order.id,
                    item: editingItem.id,
                }),
                {
                    preserveScroll: true,
                    onSuccess: () => {
                        setItemDialogOpen(false);
                    },
                    onHttpException: (response) => onConflict(response.status),
                },
            );
        } else {
            itemForm.post(serviceOrderItemsStore.url(order.id), {
                preserveScroll: true,
                onSuccess: () => {
                    setItemDialogOpen(false);
                },
                onHttpException: (response) => onConflict(response.status),
            });
        }
    }

    function handleApprovalChange(
        item: ServiceOrderItemDetail,
        nextApproval: ServiceOrderItemApprovalStatusCode,
    ): void {
        setBusyItemId(item.id);
        router.patch(
            serviceOrderItemsApproval.url({
                serviceOrder: order.id,
                item: item.id,
            }),
            {
                lock_version: order.lock_version,
                approval_status: nextApproval,
            },
            {
                preserveScroll: true,
                onHttpException: (response) => onConflict(response.status),
                onFinish: () => {
                    setBusyItemId(null);
                },
            },
        );
    }

    function handleRemoveItem(item: ServiceOrderItemDetail): void {
        setBusyItemId(item.id);
        router.delete(
            serviceOrderItemsDestroy.url({
                serviceOrder: order.id,
                item: item.id,
            }),
            {
                data: { lock_version: order.lock_version },
                preserveScroll: true,
                onHttpException: (response) => onConflict(response.status),
                onFinish: () => {
                    setBusyItemId(null);
                },
            },
        );
    }

    function handleApplyKit(): void {
        if (selectedKitId === '') {
            return;
        }
        setApplyingKit(true);

        router.post(
            serviceOrdersApplyKit.url(order.id),
            {
                lock_version: order.lock_version,
                maintenance_kit_id: Number(selectedKitId),
                approval_status: kitApprovalMode,
                employee_id:
                    kitMechanicId === 'none' ? null : Number(kitMechanicId),
            },
            {
                preserveScroll: true,
                onHttpException: (response) => onConflict(response.status),
                onFinish: () => {
                    setApplyingKit(false);
                },
            },
        );
    }

    function openSettleDialog(): void {
        settleForm.setData({
            lock_version: order.lock_version,
            document_type: 'internal_sale_note',
            payment_condition: 'cash',
            payment_term_id: creditTerms[0] ? String(creditTerms[0].id) : '',
            due_date: '',
            notes: '',
        });
        settleForm.clearErrors();
        setSettleDialogOpen(true);
    }

    function handleSettleSubmit(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();

        settleForm.transform((data) => ({
            ...data,
            lock_version: order.lock_version,
            payment_term_id:
                data.payment_condition === 'credit' &&
                data.payment_term_id !== ''
                    ? Number(data.payment_term_id)
                    : null,
            due_date:
                data.payment_condition === 'credit' && data.due_date !== ''
                    ? data.due_date
                    : null,
        }));

        settleForm.post(serviceOrdersSettle.url(order.id), {
            preserveScroll: true,
            onSuccess: () => {
                setSettleDialogOpen(false);
            },
            onHttpException: (response) => onConflict(response.status),
        });
    }

    function openAdvanceDialog(): void {
        advanceForm.setData({
            client_id: order.client.id,
            service_order_id: order.id,
            payment_method: 'cash',
            bank_id: '',
            yape_account_id: '',
            amount: '',
            reference_number: '',
            notes: '',
        });
        advanceForm.clearErrors();
        setAdvanceDialogOpen(true);
    }

    function handleAdvanceSubmit(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();

        advanceForm.transform((data) => ({
            client_id: order.client.id,
            service_order_id: order.id,
            payment_method: data.payment_method,
            bank_id:
                (data.payment_method === 'bank_transfer' ||
                    data.payment_method === 'card') &&
                data.bank_id !== ''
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
        }));

        advanceForm.post(paymentsCustomerStore.url(), {
            preserveScroll: true,
            onSuccess: () => {
                setAdvanceDialogOpen(false);
            },
        });
    }

    const canTriggerSettle =
        canSettle &&
        !order.items_summary.has_pending_approval &&
        order.items_summary.approved_billable_count > 0;

    return (
        <div className="space-y-4">
            {/* Issued immutable invoice banner */}
            {order.active_invoice && (
                <Card className="border-emerald-300 bg-emerald-50/40 dark:border-emerald-900 dark:bg-emerald-950/20">
                    <CardContent className="flex flex-wrap items-center justify-between gap-4 py-4">
                        <div className="space-y-1">
                            <div className="flex flex-wrap items-center gap-2">
                                <FileCheck2 className="size-5 text-emerald-700" />
                                <span className="font-mono text-base font-bold">
                                    {order.active_invoice.full_number}
                                </span>
                                <Badge variant="success">
                                    {
                                        INVOICE_STATUS_LABELS[
                                            order.active_invoice.status
                                        ]
                                    }
                                </Badge>
                                <Badge variant="outline">
                                    {
                                        INVOICE_PAYMENT_STATUS_LABELS[
                                            order.active_invoice.payment_status
                                        ]
                                    }
                                </Badge>
                                <Badge variant="secondary">
                                    {
                                        INVOICE_ELECTRONIC_STATUS_LABELS[
                                            order.active_invoice
                                                .electronic_status
                                        ]
                                    }
                                </Badge>
                                {order.active_invoice.credit_badge && (
                                    <Badge variant="warning">
                                        {order.active_invoice.credit_badge}
                                    </Badge>
                                )}
                            </div>
                            <p className="text-xs text-muted-foreground">
                                {
                                    DOCUMENT_SERIES_TYPE_LABELS[
                                        order.active_invoice.document_type
                                    ]
                                }{' '}
                                · Emitido el {order.active_invoice.issued_at} ·
                                Total:{' '}
                                <span className="font-mono font-semibold text-foreground">
                                    {formatMoney(
                                        order.active_invoice.total,
                                        order.active_invoice.currency_symbol,
                                    )}
                                </span>{' '}
                                · Pagado:{' '}
                                <span className="font-mono font-semibold text-emerald-700">
                                    {formatMoney(
                                        order.active_invoice.paid_amount,
                                        order.active_invoice.currency_symbol,
                                    )}
                                </span>{' '}
                                · Saldo:{' '}
                                <span className="font-mono font-semibold text-foreground">
                                    {formatMoney(
                                        order.active_invoice.balance_due,
                                        order.active_invoice.currency_symbol,
                                    )}
                                </span>
                            </p>
                        </div>

                        <div className="flex flex-wrap items-center gap-2">
                            <Button variant="outline" size="sm" asChild>
                                <Link href={order.active_invoice.show_url}>
                                    <FileText className="size-4" />
                                    Ver comprobante
                                </Link>
                            </Button>
                            <Button variant="outline" size="sm" asChild>
                                <a
                                    href={order.active_invoice.pdf_a4_url}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                >
                                    <Printer className="size-4" />
                                    PDF A4
                                </a>
                            </Button>
                            <Button size="sm" asChild>
                                <a
                                    href={order.active_invoice.pdf_80mm_url}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                >
                                    <Receipt className="size-4" />
                                    Ticket 80 mm
                                </a>
                            </Button>
                        </div>
                    </CardContent>
                </Card>
            )}

            {/* Financial summary KPIs */}
            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <Card>
                    <CardContent className="py-3">
                        <p className="text-xs text-muted-foreground">
                            Total aprobado (Cliente)
                        </p>
                        <p className="mt-1 font-mono text-xl font-bold text-primary">
                            {formatMoney(
                                order.items_summary.approved_client_total,
                                currency,
                            )}
                        </p>
                        <p className="text-[11px] text-muted-foreground">
                            {order.items_summary.approved_count} ítem(s)
                            aprobados
                        </p>
                    </CardContent>
                </Card>

                <Card>
                    <CardContent className="py-3">
                        <p className="text-xs text-muted-foreground">
                            Adicionales por aprobar
                        </p>
                        <p className="mt-1 font-mono text-xl font-bold text-amber-600">
                            {formatMoney(
                                order.items_summary.pending_client_total,
                                currency,
                            )}
                        </p>
                        <p className="text-[11px] text-muted-foreground">
                            {pendingItems.length} línea(s) sin reservar stock
                        </p>
                    </CardContent>
                </Card>

                <Card>
                    <CardContent className="py-3">
                        <p className="text-xs text-muted-foreground">
                            Cubierto por garantía / seguro
                        </p>
                        <p className="mt-1 font-mono text-xl font-bold text-foreground">
                            {formatMoney(
                                order.items_summary.warranty_covered_total,
                                currency,
                            )}
                        </p>
                        <p className="text-[11px] text-muted-foreground">
                            Cobro al cliente: {formatMoney('0.00', currency)}
                        </p>
                    </CardContent>
                </Card>

                {canViewCosts &&
                    order.items_summary.internal_cost_total !== undefined && (
                        <Card>
                            <CardContent className="py-3">
                                <p className="text-xs text-muted-foreground">
                                    Costo interno acumulado
                                </p>
                                <p className="mt-1 font-mono text-xl font-bold text-foreground">
                                    {formatMoney(
                                        order.items_summary.internal_cost_total,
                                        currency,
                                    )}
                                </p>
                                <p className="text-[11px] text-muted-foreground">
                                    Visible solo con permiso de costos
                                </p>
                            </CardContent>
                        </Card>
                    )}
            </div>

            {/* Quote notice about stock reservation */}
            {isQuote && (
                <Alert>
                    <Package />
                    <AlertDescription className="text-xs">
                        Esta orden está en estado <strong>Presupuesto</strong>:
                        los repuestos de almacén agregados{' '}
                        <strong>NO reservan stock</strong> hasta que conviertas
                        el presupuesto a <strong>Recibido</strong>.
                    </AlertDescription>
                </Alert>
            )}

            {/* Pending additional items WhatsApp approval banner */}
            {pendingItems.length > 0 && whatsappApprovalUrl && (
                <Alert variant="warning">
                    <MessageCircle />
                    <AlertDescription className="flex flex-wrap items-center justify-between gap-3">
                        <span className="text-xs">
                            Hay{' '}
                            <strong>
                                {pendingItems.length} ítem(s) adicionales
                                pendientes de aprobación
                            </strong>{' '}
                            por{' '}
                            <span className="font-mono font-semibold">
                                {formatMoney(
                                    order.items_summary.pending_client_total,
                                    currency,
                                )}
                            </span>
                            . Los repuestos pendientes no reservan stock hasta
                            aprobarse.
                        </span>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            asChild
                        >
                            <a
                                href={whatsappApprovalUrl}
                                target="_blank"
                                rel="noopener noreferrer"
                            >
                                <MessageCircle className="size-4 text-emerald-600" />
                                Solicitar aprobación por WhatsApp
                            </a>
                        </Button>
                    </AlertDescription>
                </Alert>
            )}

            {/* 1-click kit loader + Add item + Settle actions */}
            {(canUpdate || canSettle) && !order.active_invoice && (
                <Card>
                    <CardHeader className="pb-3">
                        <CardTitle className="flex flex-wrap items-center justify-between gap-2 text-sm">
                            <span className="flex items-center gap-2">
                                <Layers className="size-4 text-primary" />
                                Carga rápida de kits, ítems y liquidación
                            </span>
                            <div className="flex flex-wrap items-center gap-2">
                                {canUpdate && (
                                    <Button
                                        type="button"
                                        size="sm"
                                        onClick={openAddItemDialog}
                                    >
                                        <Plus className="size-4" />
                                        Agregar ítem
                                    </Button>
                                )}
                                {canSettle && (
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="default"
                                        disabled={!canTriggerSettle}
                                        onClick={openSettleDialog}
                                    >
                                        <FileCheck2 className="size-4" />
                                        Liquidar y emitir comprobante
                                    </Button>
                                )}
                            </div>
                        </CardTitle>
                        {canSettle && !canTriggerSettle && (
                            <CardDescription className="text-xs text-amber-700">
                                {order.items_summary.has_pending_approval
                                    ? 'Aprueba o rechaza los ítems adicionales pendientes antes de liquidar.'
                                    : 'Agrega al menos un repuesto o mano de obra aprobados para poder liquidar.'}
                            </CardDescription>
                        )}
                    </CardHeader>

                    {canUpdate && maintenanceKits.length > 0 && (
                        <CardContent className="grid gap-3 border-t pt-3 sm:grid-cols-12">
                            <div className="sm:col-span-5">
                                <Label
                                    htmlFor="quick_kit_select"
                                    className="text-xs"
                                >
                                    Kit de mantenimiento Bajaj (1 clic)
                                </Label>
                                <Select
                                    value={selectedKitId}
                                    onValueChange={setSelectedKitId}
                                >
                                    <SelectTrigger
                                        id="quick_kit_select"
                                        className="mt-1 h-9 text-xs"
                                    >
                                        <SelectValue placeholder="Seleccionar kit..." />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {maintenanceKits.map((kit) => (
                                            <SelectItem
                                                key={kit.id}
                                                value={String(kit.id)}
                                            >
                                                {kit.code} — {kit.name} (
                                                {formatMoney(
                                                    kit.estimated_total,
                                                    currency,
                                                )}
                                                )
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="sm:col-span-3">
                                <Label
                                    htmlFor="quick_kit_mechanic"
                                    className="text-xs"
                                >
                                    Mecánico mano de obra
                                </Label>
                                <Select
                                    value={kitMechanicId}
                                    onValueChange={setKitMechanicId}
                                >
                                    <SelectTrigger
                                        id="quick_kit_mechanic"
                                        className="mt-1 h-9 text-xs"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="none">
                                            Usar mecánico líder
                                        </SelectItem>
                                        {mechanics.map((m) => (
                                            <SelectItem
                                                key={m.id}
                                                value={String(m.id)}
                                            >
                                                {m.full_name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="sm:col-span-2">
                                <Label
                                    htmlFor="quick_kit_approval"
                                    className="text-xs"
                                >
                                    Ingresar como
                                </Label>
                                <Select
                                    value={kitApprovalMode}
                                    onValueChange={(v) =>
                                        setKitApprovalMode(
                                            v as
                                                | 'approved'
                                                | 'pending_approval',
                                        )
                                    }
                                >
                                    <SelectTrigger
                                        id="quick_kit_approval"
                                        className="mt-1 h-9 text-xs"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="approved">
                                            Aprobado
                                        </SelectItem>
                                        <SelectItem value="pending_approval">
                                            Por aprobar
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="flex items-end sm:col-span-2">
                                <Button
                                    type="button"
                                    variant="secondary"
                                    className="h-9 w-full text-xs"
                                    disabled={
                                        applyingKit || selectedKitId === ''
                                    }
                                    onClick={handleApplyKit}
                                >
                                    {applyingKit ? (
                                        <Loader2 className="size-3.5 animate-spin" />
                                    ) : (
                                        <Layers className="size-3.5" />
                                    )}
                                    Cargar kit
                                </Button>
                            </div>
                        </CardContent>
                    )}
                </Card>
            )}

            {/* Advance payments on service order */}
            {(canRecordAdvance || order.advance_payments.length > 0) && (
                <Card>
                    <CardHeader className="pb-3">
                        <CardTitle className="flex flex-wrap items-center justify-between gap-2 text-sm">
                            <span className="flex items-center gap-2">
                                <Wallet className="size-4 text-primary" />
                                Adelantos registrados en la orden (
                                {order.advance_payments.length})
                            </span>
                            <div className="flex flex-wrap items-center gap-2">
                                <Badge
                                    variant="secondary"
                                    className="font-mono text-xs"
                                >
                                    Vigentes:{' '}
                                    {formatMoney(
                                        order.active_advances_total,
                                        currency,
                                    )}
                                </Badge>
                                {canRecordAdvance && (
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        onClick={openAdvanceDialog}
                                    >
                                        <Banknote className="size-4" />
                                        Registrar adelanto
                                    </Button>
                                )}
                            </div>
                        </CardTitle>
                        <CardDescription className="text-xs">
                            Los adelantos vigentes se imputan automáticamente al
                            comprobante al liquidar la orden, manteniendo el
                            comprobante inmutable.
                        </CardDescription>
                    </CardHeader>
                    {order.advance_payments.length > 0 && (
                        <CardContent>
                            <div
                                tabIndex={0}
                                role="region"
                                aria-label="Adelantos registrados en la orden"
                                className="overflow-x-auto rounded-lg border"
                            >
                                <table className="w-full text-left text-xs">
                                    <thead className="border-b bg-muted/50 text-muted-foreground uppercase">
                                        <tr>
                                            <th
                                                scope="col"
                                                className="px-3 py-2"
                                            >
                                                Código
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-3 py-2"
                                            >
                                                Fecha
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-3 py-2"
                                            >
                                                Método / Ref.
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-3 py-2 text-right"
                                            >
                                                Monto
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-3 py-2 text-right"
                                            >
                                                Imputado
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-3 py-2 text-right"
                                            >
                                                Estado
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {order.advance_payments.map(
                                            (advance) => (
                                                <tr
                                                    key={advance.id}
                                                    className={
                                                        advance.status ===
                                                        'voided'
                                                            ? 'opacity-60'
                                                            : undefined
                                                    }
                                                >
                                                    <td className="px-3 py-2 font-mono font-medium whitespace-nowrap">
                                                        {advance.payment_code}
                                                    </td>
                                                    <td className="px-3 py-2 font-mono whitespace-nowrap">
                                                        {advance.paid_at}
                                                    </td>
                                                    <td className="px-3 py-2">
                                                        <span>
                                                            {
                                                                PAYMENT_METHOD_LABELS[
                                                                    advance
                                                                        .payment_method
                                                                ]
                                                            }
                                                        </span>
                                                        {advance.reference_number && (
                                                            <span className="ml-1.5 font-mono text-[11px] text-muted-foreground">
                                                                (
                                                                {
                                                                    advance.reference_number
                                                                }
                                                                )
                                                            </span>
                                                        )}
                                                    </td>
                                                    <td className="px-3 py-2 text-right font-mono font-semibold whitespace-nowrap">
                                                        {formatMoney(
                                                            advance.amount_pen,
                                                            currency,
                                                        )}
                                                    </td>
                                                    <td className="px-3 py-2 text-right font-mono whitespace-nowrap text-muted-foreground">
                                                        {formatMoney(
                                                            advance.allocated_amount,
                                                            currency,
                                                        )}
                                                    </td>
                                                    <td className="px-3 py-2 text-right whitespace-nowrap">
                                                        <Badge
                                                            variant={
                                                                advance.status ===
                                                                'active'
                                                                    ? 'success'
                                                                    : 'destructive'
                                                            }
                                                        >
                                                            {
                                                                PAYMENT_STATUS_LABELS[
                                                                    advance
                                                                        .status
                                                                ]
                                                            }
                                                        </Badge>
                                                    </td>
                                                </tr>
                                            ),
                                        )}
                                    </tbody>
                                </table>
                            </div>
                        </CardContent>
                    )}
                </Card>
            )}

            {/* Service order items table */}
            <Card>
                <CardHeader className="pb-3">
                    <CardTitle className="text-base">
                        Ítems de la orden ({order.items.length})
                    </CardTitle>
                    <CardDescription>
                        Repuestos de almacén (reserva atómica en orden activa),
                        mano de obra con mecánico por línea, repuestos externos
                        y repuestos suministrados por el cliente.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <div
                        tabIndex={0}
                        role="region"
                        aria-label="Ítems de la orden de servicio"
                        className="overflow-x-auto rounded-lg border"
                    >
                        <table className="w-full text-left text-xs">
                            <thead className="border-b bg-muted/50 text-muted-foreground uppercase">
                                <tr>
                                    <th scope="col" className="px-3 py-2.5">
                                        Ítem / Detalle
                                    </th>
                                    <th scope="col" className="px-3 py-2.5">
                                        Aprobación / Reserva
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
                                        P. Unit. / Desc.
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-3 py-2.5 text-right"
                                    >
                                        Cliente
                                    </th>
                                    {canViewCosts && (
                                        <th
                                            scope="col"
                                            className="px-3 py-2.5 text-right"
                                        >
                                            Costo int.
                                        </th>
                                    )}
                                    {canUpdate && (
                                        <th
                                            scope="col"
                                            className="px-3 py-2.5 text-right"
                                        >
                                            Acciones
                                        </th>
                                    )}
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {order.items.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={
                                                5 +
                                                (canViewCosts ? 1 : 0) +
                                                (canUpdate ? 1 : 0)
                                            }
                                            className="px-4 py-8 text-center text-muted-foreground"
                                        >
                                            Aún no se han agregado repuestos ni
                                            mano de obra a esta orden. Usa un
                                            kit rápido o agrega ítems
                                            individualmente.
                                        </td>
                                    </tr>
                                ) : (
                                    order.items.map((item) => (
                                        <tr
                                            key={item.id}
                                            className={
                                                item.approval_status ===
                                                'rejected'
                                                    ? 'bg-muted/30 opacity-65'
                                                    : undefined
                                            }
                                        >
                                            <td className="px-3 py-2.5">
                                                <div className="flex flex-wrap items-center gap-1.5">
                                                    <Badge variant="outline">
                                                        {
                                                            SERVICE_ORDER_ITEM_TYPE_LABELS[
                                                                item.item_type
                                                            ]
                                                        }
                                                    </Badge>
                                                    {item.maintenance_kit_code && (
                                                        <Badge variant="secondary">
                                                            Kit{' '}
                                                            {
                                                                item.maintenance_kit_code
                                                            }
                                                        </Badge>
                                                    )}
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
                                                <div className="mt-0.5 flex flex-wrap gap-x-3 text-[11px] text-muted-foreground">
                                                    {item.product_sku && (
                                                        <span className="font-mono">
                                                            SKU:{' '}
                                                            {item.product_sku}
                                                        </span>
                                                    )}
                                                    {item.service_code && (
                                                        <span className="font-mono">
                                                            Cód.:{' '}
                                                            {item.service_code}
                                                        </span>
                                                    )}
                                                    {item.employee_name && (
                                                        <span className="inline-flex items-center gap-1 font-medium text-foreground">
                                                            <Wrench className="size-3" />
                                                            {item.employee_name}
                                                        </span>
                                                    )}
                                                    {item.notes && (
                                                        <span>
                                                            {item.notes}
                                                        </span>
                                                    )}
                                                </div>
                                            </td>

                                            <td className="px-3 py-2.5">
                                                <div className="flex flex-col items-start gap-1">
                                                    <Badge
                                                        variant={approvalBadgeVariant(
                                                            item.approval_status,
                                                        )}
                                                    >
                                                        {
                                                            SERVICE_ORDER_ITEM_APPROVAL_LABELS[
                                                                item
                                                                    .approval_status
                                                            ]
                                                        }
                                                    </Badge>
                                                    {item.item_type ===
                                                        'part_stock' && (
                                                        <span className="text-[11px] text-muted-foreground">
                                                            {item.stock_reservation_id !==
                                                            null
                                                                ? item.reservation_status ===
                                                                  'committed'
                                                                    ? 'Kardex descontado'
                                                                    : 'Stock reservado'
                                                                : 'Sin reserva'}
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

                                            <td className="px-3 py-2.5 text-right font-mono whitespace-nowrap">
                                                <p>
                                                    {formatMoney(
                                                        item.unit_price,
                                                        currency,
                                                    )}
                                                </p>
                                                {Number(item.discount_percent) >
                                                    0 && (
                                                    <p className="text-[11px] text-amber-700">
                                                        -
                                                        {formatQuantity(
                                                            item.discount_percent,
                                                        )}
                                                        % (
                                                        {formatMoney(
                                                            item.discount_amount,
                                                            currency,
                                                        )}
                                                        )
                                                    </p>
                                                )}
                                            </td>

                                            <td className="px-3 py-2.5 text-right font-mono font-semibold whitespace-nowrap">
                                                {formatMoney(
                                                    item.client_amount,
                                                    currency,
                                                )}
                                                {item.item_type ===
                                                    'client_supplied' && (
                                                    <p className="text-[10px] font-normal text-muted-foreground">
                                                        Traído por cliente
                                                    </p>
                                                )}
                                                {item.is_warranty_covered && (
                                                    <p className="text-[10px] font-normal text-muted-foreground line-through">
                                                        {formatMoney(
                                                            item.line_total,
                                                            currency,
                                                        )}
                                                    </p>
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

                                            {canUpdate && (
                                                <td className="px-3 py-2.5 text-right whitespace-nowrap">
                                                    <div className="inline-flex items-center gap-1">
                                                        {item.approval_status !==
                                                            'approved' && (
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                variant="outline"
                                                                className="h-7 px-2 text-[11px]"
                                                                disabled={
                                                                    busyItemId ===
                                                                    item.id
                                                                }
                                                                onClick={() =>
                                                                    handleApprovalChange(
                                                                        item,
                                                                        'approved',
                                                                    )
                                                                }
                                                            >
                                                                <CheckCircle2 className="size-3.5 text-emerald-600" />
                                                                Aprobar
                                                            </Button>
                                                        )}
                                                        {item.approval_status ===
                                                            'pending_approval' && (
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                variant="ghost"
                                                                className="h-7 px-2 text-[11px]"
                                                                disabled={
                                                                    busyItemId ===
                                                                    item.id
                                                                }
                                                                onClick={() =>
                                                                    handleApprovalChange(
                                                                        item,
                                                                        'rejected',
                                                                    )
                                                                }
                                                            >
                                                                <XCircle className="size-3.5 text-destructive" />
                                                                Rechazar
                                                            </Button>
                                                        )}
                                                        <Button
                                                            type="button"
                                                            size="icon"
                                                            variant="ghost"
                                                            className="size-7"
                                                            disabled={
                                                                busyItemId ===
                                                                item.id
                                                            }
                                                            aria-label={`Editar ítem ${item.description}`}
                                                            onClick={() =>
                                                                openEditItemDialog(
                                                                    item,
                                                                )
                                                            }
                                                        >
                                                            <Pencil className="size-3.5" />
                                                        </Button>
                                                        <Button
                                                            type="button"
                                                            size="icon"
                                                            variant="ghost"
                                                            className="size-7"
                                                            disabled={
                                                                busyItemId ===
                                                                item.id
                                                            }
                                                            aria-label={`Eliminar ítem ${item.description}`}
                                                            onClick={() =>
                                                                handleRemoveItem(
                                                                    item,
                                                                )
                                                            }
                                                        >
                                                            <Trash2 className="size-3.5 text-destructive" />
                                                        </Button>
                                                    </div>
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

            {/* Add / Edit Item Dialog */}
            <Dialog open={itemDialogOpen} onOpenChange={setItemDialogOpen}>
                <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-xl">
                    <DialogHeader>
                        <DialogTitle>
                            {editingItem
                                ? 'Editar ítem de orden'
                                : 'Agregar ítem a la orden'}
                        </DialogTitle>
                        <DialogDescription>
                            Tope máximo de descuento autorizado para tu rol:{' '}
                            <strong className="font-mono">
                                {maxDiscountPercent}%
                            </strong>
                            .
                        </DialogDescription>
                    </DialogHeader>

                    <form
                        onSubmit={handleItemSubmit}
                        className="space-y-4"
                        noValidate
                    >
                        <div className="grid gap-3 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label htmlFor="item_type_select">
                                    Tipo de ítem *
                                </Label>
                                <Select
                                    disabled={editingItem !== null}
                                    value={itemForm.data.item_type}
                                    onValueChange={(value) => {
                                        const nextType =
                                            value as ServiceOrderItemTypeCode;
                                        itemForm.setData({
                                            ...itemForm.data,
                                            item_type: nextType,
                                            product_id: '',
                                            service_id: '',
                                            sunat_unit_code:
                                                nextType === 'labor'
                                                    ? 'ZZ'
                                                    : 'NIU',
                                            unit_price:
                                                nextType === 'client_supplied'
                                                    ? '0'
                                                    : '',
                                            discount_percent: '0',
                                        });
                                    }}
                                >
                                    <SelectTrigger id="item_type_select">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {ITEM_TYPES.map((type) => (
                                            <SelectItem key={type} value={type}>
                                                {
                                                    SERVICE_ORDER_ITEM_TYPE_LABELS[
                                                        type
                                                    ]
                                                }
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>

                            {!editingItem && (
                                <div className="space-y-1.5">
                                    <Label htmlFor="item_approval_select">
                                        Estado de aprobación
                                    </Label>
                                    <Select
                                        value={itemForm.data.approval_status}
                                        onValueChange={(value) =>
                                            itemForm.setData(
                                                'approval_status',
                                                value as ServiceOrderItemApprovalStatusCode,
                                            )
                                        }
                                    >
                                        <SelectTrigger id="item_approval_select">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="approved">
                                                Aprobado (reserva stock si orden
                                                activa)
                                            </SelectItem>
                                            <SelectItem value="pending_approval">
                                                Pendiente de aprobación (sin
                                                reserva)
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                </div>
                            )}
                        </div>

                        {itemForm.data.item_type === 'part_stock' && (
                            <div className="space-y-1.5">
                                <Label htmlFor="item_product_select">
                                    Repuesto de almacén *
                                </Label>
                                <Select
                                    disabled={editingItem !== null}
                                    value={itemForm.data.product_id}
                                    onValueChange={(value) => {
                                        const prod = productsById.get(value);
                                        itemForm.setData({
                                            ...itemForm.data,
                                            product_id: value,
                                            description: prod ? prod.name : '',
                                            unit_price: prod
                                                ? prod.effective_price
                                                : '',
                                        });
                                    }}
                                >
                                    <SelectTrigger id="item_product_select">
                                        <SelectValue placeholder="Seleccionar repuesto..." />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {catalogProducts.map((p) => (
                                            <SelectItem
                                                key={p.id}
                                                value={String(p.id)}
                                            >
                                                {p.sku} — {p.name} · Disp.:{' '}
                                                {formatQuantity(
                                                    p.available_stock,
                                                )}{' '}
                                                ·{' '}
                                                {formatMoney(
                                                    p.effective_price,
                                                    currency,
                                                )}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError
                                    message={itemForm.errors.product_id}
                                />
                                {selectedProduct && (
                                    <p className="text-xs text-muted-foreground">
                                        Disponible en esta sucursal:{' '}
                                        <span className="font-mono font-semibold text-foreground">
                                            {formatQuantity(
                                                selectedProduct.available_stock,
                                            )}{' '}
                                            {selectedProduct.sunat_unit_code}
                                        </span>{' '}
                                        (físico:{' '}
                                        {formatQuantity(
                                            selectedProduct.physical_stock,
                                        )}
                                        ).
                                    </p>
                                )}
                            </div>
                        )}

                        {itemForm.data.item_type === 'labor' && (
                            <div className="grid gap-3 sm:grid-cols-2">
                                <div className="space-y-1.5">
                                    <Label htmlFor="item_service_select">
                                        Servicio del catálogo (opcional)
                                    </Label>
                                    <Select
                                        disabled={editingItem !== null}
                                        value={itemForm.data.service_id}
                                        onValueChange={(value) => {
                                            const svc = servicesById.get(value);
                                            itemForm.setData({
                                                ...itemForm.data,
                                                service_id:
                                                    value === 'custom'
                                                        ? ''
                                                        : value,
                                                description: svc
                                                    ? svc.name
                                                    : itemForm.data.description,
                                                unit_price: svc
                                                    ? svc.effective_price
                                                    : itemForm.data.unit_price,
                                            });
                                        }}
                                    >
                                        <SelectTrigger id="item_service_select">
                                            <SelectValue placeholder="Servicio estándar o libre..." />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="custom">
                                                Mano de obra personalizada
                                            </SelectItem>
                                            {catalogServices.map((s) => (
                                                <SelectItem
                                                    key={s.id}
                                                    value={String(s.id)}
                                                >
                                                    {s.code} — {s.name} (
                                                    {formatMoney(
                                                        s.effective_price,
                                                        currency,
                                                    )}
                                                    )
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="item_mechanic_select">
                                        Mecánico asignado a este ítem
                                    </Label>
                                    <Select
                                        value={itemForm.data.employee_id}
                                        onValueChange={(value) =>
                                            itemForm.setData(
                                                'employee_id',
                                                value,
                                            )
                                        }
                                    >
                                        <SelectTrigger id="item_mechanic_select">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="none">
                                                Sin mecánico específico
                                            </SelectItem>
                                            {mechanics.map((m) => (
                                                <SelectItem
                                                    key={m.id}
                                                    value={String(m.id)}
                                                >
                                                    {m.full_name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError
                                        message={itemForm.errors.employee_id}
                                    />
                                </div>
                            </div>
                        )}

                        <div className="space-y-1.5">
                            <Label htmlFor="item_description">
                                Descripción{' '}
                                {itemForm.data.item_type === 'part_external' ||
                                itemForm.data.item_type === 'client_supplied'
                                    ? '*'
                                    : '(opcional, usa nombre del catálogo)'}
                            </Label>
                            <Input
                                id="item_description"
                                value={itemForm.data.description}
                                onChange={(e) =>
                                    itemForm.setData(
                                        'description',
                                        e.target.value,
                                    )
                                }
                                placeholder={
                                    itemForm.data.item_type ===
                                    'client_supplied'
                                        ? 'Ej.: Aceite 20W50 traído por el propietario'
                                        : 'Descripción del repuesto o trabajo...'
                                }
                                aria-invalid={Boolean(
                                    itemForm.errors.description,
                                )}
                            />
                            <InputError message={itemForm.errors.description} />
                        </div>

                        {itemForm.data.item_type === 'part_external' && (
                            <div className="grid gap-3 sm:grid-cols-2">
                                <div className="space-y-1.5">
                                    <Label htmlFor="item_sunat_unit">
                                        Unidad SUNAT
                                    </Label>
                                    <Select
                                        value={itemForm.data.sunat_unit_code}
                                        onValueChange={(v) =>
                                            itemForm.setData(
                                                'sunat_unit_code',
                                                v as SunatUnitCodeValue,
                                            )
                                        }
                                    >
                                        <SelectTrigger id="item_sunat_unit">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {SUNAT_UNITS.map((u) => (
                                                <SelectItem key={u} value={u}>
                                                    {SUNAT_UNIT_LABELS[u]}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="item_tax_affectation">
                                        Afectación IGV
                                    </Label>
                                    <Select
                                        value={itemForm.data.tax_affectation}
                                        onValueChange={(v) =>
                                            itemForm.setData(
                                                'tax_affectation',
                                                v as TaxAffectationCode,
                                            )
                                        }
                                    >
                                        <SelectTrigger id="item_tax_affectation">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {TAX_AFFECTATIONS.map((t) => (
                                                <SelectItem key={t} value={t}>
                                                    {TAX_AFFECTATION_LABELS[t]}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>
                            </div>
                        )}

                        <div className="grid gap-3 sm:grid-cols-3">
                            <div className="space-y-1.5">
                                <Label htmlFor="item_quantity">
                                    Cantidad *
                                </Label>
                                <Input
                                    id="item_quantity"
                                    type="number"
                                    step="any"
                                    min="0.0001"
                                    className="font-mono"
                                    value={itemForm.data.quantity}
                                    onChange={(e) =>
                                        itemForm.setData(
                                            'quantity',
                                            e.target.value,
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        itemForm.errors.quantity,
                                    )}
                                />
                                <InputError
                                    message={itemForm.errors.quantity}
                                />
                            </div>

                            {itemForm.data.item_type !== 'client_supplied' && (
                                <>
                                    <div className="space-y-1.5">
                                        <Label htmlFor="item_unit_price">
                                            Precio unitario ({currency})
                                        </Label>
                                        <Input
                                            id="item_unit_price"
                                            type="number"
                                            step="0.01"
                                            min="0"
                                            className="font-mono"
                                            value={itemForm.data.unit_price}
                                            onChange={(e) =>
                                                itemForm.setData(
                                                    'unit_price',
                                                    e.target.value,
                                                )
                                            }
                                            placeholder={effectivePreviewPrice}
                                            aria-invalid={Boolean(
                                                itemForm.errors.unit_price,
                                            )}
                                        />
                                        <InputError
                                            message={itemForm.errors.unit_price}
                                        />
                                    </div>

                                    <div className="space-y-1.5">
                                        <Label htmlFor="item_discount_percent">
                                            Descuento (%) · Tope{' '}
                                            {maxDiscountPercent}%
                                        </Label>
                                        <Input
                                            id="item_discount_percent"
                                            type="number"
                                            step="0.01"
                                            min="0"
                                            max="100"
                                            className="font-mono"
                                            value={
                                                itemForm.data.discount_percent
                                            }
                                            onChange={(e) =>
                                                itemForm.setData(
                                                    'discount_percent',
                                                    e.target.value,
                                                )
                                            }
                                            aria-invalid={Boolean(
                                                itemForm.errors
                                                    .discount_percent,
                                            )}
                                        />
                                        <InputError
                                            message={
                                                itemForm.errors.discount_percent
                                            }
                                        />
                                    </div>
                                </>
                            )}
                        </div>

                        {canViewCosts &&
                            (itemForm.data.item_type === 'part_external' ||
                                itemForm.data.item_type === 'labor') && (
                                <div className="space-y-1.5">
                                    <Label htmlFor="item_internal_cost_unit">
                                        Costo interno unitario ({currency}) —
                                        solo gestión interna
                                    </Label>
                                    <Input
                                        id="item_internal_cost_unit"
                                        type="number"
                                        step="0.01"
                                        min="0"
                                        className="font-mono"
                                        value={itemForm.data.internal_cost_unit}
                                        onChange={(e) =>
                                            itemForm.setData(
                                                'internal_cost_unit',
                                                e.target.value,
                                            )
                                        }
                                        placeholder="0.00"
                                    />
                                    <InputError
                                        message={
                                            itemForm.errors.internal_cost_unit
                                        }
                                    />
                                </div>
                            )}

                        {itemForm.data.item_type !== 'client_supplied' && (
                            <div className="flex items-center justify-between rounded-lg border px-3 py-2">
                                <div>
                                    <Label htmlFor="item_warranty_switch">
                                        Cubierto por garantía / seguro
                                    </Label>
                                    <p className="text-xs text-muted-foreground">
                                        Separa el importe al cliente en{' '}
                                        {formatMoney('0.00', currency)} y
                                        registra el costo interno y salida
                                        Kardex por garantía.
                                    </p>
                                </div>
                                <Switch
                                    id="item_warranty_switch"
                                    checked={
                                        itemForm.data.is_warranty_covered ||
                                        isWarrantyOrder
                                    }
                                    disabled={isWarrantyOrder}
                                    onCheckedChange={(checked) =>
                                        itemForm.setData(
                                            'is_warranty_covered',
                                            checked,
                                        )
                                    }
                                />
                            </div>
                        )}

                        <div className="space-y-1.5">
                            <Label htmlFor="item_notes">Notas del ítem</Label>
                            <Textarea
                                id="item_notes"
                                rows={2}
                                value={itemForm.data.notes}
                                onChange={(e) =>
                                    itemForm.setData('notes', e.target.value)
                                }
                                placeholder="Observaciones técnicas o de aprobación..."
                            />
                        </div>

                        <div className="grid grid-cols-3 gap-2 rounded-lg border bg-muted/30 p-3 text-xs">
                            <div>
                                <p className="text-muted-foreground">
                                    Subtotal bruto
                                </p>
                                <p className="font-mono font-medium">
                                    {formatMoney(linePreview.gross, currency)}
                                </p>
                            </div>
                            <div>
                                <p className="text-muted-foreground">
                                    Descuento
                                </p>
                                <p className="font-mono font-medium">
                                    -
                                    {formatMoney(
                                        linePreview.discountAmount,
                                        currency,
                                    )}
                                </p>
                            </div>
                            <div>
                                <p className="text-muted-foreground">
                                    Cobro al cliente
                                </p>
                                <p className="font-mono font-bold text-primary">
                                    {formatMoney(
                                        linePreview.clientAmount,
                                        currency,
                                    )}
                                </p>
                            </div>
                        </div>

                        <DialogFooter>
                            <DialogClose asChild>
                                <Button type="button" variant="outline">
                                    Cancelar
                                </Button>
                            </DialogClose>
                            <Button
                                type="submit"
                                disabled={itemForm.processing}
                            >
                                {itemForm.processing
                                    ? 'Guardando...'
                                    : editingItem
                                      ? 'Actualizar ítem'
                                      : 'Agregar ítem'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Settlement Dialog */}
            <Dialog open={settleDialogOpen} onOpenChange={setSettleDialogOpen}>
                <DialogContent className="sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <FileCheck2 className="size-5 text-primary" />
                            Liquidar orden {order.order_code}
                        </DialogTitle>
                        <DialogDescription>
                            En una sola transacción atómica se ejecutará la
                            salida definitiva de Kardex (con snapshot de costo
                            promedio), se avanzará la orden a{' '}
                            <strong>Entregado</strong> y se emitirá el
                            comprobante inmutable.
                        </DialogDescription>
                    </DialogHeader>

                    <form
                        onSubmit={handleSettleSubmit}
                        className="space-y-4"
                        noValidate
                    >
                        <div className="space-y-2">
                            <Label>Tipo de comprobante a emitir</Label>
                            <div className="space-y-2">
                                <label className="flex cursor-pointer items-center justify-between rounded-lg border p-3 has-[:checked]:border-primary has-[:checked]:bg-primary/5">
                                    <div className="flex items-center gap-2.5">
                                        <input
                                            type="radio"
                                            name="document_type"
                                            value="internal_sale_note"
                                            checked={
                                                settleForm.data
                                                    .document_type ===
                                                'internal_sale_note'
                                            }
                                            onChange={() =>
                                                settleForm.setData(
                                                    'document_type',
                                                    'internal_sale_note',
                                                )
                                            }
                                            className="accent-primary"
                                        />
                                        <div>
                                            <p className="text-sm font-semibold">
                                                Nota de venta interna (NV01-...)
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                Control interno · Estado
                                                electrónico: No aplica · PDF A4
                                                y 80 mm
                                            </p>
                                        </div>
                                    </div>
                                    <Badge variant="secondary">Interno</Badge>
                                </label>

                                <label className="flex cursor-pointer items-center justify-between rounded-lg border p-3 has-[:checked]:border-primary has-[:checked]:bg-primary/5">
                                    <div className="flex items-center gap-2.5">
                                        <input
                                            type="radio"
                                            name="document_type"
                                            value="boleta"
                                            checked={
                                                settleForm.data
                                                    .document_type === 'boleta'
                                            }
                                            onChange={() =>
                                                settleForm.setData(
                                                    'document_type',
                                                    'boleta',
                                                )
                                            }
                                            className="accent-primary"
                                        />
                                        <div>
                                            <p className="text-sm font-semibold">
                                                Boleta de venta electrónica
                                                SUNAT (B001-...)
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                Envío asíncrono SUNAT / PSE ·
                                                Mayores a S/ 700.00 exigen
                                                nombres completos y doc. SUNAT
                                            </p>
                                        </div>
                                    </div>
                                    <Badge variant="success">SUNAT</Badge>
                                </label>

                                <label
                                    className={`flex items-center justify-between rounded-lg border p-3 ${
                                        taxContext.tax_regime === 'NRUS'
                                            ? 'cursor-not-allowed bg-muted/40 opacity-60'
                                            : 'cursor-pointer has-[:checked]:border-primary has-[:checked]:bg-primary/5'
                                    }`}
                                >
                                    <div className="flex items-center gap-2.5">
                                        <input
                                            type="radio"
                                            name="document_type"
                                            value="factura"
                                            disabled={
                                                taxContext.tax_regime === 'NRUS'
                                            }
                                            checked={
                                                settleForm.data
                                                    .document_type === 'factura'
                                            }
                                            onChange={() =>
                                                settleForm.setData(
                                                    'document_type',
                                                    'factura',
                                                )
                                            }
                                            className="accent-primary"
                                        />
                                        <div>
                                            <p className="text-sm font-semibold">
                                                Factura electrónica SUNAT
                                                (F001-...)
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                Exige cliente con RUC válido y
                                                razón social (bloqueada en NRUS)
                                            </p>
                                        </div>
                                    </div>
                                    <Badge
                                        variant={
                                            taxContext.tax_regime === 'NRUS'
                                                ? 'destructive'
                                                : 'success'
                                        }
                                    >
                                        {taxContext.tax_regime === 'NRUS'
                                            ? 'Bloqueada NRUS'
                                            : 'SUNAT'}
                                    </Badge>
                                </label>
                            </div>
                            <InputError
                                message={settleForm.errors.document_type}
                            />
                            <InputError
                                message={
                                    (
                                        settleForm.errors as Record<
                                            string,
                                            string | undefined
                                        >
                                    ).items ??
                                    (
                                        settleForm.errors as Record<
                                            string,
                                            string | undefined
                                        >
                                    ).service_order
                                }
                            />
                        </div>

                        <div className="space-y-3 rounded-lg border p-3">
                            <div className="grid gap-3 sm:grid-cols-2">
                                <div className="space-y-1.5">
                                    <Label htmlFor="settle_payment_condition">
                                        Condición de pago
                                    </Label>
                                    <Select
                                        value={
                                            settleForm.data.payment_condition
                                        }
                                        onValueChange={(value) =>
                                            settleForm.setData(
                                                'payment_condition',
                                                value as PaymentConditionCode,
                                            )
                                        }
                                    >
                                        <SelectTrigger id="settle_payment_condition">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="cash">
                                                {PAYMENT_CONDITION_LABELS.cash}
                                            </SelectItem>
                                            <SelectItem value="credit">
                                                {
                                                    PAYMENT_CONDITION_LABELS.credit
                                                }
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                    <InputError
                                        message={
                                            settleForm.errors.payment_condition
                                        }
                                    />
                                </div>

                                {settleForm.data.payment_condition ===
                                    'credit' && (
                                    <div className="space-y-1.5">
                                        <Label htmlFor="settle_payment_term">
                                            Plazo de crédito
                                        </Label>
                                        <Select
                                            value={
                                                settleForm.data.payment_term_id
                                            }
                                            onValueChange={(value) =>
                                                settleForm.setData(
                                                    'payment_term_id',
                                                    value,
                                                )
                                            }
                                        >
                                            <SelectTrigger id="settle_payment_term">
                                                <SelectValue placeholder="Seleccionar plazo..." />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {creditTerms.map((term) => (
                                                    <SelectItem
                                                        key={term.id}
                                                        value={String(term.id)}
                                                    >
                                                        {term.name} ({term.days}{' '}
                                                        días)
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                        <InputError
                                            message={
                                                settleForm.errors
                                                    .payment_term_id
                                            }
                                        />
                                    </div>
                                )}
                            </div>

                            {settleForm.data.payment_condition === 'credit' && (
                                <div className="space-y-1.5">
                                    <Label htmlFor="settle_due_date">
                                        Fecha de vencimiento personalizada
                                        (opcional)
                                    </Label>
                                    <Input
                                        id="settle_due_date"
                                        type="date"
                                        value={settleForm.data.due_date}
                                        onChange={(e) =>
                                            settleForm.setData(
                                                'due_date',
                                                e.target.value,
                                            )
                                        }
                                    />
                                    <InputError
                                        message={settleForm.errors.due_date}
                                    />
                                </div>
                            )}
                        </div>

                        {Number(order.active_advances_total) > 0 && (
                            <Alert>
                                <Wallet />
                                <AlertDescription className="text-xs">
                                    Esta orden registra adelantos vigentes por{' '}
                                    <strong className="font-mono">
                                        {formatMoney(
                                            order.active_advances_total,
                                            currency,
                                        )}
                                    </strong>
                                    . Al confirmar la liquidación, se imputarán
                                    automáticamente al comprobante emitido sin
                                    modificar su registro original.
                                </AlertDescription>
                            </Alert>
                        )}

                        <div className="space-y-1.5 rounded-lg border bg-muted/30 p-3 text-xs">
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">
                                    Régimen tributario vigente
                                </span>
                                <span className="font-medium">
                                    {TAX_REGIME_LABELS[taxContext.tax_regime]}
                                </span>
                            </div>
                            {taxContext.discriminates_igv && (
                                <>
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">
                                            Op. gravada estimada
                                        </span>
                                        <span className="font-mono">
                                            {formatMoney(
                                                settlementTaxPreview.base,
                                                currency,
                                            )}
                                        </span>
                                    </div>
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">
                                            IGV ({taxContext.default_igv_rate}%)
                                        </span>
                                        <span className="font-mono">
                                            {formatMoney(
                                                settlementTaxPreview.tax,
                                                currency,
                                            )}
                                        </span>
                                    </div>
                                </>
                            )}
                            <div className="flex justify-between border-t pt-1.5 text-sm font-bold">
                                <span>Total del comprobante</span>
                                <span className="font-mono text-primary">
                                    {formatMoney(
                                        order.items_summary
                                            .approved_client_total,
                                        currency,
                                    )}
                                </span>
                            </div>
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="settle_notes">
                                Observaciones de liquidación (opcional)
                            </Label>
                            <Textarea
                                id="settle_notes"
                                rows={2}
                                value={settleForm.data.notes}
                                onChange={(e) =>
                                    settleForm.setData('notes', e.target.value)
                                }
                                placeholder="Referencia de entrega, garantía otorgada o indicaciones para el cliente..."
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
                                disabled={settleForm.processing}
                            >
                                {settleForm.processing
                                    ? 'Liquidando...'
                                    : 'Confirmar liquidación'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Record Advance Payment Dialog */}
            <Dialog
                open={advanceDialogOpen}
                onOpenChange={setAdvanceDialogOpen}
            >
                <DialogContent className="sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <Banknote className="size-5 text-primary" />
                            Registrar adelanto — {order.order_code}
                        </DialogTitle>
                        <DialogDescription>
                            El adelanto queda vinculado a esta orden y se
                            imputará automáticamente al comprobante cuando se
                            liquide.
                        </DialogDescription>
                    </DialogHeader>

                    <form
                        onSubmit={handleAdvanceSubmit}
                        className="space-y-4"
                        noValidate
                    >
                        <div className="grid gap-3 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label htmlFor="advance_method">
                                    Método de pago *
                                </Label>
                                <Select
                                    value={advanceForm.data.payment_method}
                                    onValueChange={(value) => {
                                        const method =
                                            value as PaymentMethodCode;
                                        advanceForm.setData({
                                            ...advanceForm.data,
                                            payment_method: method,
                                            bank_id: '',
                                            yape_account_id: '',
                                        });
                                    }}
                                >
                                    <SelectTrigger id="advance_method">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {PAYMENT_METHODS.map((method) => (
                                            <SelectItem
                                                key={method}
                                                value={method}
                                            >
                                                {PAYMENT_METHOD_LABELS[method]}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError
                                    message={advanceForm.errors.payment_method}
                                />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="advance_amount">
                                    Monto ({currency}) *
                                </Label>
                                <Input
                                    id="advance_amount"
                                    type="number"
                                    step="0.01"
                                    min="0.01"
                                    className="font-mono"
                                    placeholder="0.00"
                                    value={advanceForm.data.amount}
                                    onChange={(e) =>
                                        advanceForm.setData(
                                            'amount',
                                            e.target.value,
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        advanceForm.errors.amount,
                                    )}
                                />
                                <InputError
                                    message={advanceForm.errors.amount}
                                />
                            </div>
                        </div>

                        {(advanceForm.data.payment_method === 'yape' ||
                            advanceForm.data.payment_method === 'plin') && (
                            <div className="space-y-1.5">
                                <Label htmlFor="advance_yape_account">
                                    Cuenta destino Yape / Plin *
                                </Label>
                                <Select
                                    value={advanceForm.data.yape_account_id}
                                    onValueChange={(value) =>
                                        advanceForm.setData(
                                            'yape_account_id',
                                            value,
                                        )
                                    }
                                >
                                    <SelectTrigger id="advance_yape_account">
                                        <SelectValue placeholder="Seleccionar cuenta..." />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {filteredYapeAccounts.map((account) => (
                                            <SelectItem
                                                key={account.id}
                                                value={String(account.id)}
                                            >
                                                {account.alias} (
                                                {account.phone_number})
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError
                                    message={advanceForm.errors.yape_account_id}
                                />
                            </div>
                        )}

                        {(advanceForm.data.payment_method === 'bank_transfer' ||
                            advanceForm.data.payment_method === 'card') && (
                            <div className="space-y-1.5">
                                <Label htmlFor="advance_bank">
                                    Cuenta bancaria destino
                                    {advanceForm.data.payment_method ===
                                    'bank_transfer'
                                        ? ' *'
                                        : ' (opcional)'}
                                </Label>
                                <Select
                                    value={advanceForm.data.bank_id}
                                    onValueChange={(value) =>
                                        advanceForm.setData('bank_id', value)
                                    }
                                >
                                    <SelectTrigger id="advance_bank">
                                        <SelectValue placeholder="Seleccionar banco..." />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {banks.map((bank) => (
                                            <SelectItem
                                                key={bank.id}
                                                value={String(bank.id)}
                                            >
                                                {bank.code} — {bank.short_name}{' '}
                                                ({bank.currency_code})
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError
                                    message={advanceForm.errors.bank_id}
                                />
                            </div>
                        )}

                        <div className="space-y-1.5">
                            <Label htmlFor="advance_reference">
                                N.° de operación / referencia (opcional)
                            </Label>
                            <Input
                                id="advance_reference"
                                className="font-mono"
                                maxLength={80}
                                value={advanceForm.data.reference_number}
                                onChange={(e) =>
                                    advanceForm.setData(
                                        'reference_number',
                                        e.target.value,
                                    )
                                }
                                placeholder="Ej.: OP-482910"
                            />
                            <InputError
                                message={advanceForm.errors.reference_number}
                            />
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="advance_notes">
                                Observaciones (opcional)
                            </Label>
                            <Textarea
                                id="advance_notes"
                                rows={2}
                                value={advanceForm.data.notes}
                                onChange={(e) =>
                                    advanceForm.setData('notes', e.target.value)
                                }
                                placeholder="Adelanto para compra de repuestos o inicio de reparación..."
                            />
                            <InputError message={advanceForm.errors.notes} />
                        </div>

                        <DialogFooter>
                            <DialogClose asChild>
                                <Button type="button" variant="outline">
                                    Cancelar
                                </Button>
                            </DialogClose>
                            <Button
                                type="submit"
                                disabled={advanceForm.processing}
                            >
                                {advanceForm.processing
                                    ? 'Registrando...'
                                    : 'Guardar adelanto'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </div>
    );
}
