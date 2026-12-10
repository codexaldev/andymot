import { Link, router, usePage } from '@inertiajs/react';
import {
    Barcode,
    Bike,
    CheckCircle2,
    FileText,
    Layers,
    Loader2,
    Lock,
    Plus,
    Printer,
    Receipt,
    ShoppingBag,
    Trash2,
    X,
} from 'lucide-react';
import type { FormEvent } from 'react';
import { useMemo, useRef, useState } from 'react';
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
import {
    addTotals,
    calculateDiscountedLinePreview,
    formatMoney,
    formatQuantity,
} from '@/lib/decimal';
import { DOCUMENT_SERIES_TYPE_LABELS, PRICE_TIER_LABELS } from '@/lib/labels';
import { lookup as posLookup } from '@/routes/pos';
import { store as posSalesStore } from '@/routes/pos/sales';
import type {
    PosProductOption,
    PriceTierCode,
    QuickClientOption,
    SharedPageProps,
    TaxRegimeCode,
} from '@/types';

type PendingReceptionItem = {
    id: number;
    order_code: string;
    branch_id: number;
    branch_code: string;
    branch_name: string;
    client_id: number;
    client_name: string;
    vehicle_plate: string;
    vehicle_label: string;
    reported_issue: string;
    received_at: string;
};

type KitOption = {
    id: number;
    code: string;
    name: string;
    items: Array<{
        product_id: number;
        sku: string;
        name: string;
        quantity: string;
        base_sale_price: string;
        preferential_sale_price: string;
        vip_sale_price: string;
        sunat_unit_code: string;
        is_fractional: boolean;
    }>;
};

type PosPageProps = {
    initialProducts: PosProductOption[];
    pendingReceptions: PendingReceptionItem[];
    maintenanceKits: KitOption[];
    clients: QuickClientOption[];
    canSubmit: boolean;
    taxContext: {
        tax_regime: TaxRegimeCode;
        discriminates_igv: boolean;
        default_igv_rate: string;
        currency_symbol: string;
    };
    lastIssued: {
        id: number;
        full_number: string;
        document_type: string;
        total: string;
        show_url: string;
        pdf_a4_url: string;
        pdf_80mm_url: string;
    } | null;
};

type CartItem = {
    product: PosProductOption;
    quantity: string;
};

const PRICE_TIERS: readonly PriceTierCode[] = ['normal', 'preferential', 'vip'];

function resolveTierPrice(
    product: Pick<
        PosProductOption,
        'base_sale_price' | 'preferential_sale_price' | 'vip_sale_price'
    >,
    tier: PriceTierCode,
): string {
    switch (tier) {
        case 'preferential':
            return product.preferential_sale_price;
        case 'vip':
            return product.vip_sale_price;
        default:
            return product.base_sale_price;
    }
}

