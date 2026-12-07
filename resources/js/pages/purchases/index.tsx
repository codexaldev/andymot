import { Link, router, useForm, useHttp, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    Eye,
    FilterX,
    History,
    Loader2,
    Plus,
    RotateCcw,
    Search,
    ShoppingCart,
    Trash2,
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
import { AppLayout } from '@/layouts/app-layout';
import {
    addTotals,
    formatMoney,
    multiplyPreview,
    roundTotal,
} from '@/lib/decimal';
import {
    CURRENCY_SYMBOLS,
    PAYMENT_CONDITION_LABELS,
    PURCHASE_DOCUMENT_TYPE_LABELS,
    TAX_AFFECTATION_LABELS,
    TAX_REGIME_LABELS,
} from '@/lib/labels';
import {
    index as purchasesIndex,
    priceHistory as purchasesPriceHistory,
    returnItem as purchasesReturnItem,
    store as purchasesStore,
} from '@/routes/purchases';
import type {
    CurrencyCodeValue,
    InventoryProductOption,
    PaginatedResponse,
    PaymentConditionCode,
    PurchaseDocumentTypeCode,
    PurchaseItemDetail,
    PurchaseItemRecord,
    PurchasePriceHistoryResponse,
    SharedPageProps,
    SupplierOption,
    TaxAffectationCode,
    TaxRegimeCode,
} from '@/types';

type PurchasesPageProps = {
    purchases: PaginatedResponse<PurchaseItemRecord>;
    suppliers: SupplierOption[];
    products: InventoryProductOption[];
    canCreate: boolean;
    taxRegime: TaxRegimeCode;
    discriminatesIgv: boolean;
    taxCreditPenTotal: string | null;
    filters: {
        supplier_id: string;
        document_type: string;
        payment_condition: string;
        date_from: string;
        date_to: string;
        search: string;
    };
};

type DraftPurchaseLine = {
    product_id: string;
    quantity: string;
    unit_cost: string;
    tax_affectation: TaxAffectationCode;
};

const DOC_TYPES: PurchaseDocumentTypeCode[] = [
    'factura',
    'boleta',
    'internal_receipt',
    'credit_note',
    'debit_note',
];

const PAYMENT_CONDITIONS: PaymentConditionCode[] = ['cash', 'credit'];

export default function PurchasesIndex({
    purchases,
    suppliers,
    products,
    canCreate,
    taxRegime,
    discriminatesIgv,
    taxCreditPenTotal,
    filters,
}: PurchasesPageProps) {
    const { auth, company, branchContext } = usePage<SharedPageProps>().props;
    const [search, setSearch] = useState(filters.search);
    const [supplierFilter, setSupplierFilter] = useState(
        filters.supplier_id || 'all',
    );
    const [docTypeFilter, setDocTypeFilter] = useState(
        filters.document_type || 'all',
    );
    const [conditionFilter, setConditionFilter] = useState(
        filters.payment_condition || 'all',
    );

    const [createOpen, setCreateOpen] = useState(false);
    const [viewingPurchase, setViewingPurchase] =
        useState<PurchaseItemRecord | null>(null);
    const [returningContext, setReturningContext] = useState<{
        purchase: PurchaseItemRecord;
        item: PurchaseItemDetail;
    } | null>(null);
    const [historyDialogOpen, setHistoryDialogOpen] = useState(false);
    const [historyData, setHistoryData] =
        useState<PurchasePriceHistoryResponse | null>(null);

    const today = new Date().toISOString().slice(0, 10);

    const form = useForm<{
        supplier_id: string;
        document_type: PurchaseDocumentTypeCode;
        document_series: string;
        document_number: string;
        currency_code: CurrencyCodeValue;
        exchange_rate: string;
        issued_at: string;
        payment_condition: PaymentConditionCode;
        due_date: string;
        is_tax_credit_eligible: boolean;
        notes: string;
        items: DraftPurchaseLine[];
    }>({
        supplier_id: '',
        document_type: 'factura',
        document_series: 'F001',
        document_number: '',
        currency_code: 'PEN',
        exchange_rate: '1.0000',
        issued_at: today,
        payment_condition: 'cash',
        due_date: '',
        is_tax_credit_eligible: discriminatesIgv,
        notes: '',
        items: [
            {
                product_id: '',
                quantity: '1',
                unit_cost: '0.00',
                tax_affectation: 'taxed',
            },
        ],
    });

    const returnForm = useForm({
        purchase_item_id: 0,
        quantity: '1',
        return_date: today,
        reason: '',
    });

    const historyHttp = useHttp<
        Record<string, never>,
        PurchasePriceHistoryResponse
    >({});

    const supportsCredit =
        discriminatesIgv &&
        (form.data.document_type === 'factura' ||
            form.data.document_type === 'debit_note');

    const previewTotals = useMemo(() => {
        let subtotal = '0.00';
        let tax = '0.00';

        for (const item of form.data.items) {
            const lineSub = multiplyPreview(
                item.quantity || '0',
                item.unit_cost || '0',
                2,
            );
            subtotal = addTotals(subtotal, lineSub);

            if (
                supportsCredit &&
                form.data.is_tax_credit_eligible &&
                item.tax_affectation === 'taxed'
            ) {
                const lineTax = multiplyPreview(lineSub, '0.18', 2);
                tax = addTotals(tax, lineTax);
            }
        }

        const total = addTotals(subtotal, tax);
        const totalPen =
            form.data.currency_code === 'USD'
                ? multiplyPreview(total, form.data.exchange_rate || '1', 2)
                : total;

        return { subtotal, tax, total, totalPen };
    }, [
        form.data.items,
        form.data.is_tax_credit_eligible,
        form.data.currency_code,
        form.data.exchange_rate,
        supportsCredit,
    ]);

    function handleFilter(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        router.get(
            purchasesIndex.url(),
            {
                search: search || undefined,
                supplier_id:
                    supplierFilter !== 'all' ? supplierFilter : undefined,
                document_type:
                    docTypeFilter !== 'all' ? docTypeFilter : undefined,
                payment_condition:
                    conditionFilter !== 'all' ? conditionFilter : undefined,
            },
            { preserveState: true, replace: true },
        );
    }

    function handleResetFilters(): void {
        setSearch('');
        setSupplierFilter('all');
        setDocTypeFilter('all');
        setConditionFilter('all');
        router.get(purchasesIndex.url(), {}, { replace: true });
    }

    function addLine(): void {
        form.setData('items', [
            ...form.data.items,
            {
                product_id: '',
                quantity: '1',
                unit_cost: '0.00',
                tax_affectation: 'taxed',
            },
        ]);
    }

    function removeLine(index: number): void {
        if (form.data.items.length <= 1) {
            return;
        }
        form.setData(
            'items',
            form.data.items.filter((_, idx) => idx !== index),
        );
    }

    function updateLine(
        index: number,
        patch: Partial<DraftPurchaseLine>,
    ): void {
        const next = form.data.items.map((line, idx) =>
            idx === index ? { ...line, ...patch } : line,
        );
        form.setData('items', next);
    }

    function handleProductSelect(index: number, productId: string): void {
        const found = products.find((p) => String(p.id) === productId);
        updateLine(index, {
            product_id: productId,
            unit_cost: found?.cost_price ?? '0.00',
            tax_affectation: found?.tax_affectation ?? 'taxed',
        });
    }

    function handleCreateSubmit(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();

        form.transform((data) => ({
            ...data,
            supplier_id:
                data.supplier_id === '' ? null : Number(data.supplier_id),
            is_tax_credit_eligible:
                supportsCredit && data.is_tax_credit_eligible,
            due_date:
                data.payment_condition === 'credit' && data.due_date !== ''
                    ? data.due_date
                    : null,
            items: data.items.map((item) => ({
                ...item,
                product_id:
                    item.product_id === '' ? null : Number(item.product_id),
            })),
        }));

        form.post(purchasesStore.url(), {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                setCreateOpen(false);
            },
        });
    }

    function openReturnItem(
        purchase: PurchaseItemRecord,
        item: PurchaseItemDetail,
    ): void {
        setReturningContext({ purchase, item });
        returnForm.setData({
            purchase_item_id: item.id,
            quantity: '1',
            return_date: new Date().toISOString().slice(0, 10),
            reason: '',
        });
        returnForm.clearErrors();
    }

    function handleReturnSubmit(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();

        if (!returningContext) {
            return;
        }

        returnForm.post(purchasesReturnItem.url(returningContext.purchase.id), {
            preserveScroll: true,
            onSuccess: () => {
                setReturningContext(null);
                setViewingPurchase(null);
            },
        });
    }

    function openPriceHistory(productId: number): void {
        setHistoryData(null);
        setHistoryDialogOpen(true);

        void historyHttp
            .get(purchasesPriceHistory.url(productId), {
                onSuccess: (response) => {
                    setHistoryData(response);
                },
            })
            .catch(() => {
                // Gracefully ignored if aborted
            });
    }

    return (
        <AppLayout
            title="Compras e ingreso a almacén"
            subtitle="Registro aislado por sucursal con conversión PEN/USD, ingreso automático a Kardex, recálculo de CPP e historial de costos"
        >
            {!discriminatesIgv ? (
                <Alert variant="warning">
                    <AlertTriangle />
                    <AlertDescription>
                        El régimen tributario activo es{' '}
                        <strong>{TAX_REGIME_LABELS[taxRegime]}</strong>: las
                        compras no generan crédito fiscal IGV discriminado y el
                        costo total ingresa directamente al CPP del inventario.
                    </AlertDescription>
                </Alert>
            ) : (
                taxCreditPenTotal !== null && (
                    <Card>
                        <CardHeader className="pb-2">
                            <CardDescription>
                                IGV estimado de compras elegibles (referencial —
                                no sustituye declaración SUNAT)
                            </CardDescription>
                            <CardTitle className="font-mono text-2xl tabular-nums">
                                {formatMoney(
                                    taxCreditPenTotal,
                                    company.currency_symbol,
                                )}
                            </CardTitle>
                        </CardHeader>
                    </Card>
                )
            )}

            <Card>
                <CardHeader className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div className="space-y-1">
                        <CardTitle className="flex items-center gap-2">
                            <ShoppingCart className="size-5 text-primary" />
                            Compras registradas ({purchases.total})
                        </CardTitle>
                        <CardDescription>
                            Cada compra actualiza automáticamente las
                            existencias, el Kardex inmutable y el costo promedio
                            ponderado (CPP) de la sucursal.
                        </CardDescription>
                    </div>
                    {auth.can.create_purchases && (
                        <Button
                            type="button"
                            onClick={() => setCreateOpen(true)}
                            disabled={!canCreate}
                        >
                            <Plus className="size-4" />
                            Registrar compra
                        </Button>
                    )}
                </CardHeader>

                <CardContent className="space-y-5">
                    <search>
                        <form
                            onSubmit={handleFilter}
                            className="grid gap-3 rounded-lg border bg-muted/30 p-4 sm:grid-cols-2 lg:grid-cols-5"
                        >
                            <div className="space-y-1">
                                <Label htmlFor="pur_search">Buscar</Label>
                                <Input
                                    id="pur_search"
                                    type="search"
                                    placeholder="Serie, número o RUC/proveedor..."
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                />
                            </div>

                            <div className="space-y-1">
                                <Label htmlFor="pur_supplier_filter">
                                    Proveedor
                                </Label>
                                <Select
                                    value={supplierFilter}
                                    onValueChange={setSupplierFilter}
                                >
                                    <SelectTrigger id="pur_supplier_filter">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            Todos
                                        </SelectItem>
                                        {suppliers.map((supplier) => (
                                            <SelectItem
                                                key={supplier.id}
                                                value={String(supplier.id)}
                                            >
                                                {supplier.business_name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="space-y-1">
                                <Label htmlFor="pur_doc_filter">
                                    Comprobante
                                </Label>
                                <Select
                                    value={docTypeFilter}
                                    onValueChange={setDocTypeFilter}
                                >
                                    <SelectTrigger id="pur_doc_filter">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            Todos
                                        </SelectItem>
                                        {DOC_TYPES.map((doc) => (
                                            <SelectItem key={doc} value={doc}>
                                                {
                                                    PURCHASE_DOCUMENT_TYPE_LABELS[
                                                        doc
                                                    ]
                                                }
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="space-y-1">
                                <Label htmlFor="pur_cond_filter">
                                    Condición
                                </Label>
                                <Select
                                    value={conditionFilter}
                                    onValueChange={setConditionFilter}
                                >
                                    <SelectTrigger id="pur_cond_filter">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            Todas
                                        </SelectItem>
                                        {PAYMENT_CONDITIONS.map((cond) => (
                                            <SelectItem key={cond} value={cond}>
                                                {PAYMENT_CONDITION_LABELS[cond]}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="flex items-end gap-2">
                                <Button type="submit" size="sm">
                                    <Search className="size-4" />
                                    Filtrar
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={handleResetFilters}
                                >
                                    <FilterX className="size-4" />
                                    Limpiar
                                </Button>
                            </div>
                        </form>
                    </search>

                    <div
                        tabIndex={0}
                        role="region"
                        aria-labelledby="purchases-table-caption"
                        className="overflow-x-auto rounded-lg border"
                    >
                        <table className="w-full text-left text-sm">
                            <caption
                                id="purchases-table-caption"
                                className="sr-only"
                            >
                                Compras registradas por sucursal
                            </caption>
                            <thead className="border-b bg-muted/50 text-xs text-muted-foreground uppercase">
                                <tr>
                                    <th scope="col" className="px-4 py-3">
                                        Comprobante
                                    </th>
                                    <th scope="col" className="px-4 py-3">
                                        Proveedor
                                    </th>
                                    {branchContext?.is_global && (
                                        <th scope="col" className="px-4 py-3">
                                            Sucursal
                                        </th>
                                    )}
                                    <th scope="col" className="px-4 py-3">
                                        Fechas / Condición
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-4 py-3 text-right"
                                    >
                                        Total
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-4 py-3 text-right"
                                    >
                                        Acciones
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {purchases.data.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={
                                                5 +
                                                (branchContext?.is_global
                                                    ? 1
                                                    : 0)
                                            }
                                            className="px-4 py-8 text-center text-muted-foreground"
                                        >
                                            No hay compras registradas para los
                                            filtros aplicados.
                                        </td>
                                    </tr>
                                ) : (
                                    purchases.data.map((purchase) => (
                                        <tr key={purchase.id}>
                                            <td className="px-4 py-3 text-xs whitespace-nowrap">
                                                <p className="font-mono font-semibold">
                                                    {
                                                        purchase.full_document_number
                                                    }
                                                </p>
                                                <p className="text-muted-foreground">
                                                    {
                                                        PURCHASE_DOCUMENT_TYPE_LABELS[
                                                            purchase
                                                                .document_type
                                                        ]
                                                    }
                                                </p>
                                                {purchase.is_tax_credit_eligible && (
                                                    <Badge
                                                        variant="success"
                                                        className="mt-1"
                                                    >
                                                        Crédito fiscal IGV
                                                    </Badge>
                                                )}
                                            </td>
                                            <td className="px-4 py-3 text-xs">
                                                <p className="font-medium text-foreground">
                                                    {purchase.supplier_name}
                                                </p>
                                                <p className="font-mono text-muted-foreground">
                                                    RUC: {purchase.supplier_ruc}
                                                </p>
                                            </td>
                                            {branchContext?.is_global && (
                                                <td className="px-4 py-3 text-xs text-muted-foreground">
                                                    {purchase.branch_code}
                                                </td>
                                            )}
                                            <td className="px-4 py-3 text-xs whitespace-nowrap">
                                                <p className="font-mono">
                                                    Emisión:{' '}
                                                    {purchase.issued_at}
                                                </p>
                                                <div className="mt-1 flex items-center gap-1.5">
                                                    <Badge variant="outline">
                                                        {
                                                            PAYMENT_CONDITION_LABELS[
                                                                purchase
                                                                    .payment_condition
                                                            ]
                                                        }
                                                    </Badge>
                                                    {purchase.due_date && (
                                                        <span className="text-muted-foreground">
                                                            Vence:{' '}
                                                            {purchase.due_date}
                                                        </span>
                                                    )}
                                                </div>
                                            </td>
                                            <td className="px-4 py-3 text-right font-mono text-xs whitespace-nowrap tabular-nums">
                                                <p className="text-sm font-semibold text-foreground">
                                                    {formatMoney(
                                                        purchase.total,
                                                        CURRENCY_SYMBOLS[
                                                            purchase
                                                                .currency_code
                                                        ],
                                                    )}
                                                </p>
                                                {purchase.currency_code ===
                                                    'USD' && (
                                                    <p className="text-[11px] text-muted-foreground">
                                                        TC{' '}
                                                        {purchase.exchange_rate}{' '}
                                                        → S/{' '}
                                                        {purchase.total_pen}
                                                    </p>
                                                )}
                                            </td>
                                            <td className="px-4 py-3 text-right">
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    onClick={() =>
                                                        setViewingPurchase(
                                                            purchase,
                                                        )
                                                    }
                                                >
                                                    <Eye className="size-3.5" />
                                                    Detalle (
                                                    {purchase.items.length})
                                                </Button>
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>

                    {purchases.last_page > 1 && (
                        <div className="flex flex-wrap items-center justify-between gap-2 text-xs text-muted-foreground">
                            <span>
                                Mostrando {purchases.from ?? 0}–
                                {purchases.to ?? 0} de {purchases.total} compras
                            </span>
                            <div className="flex flex-wrap gap-1">
                                {purchases.links.map((link, index) =>
                                    link.url ? (
                                        <Button
                                            key={`${link.label}-${index}`}
                                            size="sm"
                                            variant={
                                                link.active
                                                    ? 'default'
                                                    : 'outline'
                                            }
                                            asChild
                                        >
                                            <Link href={link.url}>
                                                {link.label
                                                    .replace('&laquo;', '«')
                                                    .replace('&raquo;', '»')}
                                            </Link>
                                        </Button>
                                    ) : (
                                        <Button
                                            key={`${link.label}-${index}`}
                                            size="sm"
                                            variant="ghost"
                                            disabled
                                        >
                                            {link.label
                                                .replace('&laquo;', '«')
                                                .replace('&raquo;', '»')}
                                        </Button>
                                    ),
                                )}
                            </div>
                        </div>
                    )}
                </CardContent>
            </Card>

            {/* Register Purchase Dialog */}
            <Dialog open={createOpen} onOpenChange={setCreateOpen}>
                <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-3xl">
                    <DialogHeader>
                        <DialogTitle>Registrar compra a proveedor</DialogTitle>
                        <DialogDescription>
                            Ingresa el comprobante y sus ítems. El stock, el
                            Kardex inmutable y el CPP se actualizan
                            atómicamente.
                        </DialogDescription>
                    </DialogHeader>

                    <form
                        onSubmit={handleCreateSubmit}
                        className="space-y-4"
                        noValidate
                    >
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label htmlFor="pur_supplier">
                                    Proveedor{' '}
                                    <span
                                        aria-hidden="true"
                                        className="text-destructive"
                                    >
                                        *
                                    </span>
                                </Label>
                                <Select
                                    value={form.data.supplier_id}
                                    onValueChange={(value) =>
                                        form.setData('supplier_id', value)
                                    }
                                >
                                    <SelectTrigger id="pur_supplier">
                                        <SelectValue placeholder="Seleccionar proveedor..." />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {suppliers.map((supplier) => (
                                            <SelectItem
                                                key={supplier.id}
                                                value={String(supplier.id)}
                                            >
                                                {supplier.business_name} (RUC{' '}
                                                {supplier.ruc})
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={form.errors.supplier_id} />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="pur_doc_type">
                                    Tipo de comprobante{' '}
                                    <span
                                        aria-hidden="true"
                                        className="text-destructive"
                                    >
                                        *
                                    </span>
                                </Label>
                                <Select
                                    value={form.data.document_type}
                                    onValueChange={(value) => {
                                        const nextDoc =
                                            value as PurchaseDocumentTypeCode;
                                        form.setData('document_type', nextDoc);
                                        if (
                                            !discriminatesIgv ||
                                            (nextDoc !== 'factura' &&
                                                nextDoc !== 'debit_note')
                                        ) {
                                            form.setData(
                                                'is_tax_credit_eligible',
                                                false,
                                            );
                                        }
                                    }}
                                >
                                    <SelectTrigger id="pur_doc_type">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {DOC_TYPES.map((doc) => (
                                            <SelectItem key={doc} value={doc}>
                                                {
                                                    PURCHASE_DOCUMENT_TYPE_LABELS[
                                                        doc
                                                    ]
                                                }
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                        </div>

                        <div className="grid gap-4 sm:grid-cols-4">
                            <div className="space-y-1.5">
                                <Label htmlFor="pur_series">
                                    Serie{' '}
                                    <span
                                        aria-hidden="true"
                                        className="text-destructive"
                                    >
                                        *
                                    </span>
                                </Label>
                                <Input
                                    id="pur_series"
                                    value={form.data.document_series}
                                    onChange={(e) =>
                                        form.setData(
                                            'document_series',
                                            e.target.value.toUpperCase(),
                                        )
                                    }
                                    required
                                    aria-invalid={Boolean(
                                        form.errors.document_series,
                                    )}
                                />
                                <InputError
                                    message={form.errors.document_series}
                                />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="pur_number">
                                    Número{' '}
                                    <span
                                        aria-hidden="true"
                                        className="text-destructive"
                                    >
                                        *
                                    </span>
                                </Label>
                                <Input
                                    id="pur_number"
                                    value={form.data.document_number}
                                    onChange={(e) =>
                                        form.setData(
                                            'document_number',
                                            e.target.value.toUpperCase(),
                                        )
                                    }
                                    placeholder="00012345"
                                    required
                                    aria-invalid={Boolean(
                                        form.errors.document_number,
                                    )}
                                />
                                <InputError
                                    message={form.errors.document_number}
                                />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="pur_currency">Moneda</Label>
                                <Select
                                    value={form.data.currency_code}
                                    onValueChange={(value) => {
                                        const curr = value as CurrencyCodeValue;
                                        form.setData('currency_code', curr);
                                        if (curr === 'PEN') {
                                            form.setData(
                                                'exchange_rate',
                                                '1.0000',
                                            );
                                        }
                                    }}
                                >
                                    <SelectTrigger id="pur_currency">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="PEN">
                                            PEN (S/)
                                        </SelectItem>
                                        <SelectItem value="USD">
                                            USD ($)
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="pur_exchange_rate">
                                    Tipo cambio
                                </Label>
                                <Input
                                    id="pur_exchange_rate"
                                    type="text"
                                    inputMode="decimal"
                                    disabled={form.data.currency_code === 'PEN'}
                                    value={form.data.exchange_rate}
                                    onChange={(e) =>
                                        form.setData(
                                            'exchange_rate',
                                            e.target.value,
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        form.errors.exchange_rate,
                                    )}
                                />
                                <InputError
                                    message={form.errors.exchange_rate}
                                />
                            </div>
                        </div>

                        <div className="grid gap-4 sm:grid-cols-3">
                            <div className="space-y-1.5">
                                <Label htmlFor="pur_issued_at">
                                    Fecha emisión{' '}
                                    <span
                                        aria-hidden="true"
                                        className="text-destructive"
                                    >
                                        *
                                    </span>
                                </Label>
                                <Input
                                    id="pur_issued_at"
                                    type="date"
                                    value={form.data.issued_at}
                                    onChange={(e) =>
                                        form.setData(
                                            'issued_at',
                                            e.target.value,
                                        )
                                    }
                                    required
                                    aria-invalid={Boolean(
                                        form.errors.issued_at,
                                    )}
                                />
                                <InputError message={form.errors.issued_at} />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="pur_payment_condition">
                                    Condición pago
                                </Label>
                                <Select
                                    value={form.data.payment_condition}
                                    onValueChange={(value) =>
                                        form.setData(
                                            'payment_condition',
                                            value as PaymentConditionCode,
                                        )
                                    }
                                >
                                    <SelectTrigger id="pur_payment_condition">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="cash">
                                            Contado
                                        </SelectItem>
                                        <SelectItem value="credit">
                                            Crédito
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="pur_due_date">
                                    Vencimiento (crédito)
                                </Label>
                                <Input
                                    id="pur_due_date"
                                    type="date"
                                    disabled={
                                        form.data.payment_condition !== 'credit'
                                    }
                                    value={form.data.due_date}
                                    onChange={(e) =>
                                        form.setData('due_date', e.target.value)
                                    }
                                    aria-invalid={Boolean(form.errors.due_date)}
                                />
                                <InputError message={form.errors.due_date} />
                            </div>
                        </div>

                        <div className="flex items-center justify-between gap-2 rounded-lg border p-3">
                            <div>
                                <Label htmlFor="pur_tax_credit">
                                    Aplica crédito fiscal IGV
                                </Label>
                                <p className="text-xs text-muted-foreground">
                                    {supportsCredit
                                        ? 'Los costos unitarios ingresados se tratan como valor neto (+18% IGV).'
                                        : 'No disponible para el régimen NRUS o este tipo de comprobante.'}
                                </p>
                            </div>
                            <Switch
                                id="pur_tax_credit"
                                disabled={!supportsCredit}
                                checked={
                                    supportsCredit &&
                                    form.data.is_tax_credit_eligible
                                }
                                onCheckedChange={(checked) =>
                                    form.setData(
                                        'is_tax_credit_eligible',
                                        checked,
                                    )
                                }
                            />
                        </div>

                        <div className="space-y-3">
                            <div className="flex items-center justify-between">
                                <Label>Ítems de compra</Label>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    onClick={addLine}
                                >
                                    <Plus className="size-3.5" />
                                    Agregar ítem
                                </Button>
                            </div>
                            <InputError message={form.errors.items} />

                            <div className="space-y-2">
                                {form.data.items.map((line, index) => (
                                    <div
                                        key={index}
                                        className="grid gap-2 rounded-lg border bg-muted/20 p-3 sm:grid-cols-12"
                                    >
                                        <div className="sm:col-span-5">
                                            <Label
                                                htmlFor={`item_prod_${index}`}
                                                className="text-xs"
                                            >
                                                Repuesto
                                            </Label>
                                            <Select
                                                value={line.product_id}
                                                onValueChange={(value) =>
                                                    handleProductSelect(
                                                        index,
                                                        value,
                                                    )
                                                }
                                            >
                                                <SelectTrigger
                                                    id={`item_prod_${index}`}
                                                    className="h-9 text-xs"
                                                >
                                                    <SelectValue placeholder="Seleccionar..." />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    {products.map((product) => (
                                                        <SelectItem
                                                            key={product.id}
                                                            value={String(
                                                                product.id,
                                                            )}
                                                        >
                                                            {product.sku} —{' '}
                                                            {product.name}
                                                        </SelectItem>
                                                    ))}
                                                </SelectContent>
                                            </Select>
                                        </div>
                                        <div className="sm:col-span-2">
                                            <Label
                                                htmlFor={`item_qty_${index}`}
                                                className="text-xs"
                                            >
                                                Cantidad
                                            </Label>
                                            <Input
                                                id={`item_qty_${index}`}
                                                type="text"
                                                inputMode="decimal"
                                                className="h-9 text-xs"
                                                value={line.quantity}
                                                onChange={(e) =>
                                                    updateLine(index, {
                                                        quantity:
                                                            e.target.value,
                                                    })
                                                }
                                            />
                                        </div>
                                        <div className="sm:col-span-3">
                                            <Label
                                                htmlFor={`item_cost_${index}`}
                                                className="text-xs"
                                            >
                                                Costo unit. (
                                                {
                                                    CURRENCY_SYMBOLS[
                                                        form.data.currency_code
                                                    ]
                                                }
                                                )
                                            </Label>
                                            <Input
                                                id={`item_cost_${index}`}
                                                type="text"
                                                inputMode="decimal"
                                                className="h-9 text-xs"
                                                value={line.unit_cost}
                                                onChange={(e) =>
                                                    updateLine(index, {
                                                        unit_cost:
                                                            e.target.value,
                                                    })
                                                }
                                            />
                                        </div>
                                        <div className="flex items-end justify-end sm:col-span-2">
                                            <Button
                                                type="button"
                                                size="icon"
                                                variant="ghost"
                                                aria-label="Eliminar línea"
                                                disabled={
                                                    form.data.items.length <= 1
                                                }
                                                onClick={() =>
                                                    removeLine(index)
                                                }
                                            >
                                                <Trash2 className="size-4 text-destructive" />
                                            </Button>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </div>

                        <div className="rounded-lg border bg-muted/30 p-3 text-right font-mono text-xs tabular-nums">
                            <p>
                                Subtotal:{' '}
                                {CURRENCY_SYMBOLS[form.data.currency_code]}{' '}
                                {roundTotal(previewTotals.subtotal)}
                            </p>
                            {supportsCredit &&
                                form.data.is_tax_credit_eligible && (
                                    <p>
                                        IGV (18%):{' '}
                                        {
                                            CURRENCY_SYMBOLS[
                                                form.data.currency_code
                                            ]
                                        }{' '}
                                        {roundTotal(previewTotals.tax)}
                                    </p>
                                )}
                            <p className="text-sm font-bold text-foreground">
                                Total:{' '}
                                {CURRENCY_SYMBOLS[form.data.currency_code]}{' '}
                                {roundTotal(previewTotals.total)}
                            </p>
                            {form.data.currency_code === 'USD' && (
                                <p className="text-muted-foreground">
                                    Equivalente PEN: S/{' '}
                                    {roundTotal(previewTotals.totalPen)}
                                </p>
                            )}
                        </div>

                        <DialogFooter>
                            <DialogClose asChild>
                                <Button type="button" variant="outline">
                                    Cancelar
                                </Button>
                            </DialogClose>
                            <Button type="submit" disabled={form.processing}>
                                {form.processing
                                    ? 'Registrando...'
                                    : 'Guardar compra e ingresar stock'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Purchase Detail & Supplier Return Trigger Dialog */}
            <Dialog
                open={viewingPurchase !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setViewingPurchase(null);
                    }
                }}
            >
                <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-3xl">
                    <DialogHeader>
                        <DialogTitle>
                            Compra {viewingPurchase?.full_document_number}
                        </DialogTitle>
                        <DialogDescription>
                            {viewingPurchase?.supplier_name} (RUC{' '}
                            {viewingPurchase?.supplier_ruc}) · Emitida{' '}
                            {viewingPurchase?.issued_at}
                        </DialogDescription>
                    </DialogHeader>

                    {viewingPurchase && (
                        <div className="space-y-4">
                            <div
                                tabIndex={0}
                                role="region"
                                aria-labelledby="purchase-items-caption"
                                className="overflow-x-auto rounded-lg border"
                            >
                                <table className="w-full text-left text-xs">
                                    <caption
                                        id="purchase-items-caption"
                                        className="sr-only"
                                    >
                                        Ítems incluidos en la compra
                                    </caption>
                                    <thead className="border-b bg-muted/50 text-muted-foreground uppercase">
                                        <tr>
                                            <th
                                                scope="col"
                                                className="px-3 py-2"
                                            >
                                                Repuesto
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-3 py-2 text-right"
                                            >
                                                Cant.
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-3 py-2 text-right"
                                            >
                                                Costo PEN
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-3 py-2"
                                            >
                                                IGV
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-3 py-2 text-right"
                                            >
                                                Total línea
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-3 py-2 text-right"
                                            >
                                                Acciones
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {viewingPurchase.items.map((item) => (
                                            <tr key={item.id}>
                                                <td className="px-3 py-2">
                                                    <p className="font-mono font-semibold">
                                                        {item.sku}
                                                    </p>
                                                    <p className="text-muted-foreground">
                                                        {item.product_name}
                                                    </p>
                                                </td>
                                                <td className="px-3 py-2 text-right font-mono tabular-nums">
                                                    {item.quantity}
                                                </td>
                                                <td className="px-3 py-2 text-right font-mono tabular-nums">
                                                    S/ {item.unit_cost_pen}
                                                </td>
                                                <td className="px-3 py-2">
                                                    {
                                                        TAX_AFFECTATION_LABELS[
                                                            item.tax_affectation
                                                        ]
                                                    }
                                                </td>
                                                <td className="px-3 py-2 text-right font-mono font-semibold tabular-nums">
                                                    {
                                                        CURRENCY_SYMBOLS[
                                                            viewingPurchase
                                                                .currency_code
                                                        ]
                                                    }{' '}
                                                    {item.line_total}
                                                </td>
                                                <td className="px-3 py-2 text-right">
                                                    <div className="flex justify-end gap-1">
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="ghost"
                                                            onClick={() =>
                                                                openPriceHistory(
                                                                    item.product_id,
                                                                )
                                                            }
                                                        >
                                                            <History className="size-3.5" />
                                                            Historial
                                                        </Button>
                                                        {canCreate && (
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                variant="outline"
                                                                onClick={() =>
                                                                    openReturnItem(
                                                                        viewingPurchase,
                                                                        item,
                                                                    )
                                                                }
                                                            >
                                                                <RotateCcw className="size-3.5" />
                                                                Devolver
                                                            </Button>
                                                        )}
                                                    </div>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    )}
                </DialogContent>
            </Dialog>

            {/* Supplier Return Dialog */}
            <Dialog
                open={returningContext !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setReturningContext(null);
                    }
                }}
            >
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Devolución a proveedor</DialogTitle>
                        <DialogDescription>
                            Salida de {returningContext?.item.sku} al costo
                            original de compra (S/{' '}
                            {returningContext?.item.unit_cost_pen}) recalculando
                            CPP de la sucursal.
                        </DialogDescription>
                    </DialogHeader>
                    <form
                        onSubmit={handleReturnSubmit}
                        className="space-y-4"
                        noValidate
                    >
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label htmlFor="ret_qty">Cantidad</Label>
                                <Input
                                    id="ret_qty"
                                    type="text"
                                    inputMode="decimal"
                                    value={returnForm.data.quantity}
                                    onChange={(e) =>
                                        returnForm.setData(
                                            'quantity',
                                            e.target.value,
                                        )
                                    }
                                    required
                                    aria-invalid={Boolean(
                                        returnForm.errors.quantity,
                                    )}
                                />
                                <InputError
                                    message={returnForm.errors.quantity}
                                />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="ret_date">Fecha</Label>
                                <Input
                                    id="ret_date"
                                    type="date"
                                    value={returnForm.data.return_date}
                                    onChange={(e) =>
                                        returnForm.setData(
                                            'return_date',
                                            e.target.value,
                                        )
                                    }
                                />
                            </div>
                        </div>
                        <div className="space-y-1.5">
                            <Label htmlFor="ret_reason">
                                Motivo de devolución{' '}
                                <span
                                    aria-hidden="true"
                                    className="text-destructive"
                                >
                                    *
                                </span>
                            </Label>
                            <Textarea
                                id="ret_reason"
                                rows={2}
                                value={returnForm.data.reason}
                                onChange={(e) =>
                                    returnForm.setData('reason', e.target.value)
                                }
                                placeholder="Repuesto con defecto de fábrica o nota de crédito del proveedor..."
                                required
                                aria-invalid={Boolean(returnForm.errors.reason)}
                            />
                            <InputError message={returnForm.errors.reason} />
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
                                disabled={returnForm.processing}
                            >
                                Confirmar devolución
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Purchase Price History Dialog */}
            <Dialog
                open={historyDialogOpen}
                onOpenChange={setHistoryDialogOpen}
            >
                <DialogContent className="max-h-[85vh] overflow-y-auto sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle>
                            Historial de precios de compra
                        </DialogTitle>
                        <DialogDescription>
                            {historyData
                                ? `${historyData.product.sku} — ${historyData.product.name}`
                                : 'Cargando historial...'}
                        </DialogDescription>
                    </DialogHeader>
                    {historyHttp.processing ? (
                        <div className="flex items-center justify-center py-8">
                            <Loader2 className="size-6 animate-spin text-primary" />
                        </div>
                    ) : historyData && historyData.data.length > 0 ? (
                        <div
                            tabIndex={0}
                            role="region"
                            aria-labelledby="price-history-caption"
                            className="overflow-x-auto rounded-lg border"
                        >
                            <table className="w-full text-left text-xs">
                                <caption
                                    id="price-history-caption"
                                    className="sr-only"
                                >
                                    Historial de costos unitarios de compra
                                </caption>
                                <thead className="border-b bg-muted/50 text-muted-foreground uppercase">
                                    <tr>
                                        <th scope="col" className="px-3 py-2">
                                            Fecha
                                        </th>
                                        <th scope="col" className="px-3 py-2">
                                            Proveedor / Doc.
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-3 py-2 text-right"
                                        >
                                            Cant.
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-3 py-2 text-right"
                                        >
                                            Costo orig.
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-3 py-2 text-right"
                                        >
                                            Costo PEN
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {historyData.data.map((entry) => (
                                        <tr key={entry.id}>
                                            <td className="px-3 py-2 font-mono">
                                                {entry.issued_at}
                                            </td>
                                            <td className="px-3 py-2">
                                                <p className="font-medium">
                                                    {entry.supplier_name}
                                                </p>
                                                <p className="font-mono text-muted-foreground">
                                                    {entry.document}
                                                </p>
                                            </td>
                                            <td className="px-3 py-2 text-right font-mono tabular-nums">
                                                {entry.quantity}
                                            </td>
                                            <td className="px-3 py-2 text-right font-mono tabular-nums">
                                                {
                                                    CURRENCY_SYMBOLS[
                                                        entry.currency_code
                                                    ]
                                                }{' '}
                                                {entry.unit_cost}
                                            </td>
                                            <td className="px-3 py-2 text-right font-mono font-semibold tabular-nums">
                                                S/ {entry.unit_cost_pen}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    ) : (
                        <p className="py-6 text-center text-sm text-muted-foreground">
                            Sin historial de compras previo para este repuesto.
                        </p>
                    )}
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