export default function PosIndex({
    initialProducts,
    pendingReceptions,
    maintenanceKits,
    clients,
    canSubmit,
    taxContext,
    lastIssued,
}: PosPageProps) {
    const { branchContext } = usePage<SharedPageProps>().props;
    const isAllBranchesMode = branchContext?.is_global ?? false;
    const [selectedBranchId, setSelectedBranchId] = useState<string>(
        branchContext?.default_branch_id
            ? String(branchContext.default_branch_id)
            : branchContext?.available_branches[0]
              ? String(branchContext.available_branches[0].id)
              : '',
    );
    const currency = taxContext.currency_symbol;
    const scanInputRef = useRef<HTMLInputElement | null>(null);

    const [scanTerm, setScanTerm] = useState('');
    const [products, setProducts] =
        useState<PosProductOption[]>(initialProducts);
    const [searching, setSearching] = useState(false);
    const [scanHint, setScanHint] = useState<string | null>(null);

    const [selectedReception, setSelectedReception] =
        useState<PendingReceptionItem | null>(null);
    const [selectedKitId, setSelectedKitId] = useState<string>('');
    const [priceTier, setPriceTier] = useState<PriceTierCode>('normal');
    const [cart, setCart] = useState<CartItem[]>([]);
    const [documentType, setDocumentType] = useState<
        'internal_sale_note' | 'boleta' | 'factura' | 'quote'
    >('internal_sale_note');
    const [clientId, setClientId] = useState<string>(
        clients[0] ? String(clients[0].id) : '',
    );
    const allowsFacturas = taxContext.tax_regime !== 'NRUS';
    const [notes, setNotes] = useState('');
    const [submitting, setSubmitting] = useState(false);
    const [serverError, setServerError] = useState<string | null>(null);

    const cartTotal = useMemo(() => {
        let total = '0.00';
        for (const item of cart) {
            const unitPrice = resolveTierPrice(item.product, priceTier);
            const line = calculateDiscountedLinePreview(
                item.quantity || '0',
                unitPrice,
                '0',
            );
            total = addTotals(total, line.netTotal);
        }

        return total;
    }, [cart, priceTier]);

    function selectReception(reception: PendingReceptionItem): void {
        setSelectedReception(reception);
        setClientId(String(reception.client_id));
        if (isAllBranchesMode) {
            setSelectedBranchId(String(reception.branch_id));
        }
        setNotes(
            `Recepción ${reception.order_code} — ${reception.vehicle_plate} (${reception.vehicle_label}): ${reception.reported_issue}`,
        );
        setServerError(null);
    }

    function clearReception(): void {
        setSelectedReception(null);
        setNotes('');
    }

    function addProductToCart(product: PosProductOption, qtyToAdd = 1): void {
        setServerError(null);
        setCart((prev) => {
            const existing = prev.find((c) => c.product.id === product.id);
            if (existing) {
                return prev.map((c) =>
                    c.product.id === product.id
                        ? {
                              ...c,
                              quantity: formatQuantity(
                                  Number(c.quantity || 0) + qtyToAdd,
                              ),
                          }
                        : c,
                );
            }

            return [
                ...prev,
                {
                    product,
                    quantity: formatQuantity(qtyToAdd),
                },
            ];
        });
    }

    function handleAddKit(kitIdValue: string): void {
        setSelectedKitId(kitIdValue);
        const kit = maintenanceKits.find((k) => String(k.id) === kitIdValue);
        if (!kit) {
            return;
        }

        for (const kitItem of kit.items) {
            const existingOption = products.find(
                (p) => p.id === kitItem.product_id,
            );
            const productObj: PosProductOption = existingOption ?? {
                id: kitItem.product_id,
                sku: kitItem.sku,
                barcode: null,
                name: kitItem.name,
                sunat_unit_code:
                    kitItem.sunat_unit_code as PosProductOption['sunat_unit_code'],
                tax_affectation: 'taxed',
                is_fractional: kitItem.is_fractional,
                effective_price: kitItem.base_sale_price,
                base_sale_price: kitItem.base_sale_price,
                preferential_sale_price: kitItem.preferential_sale_price,
                vip_sale_price: kitItem.vip_sale_price,
                available_stock: '0.0000',
                physical_stock: '0.0000',
                exact_barcode_match: false,
            };
            addProductToCart(productObj, Number(kitItem.quantity || 1));
        }

        setScanHint(
            `Kit "${kit.name}" agregado al carrito (${kit.items.length} repuesto(s)).`,
        );
        setSelectedKitId('');
    }

    async function handleBarcodeSearch(
        event: FormEvent<HTMLFormElement>,
    ): Promise<void> {
        event.preventDefault();
        setSearching(true);
        setScanHint(null);

        try {
            const response = await fetch(
                posLookup.url({
                    query: {
                        q: scanTerm.trim(),
                        ...(isAllBranchesMode && selectedBranchId !== ''
                            ? { branch_id: Number(selectedBranchId) }
                            : {}),
                    },
                }),
                {
                    headers: { Accept: 'application/json' },
                },
            );
            if (!response.ok) {
                return;
            }
            const json = (await response.json()) as {
                data: PosProductOption[];
            };
            const list = json.data ?? [];
            setProducts(list);

            const exact = list.find((item) => item.exact_barcode_match);
            if (exact) {
                addProductToCart(exact);
                setScanHint(`Agregado: ${exact.sku} — ${exact.name}`);
                setScanTerm('');
                scanInputRef.current?.focus();
            }
        } finally {
            setSearching(false);
        }
    }

    function updateCartQuantity(productId: number, quantity: string): void {
        setCart((prev) =>
            prev.map((item) =>
                item.product.id === productId ? { ...item, quantity } : item,
            ),
        );
    }

    function removeCartLine(productId: number): void {
        setCart((prev) => prev.filter((item) => item.product.id !== productId));
    }

    function handleEmitReceipt(): void {
        const isGenericBoleta =
            documentType === 'boleta' &&
            (clientId === '' || clientId === 'generic');

        if (
            !canSubmit ||
            cart.length === 0 ||
            (!isGenericBoleta && clientId === '')
        ) {
            return;
        }

        setServerError(null);
        setSubmitting(true);

        const idempotencyKey =
            typeof crypto !== 'undefined' && 'randomUUID' in crypto
                ? crypto.randomUUID()
                : `venta-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;

        router.post(
            posSalesStore.url(),
            {
                ...(isAllBranchesMode && selectedBranchId !== ''
                    ? { branch_id: Number(selectedBranchId) }
                    : {}),
                service_order_id: selectedReception
                    ? selectedReception.id
                    : null,
                price_tier: priceTier,
                document_type: documentType,
                client_id: isGenericBoleta ? null : Number(clientId),
                generic_consumer: isGenericBoleta,
                idempotency_key: idempotencyKey,
                payment_condition: 'cash',
                notes: notes.trim() === '' ? null : notes.trim(),
                items: cart.map((line) => ({
                    product_id: line.product.id,
                    quantity: line.quantity,
                    discount_percent: '0',
                })),
                payments: [],
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setCart([]);
                    setSelectedReception(null);
                    setNotes('');
                    scanInputRef.current?.focus();
                },
                onError: (errors) => {
                    const firstMsg = Object.values(errors)[0];
                    setServerError(
                        typeof firstMsg === 'string'
                            ? firstMsg
                            : 'No se pudo generar la boleta. Revisa el stock disponible.',
                    );
                },
                onFinish: () => {
                    setSubmitting(false);
                },
            },
        );
    }

    return (
        <AppLayout
            title="Venta"
            subtitle="Armado de boletas con repuestos libres, tarifa fija bloqueada y envío automático a Caja"
        >
            {/* Pending vehicle receptions sent automatically from Reception */}
            {pendingReceptions.length > 0 && (
                <Card className="border-primary/30 bg-primary/5">
                    <CardHeader className="pb-3">
                        <CardTitle className="flex items-center gap-2 text-base">
                            <Bike className="size-4 text-primary" />
                            Recepciones pendientes de armado de boleta (
                            {pendingReceptions.length})
                        </CardTitle>
                        <CardDescription>
                            Selecciona una recepción enviada por el Mecánico
                            para cargar el cliente y armar su boleta con
                            repuestos libres.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                            {pendingReceptions.map((rec) => {
                                const isSelected =
                                    selectedReception?.id === rec.id;

                                return (
                                    <button
                                        key={rec.id}
                                        type="button"
                                        onClick={() => selectReception(rec)}
                                        className={`rounded-lg border p-3 text-left text-xs transition-colors ${
                                            isSelected
                                                ? 'border-primary bg-primary/10 ring-1 ring-primary'
                                                : 'bg-card hover:bg-muted/40'
                                        }`}
                                    >
                                        <div className="flex items-center justify-between gap-2">
                                            <span className="font-mono font-semibold text-primary">
                                                {rec.order_code}
                                            </span>
                                            <Badge variant="outline">
                                                {rec.vehicle_plate}
                                            </Badge>
                                        </div>
                                        <p className="mt-1 font-medium text-foreground">
                                            {rec.client_name}
                                        </p>
                                        <p className="line-clamp-1 text-muted-foreground">
                                            {rec.vehicle_label} ·{' '}
                                            {rec.reported_issue}
                                        </p>
                                        <p className="mt-1 text-[11px] text-muted-foreground">
                                            {rec.branch_code} ·{' '}
                                            {rec.received_at}
                                        </p>
                                    </button>
                                );
                            })}
                        </div>
                    </CardContent>
                </Card>
            )}

            {lastIssued && (
                <Alert variant="success">
                    <CheckCircle2 />
                    <AlertDescription className="flex flex-wrap items-center justify-between gap-2">
                        <span>
                            Boleta{' '}
                            <strong className="font-mono">
                                #{lastIssued.full_number}
                            </strong>{' '}
                            generada en estado{' '}
                            <strong>Pendiente de pago</strong> por{' '}
                            <strong className="font-mono">
                                {formatMoney(lastIssued.total, currency)}
                            </strong>{' '}
                            y enviada a Caja.
                        </span>
                        <div className="flex flex-wrap gap-2">
                            <Button size="sm" variant="outline" asChild>
                                <Link href={lastIssued.show_url}>
                                    <FileText className="size-3.5" />
                                    Ver detalle
                                </Link>
                            </Button>
                            <Button size="sm" variant="outline" asChild>
                                <a
                                    href={lastIssued.pdf_80mm_url}
                                    target="_blank"
                                    rel="noreferrer"
                                >
                                    <Printer className="size-3.5" />
                                    Ticket 80 mm
                                </a>
                            </Button>
                        </div>
                    </AlertDescription>
                </Alert>
            )}

            {serverError && (
                <Alert variant="destructive">
                    <AlertDescription>{serverError}</AlertDescription>
                </Alert>
            )}

            <div className="grid gap-6 lg:grid-cols-12">
                {/* Left: Free product search + optional kit loader */}
                <Card className="lg:col-span-7">
                    <CardHeader className="pb-3">
                        <CardTitle className="flex items-center gap-2 text-base">
                            <Barcode className="size-4 text-primary" />
                            Repuestos e inventario (selección libre)
                        </CardTitle>
                        <CardDescription>
                            Busca y agrega cualquier repuesto individual del
                            inventario. Los precios mostrados corresponden a la
                            tarifa{' '}
                            <strong>{PRICE_TIER_LABELS[priceTier]}</strong>{' '}
                            (bloqueados por el sistema).
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <div className="grid gap-2 sm:grid-cols-12">
                            <form
                                onSubmit={handleBarcodeSearch}
                                className="flex gap-2 sm:col-span-8"
                            >
                                <Input
                                    ref={scanInputRef}
                                    type="search"
                                    placeholder="Buscar por nombre, SKU, OEM o código de barras..."
                                    value={scanTerm}
                                    onChange={(e) =>
                                        setScanTerm(e.target.value)
                                    }
                                />
                                <Button
                                    type="submit"
                                    variant="secondary"
                                    disabled={searching}
                                >
                                    {searching ? (
                                        <Loader2 className="size-4 animate-spin" />
                                    ) : (
                                        'Buscar'
                                    )}
                                </Button>
                            </form>

                            {maintenanceKits.length > 0 && (
                                <div className="sm:col-span-4">
                                    <Select
                                        value={selectedKitId}
                                        onValueChange={handleAddKit}
                                    >
                                        <SelectTrigger className="w-full text-xs">
                                            <Layers className="mr-1.5 size-3.5 text-muted-foreground" />
                                            <SelectValue placeholder="Kit (opcional)" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {maintenanceKits.map((kit) => (
                                                <SelectItem
                                                    key={kit.id}
                                                    value={String(kit.id)}
                                                >
                                                    {kit.name} (
                                                    {kit.items.length} ítems)
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>
                            )}
                        </div>

                        {scanHint && (
                            <p className="text-xs font-medium text-emerald-700">
                                {scanHint}
                            </p>
                        )}

                        <div className="max-h-[520px] space-y-2 overflow-y-auto pr-1">
                            {products.length === 0 ? (
                                <p className="py-8 text-center text-sm text-muted-foreground">
                                    No se encontraron repuestos con ese
                                    criterio.
                                </p>
                            ) : (
                                products.map((product) => {
                                    const lockedUnitPrice = resolveTierPrice(
                                        product,
                                        priceTier,
                                    );
                                    const outOfStock =
                                        Number(product.available_stock) <= 0;

                                    return (
                                        <div
                                            key={product.id}
                                            className="flex items-center justify-between gap-3 rounded-lg border p-3 hover:bg-muted/20"
                                        >
                                            <div className="min-w-0">
                                                <div className="flex flex-wrap items-center gap-1.5">
                                                    <span className="font-mono text-xs font-semibold">
                                                        {product.sku}
                                                    </span>
                                                    <Badge
                                                        variant={
                                                            outOfStock
                                                                ? 'destructive'
                                                                : 'secondary'
                                                        }
                                                    >
                                                        Disp.:{' '}
                                                        {formatQuantity(
                                                            product.available_stock,
                                                        )}
                                                    </Badge>
                                                </div>
                                                <p className="truncate text-sm font-medium text-foreground">
                                                    {product.name}
                                                </p>
                                            </div>
                                            <div className="flex items-center gap-3">
                                                <div className="text-right font-mono">
                                                    <p className="text-sm font-bold text-primary">
                                                        {formatMoney(
                                                            lockedUnitPrice,
                                                            currency,
                                                        )}
                                                    </p>
                                                    <p className="text-[10px] text-muted-foreground">
                                                        Tarifa{' '}
                                                        {
                                                            PRICE_TIER_LABELS[
                                                                priceTier
                                                            ]
                                                        }
                                                    </p>
                                                </div>
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    disabled={outOfStock}
                                                    onClick={() =>
                                                        addProductToCart(
                                                            product,
                                                        )
                                                    }
                                                >
                                                    <Plus className="size-4" />
                                                </Button>
                                            </div>
                                        </div>
                                    );
                                })
                            )}
                        </div>
                    </CardContent>
                </Card>

                {/* Right: Receipt builder (locked prices, zero IGV, pending-only -> Caja) */}
                <Card className="lg:col-span-5">
                    <CardHeader className="pb-3">
                        <CardTitle className="flex items-center gap-2 text-base">
                            <ShoppingBag className="size-4 text-primary" />
                            Boleta de venta ({cart.length})
                        </CardTitle>
                        <CardDescription>
                            Solo genera la boleta en estado Pendiente de pago y
                            la envía a Caja.
                        </CardDescription>
                    </CardHeader>

                    <CardContent className="space-y-4">
                        {selectedReception && (
                            <div className="flex items-start justify-between gap-2 rounded-lg border border-primary/30 bg-primary/5 p-2.5 text-xs">
                                <div>
                                    <p className="font-semibold text-primary">
                                        Recepción vinculada:{' '}
                                        {selectedReception.order_code} (
                                        {selectedReception.vehicle_plate})
                                    </p>
                                    <p className="text-muted-foreground">
                                        {selectedReception.client_name}
                                    </p>
                                </div>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    className="size-6"
                                    onClick={clearReception}
                                    aria-label="Desvincular recepción"
                                >
                                    <X className="size-3.5" />
                                </Button>
                            </div>
                        )}

                        {isAllBranchesMode &&
                            branchContext &&
                            branchContext.available_branches.length > 0 && (
                                <div className="space-y-1">
                                    <Label
                                        htmlFor="venta_branch"
                                        className="text-xs"
                                    >
                                        Sucursal de emisión
                                    </Label>
                                    <Select
                                        value={selectedBranchId}
                                        onValueChange={(nextBranch) => {
                                            setSelectedBranchId(nextBranch);
                                            setCart([]);
                                        }}
                                    >
                                        <SelectTrigger
                                            id="venta_branch"
                                            className="h-9 text-xs"
                                        >
                                            <SelectValue placeholder="Seleccionar sucursal..." />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {branchContext.available_branches.map(
                                                (b) => (
                                                    <SelectItem
                                                        key={b.id}
                                                        value={String(b.id)}
                                                    >
                                                        {b.code} — {b.name}
                                                    </SelectItem>
                                                ),
                                            )}
                                        </SelectContent>
                                    </Select>
                                </div>
                            )}

                        {/* Locked Price Tier Selector */}
                        <div className="space-y-1.5 rounded-lg border bg-muted/20 p-3">
                            <div className="flex items-center justify-between">
                                <Label className="text-xs font-semibold">
                                    Tarifa aplicable
                                </Label>
                                <span className="inline-flex items-center gap-1 text-[11px] text-muted-foreground">
                                    <Lock className="size-3" />
                                    Precios bloqueados
                                </span>
                            </div>
                            <div className="grid grid-cols-3 gap-1.5">
                                {PRICE_TIERS.map((tier) => (
                                    <Button
                                        key={tier}
                                        type="button"
                                        size="sm"
                                        variant={
                                            priceTier === tier
                                                ? 'default'
                                                : 'outline'
                                        }
                                        onClick={() => setPriceTier(tier)}
                                    >
                                        {PRICE_TIER_LABELS[tier]}
                                    </Button>
                                ))}
                            </div>
                        </div>

                        <div className="grid grid-cols-2 gap-2">
                            <div className="space-y-1">
                                <Label
                                    htmlFor="venta_doc_type"
                                    className="text-xs"
                                >
                                    Comprobante
                                </Label>
                                <Select
                                    value={documentType}
                                    onValueChange={(v) =>
                                        setDocumentType(
                                            v as typeof documentType,
                                        )
                                    }
                                >
                                    <SelectTrigger
                                        id="venta_doc_type"
                                        className="h-9 text-xs"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="internal_sale_note">
                                            {
                                                DOCUMENT_SERIES_TYPE_LABELS.internal_sale_note
                                            }
                                        </SelectItem>
                                        <SelectItem value="boleta">
                                            {DOCUMENT_SERIES_TYPE_LABELS.boleta}
                                        </SelectItem>
                                        {allowsFacturas && (
                                            <SelectItem value="factura">
                                                {
                                                    DOCUMENT_SERIES_TYPE_LABELS.factura
                                                }
                                            </SelectItem>
                                        )}
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="space-y-1">
                                <Label
                                    htmlFor="venta_client"
                                    className="text-xs"
                                >
                                    Cliente
                                </Label>
                                <Select
                                    value={clientId}
                                    onValueChange={setClientId}
                                >
                                    <SelectTrigger
                                        id="venta_client"
                                        className="h-9 text-xs"
                                    >
                                        <SelectValue placeholder="Seleccionar cliente..." />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {documentType === 'boleta' && (
                                            <SelectItem value="generic">
                                                Cliente genérico (≤ S/ 700)
                                            </SelectItem>
                                        )}
                                        {clients.map((c) => (
                                            <SelectItem
                                                key={c.id}
                                                value={String(c.id)}
                                            >
                                                {c.full_name} (
                                                {c.document_number})
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                        </div>

                        {/* Cart lines (Quantity editable, Unit Price strictly locked read-only) */}
                        <div className="max-h-64 space-y-2 overflow-y-auto rounded-lg border p-2.5">
                            {cart.length === 0 ? (
                                <p className="py-6 text-center text-xs text-muted-foreground">
                                    Agrega repuestos desde el listado de la
                                    izquierda.
                                </p>
                            ) : (
                                cart.map((line) => {
                                    const lockedUnit = resolveTierPrice(
                                        line.product,
                                        priceTier,
                                    );
                                    const preview =
                                        calculateDiscountedLinePreview(
                                            line.quantity || '0',
                                            lockedUnit,
                                            '0',
                                        );

                                    return (
                                        <div
                                            key={line.product.id}
                                            className="space-y-1.5 rounded-md border bg-muted/20 p-2 text-xs"
                                        >
                                            <div className="flex items-start justify-between gap-2">
                                                <div className="min-w-0">
                                                    <p className="truncate font-medium">
                                                        {line.product.name}
                                                    </p>
                                                    <p className="font-mono text-[11px] text-muted-foreground">
                                                        {line.product.sku} ·{' '}
                                                        {formatMoney(
                                                            lockedUnit,
                                                            currency,
                                                        )}{' '}
                                                        c/u (bloqueado)
                                                    </p>
                                                </div>
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    className="size-6"
                                                    onClick={() =>
                                                        removeCartLine(
                                                            line.product.id,
                                                        )
                                                    }
                                                >
                                                    <Trash2 className="size-3.5 text-destructive" />
                                                </Button>
                                            </div>
                                            <div className="flex items-center justify-between gap-2">
                                                <div className="flex items-center gap-2">
                                                    <Label className="text-[11px]">
                                                        Cant.:
                                                    </Label>
                                                    <Input
                                                        type="number"
                                                        step={
                                                            line.product
                                                                .is_fractional
                                                                ? '0.1'
                                                                : '1'
                                                        }
                                                        min="0.01"
                                                        className="h-7 w-20 font-mono text-xs"
                                                        value={line.quantity}
                                                        onChange={(e) =>
                                                            updateCartQuantity(
                                                                line.product.id,
                                                                e.target.value,
                                                            )
                                                        }
                                                    />
                                                </div>
                                                <div className="font-mono font-bold">
                                                    {formatMoney(
                                                        preview.netTotal,
                                                        currency,
                                                    )}
                                                </div>
                                            </div>
                                        </div>
                                    );
                                })
                            )}
                        </div>

                        <div className="space-y-1">
                            <Label htmlFor="venta_notes" className="text-xs">
                                Observaciones (opcional)
                            </Label>
                            <Textarea
                                id="venta_notes"
                                rows={2}
                                value={notes}
                                onChange={(e) => setNotes(e.target.value)}
                                placeholder="Detalle adicional de la boleta..."
                            />
                        </div>

                        <div className="rounded-lg border border-blue-200 bg-blue-50 px-3 py-2 text-xs text-blue-900">
                            Esta boleta se guardará en estado{' '}
                            <strong>Pendiente de pago</strong> y se enviará
                            automáticamente a <strong>Caja</strong> para su
                            cobro.
                        </div>

                        <div className="rounded-lg border bg-muted/30 p-3">
                            <div className="flex items-center justify-between text-base font-bold">
                                <span>Total final</span>
                                <span className="font-mono text-primary">
                                    {formatMoney(cartTotal, currency)}
                                </span>
                            </div>
                        </div>

                        <Button
                            type="button"
                            className="w-full"
                            disabled={
                                !canSubmit || cart.length === 0 || submitting
                            }
                            onClick={handleEmitReceipt}
                        >
                            {submitting ? (
                                <Loader2 className="size-4 animate-spin" />
                            ) : (
                                <Receipt className="size-4" />
                            )}
                            Generar boleta y enviar a Caja
                        </Button>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
