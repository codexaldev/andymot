import { Link, router, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    Barcode,
    CheckCircle2,
    FileText,
    Loader2,
    Plus,
    Printer,
    Receipt,
    ShoppingBag,
    Trash2,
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
    previewTaxBreakdown,
} from '@/lib/decimal';
import {
    DOCUMENT_TYPE_LABELS,
    PAYMENT_METHOD_LABELS,
    TAX_REGIME_LABELS,
} from '@/lib/labels';
import { index as cashRegistersIndex } from '@/routes/cash-registers';
import { lookup as posLookup } from '@/routes/pos';
import { store as posSalesStore } from '@/routes/pos/sales';
import type {
    BankOption,
    OpenCashRegisterBadge,
    PaymentConditionCode,
    PaymentMethodCode,
    PaymentTermOption,
    PosProductOption,
    QuickClientOption,
    SharedPageProps,
    TaxRegimeCode,
    YapeAccountOption,
} from '@/types';

type PosPageProps = {
    initialProducts: PosProductOption[];
    clients: QuickClientOption[];
    banks: BankOption[];
    yapeAccounts: YapeAccountOption[];
    paymentTerms: PaymentTermOption[];
    openCashRegister: OpenCashRegisterBadge | null;
    canSubmit: boolean;
    canRecordImmediatePayment: boolean;
    maxDiscountPercent: string;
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
    discount_percent: string;
};

const PAYMENT_METHODS: readonly PaymentMethodCode[] = [
    'cash',
    'yape',
    'plin',
    'bank_transfer',
    'card',
];

export default function PosIndex({
    initialProducts,
    clients,
    banks,
    yapeAccounts,
    paymentTerms,
    openCashRegister,
    canSubmit,
    canRecordImmediatePayment,
    maxDiscountPercent,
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

    const [cart, setCart] = useState<CartItem[]>([]);
    const [documentType, setDocumentType] = useState<
        'internal_sale_note' | 'quote' | 'boleta' | 'factura'
    >('internal_sale_note');
    const [clientId, setClientId] = useState<string>(
        clients[0] ? String(clients[0].id) : '',
    );
    const allowsFacturas = taxContext.tax_regime !== 'NRUS';
    const [paymentCondition, setPaymentCondition] =
        useState<PaymentConditionCode>('cash');
    const [paymentTermId, setPaymentTermId] = useState<string>('');
    const [dueDate, setDueDate] = useState<string>('');

    // Immediate payment fields (only for roles authorized to record payments; Vendedor always emits pending)
    const [collectNow, setCollectNow] = useState(canRecordImmediatePayment);
    const [paymentMethod, setPaymentMethod] =
        useState<PaymentMethodCode>('cash');
    const [bankId, setBankId] = useState<string>(
        banks[0] ? String(banks[0].id) : '',
    );
    const [yapeAccountId, setYapeAccountId] = useState<string>(
        yapeAccounts[0] ? String(yapeAccounts[0].id) : '',
    );
    const [referenceNumber, setReferenceNumber] = useState('');
    const [notes, setNotes] = useState('');
    const [submitting, setSubmitting] = useState(false);
    const [serverError, setServerError] = useState<string | null>(null);

    const cartSummary = useMemo(() => {
        let total = '0.00';
        for (const item of cart) {
            const line = calculateDiscountedLinePreview(
                item.quantity || '0',
                item.product.effective_price,
                item.discount_percent || '0',
            );
            total = addTotals(total, line.netTotal);
        }

        const tax = previewTaxBreakdown(
            total,
            taxContext.discriminates_igv ? taxContext.default_igv_rate : 0,
        );

        return {
            ...tax,
            total,
        };
    }, [cart, taxContext.discriminates_igv, taxContext.default_igv_rate]);

    function addProductToCart(product: PosProductOption): void {
        setServerError(null);
        setCart((prev) => {
            const existing = prev.find((c) => c.product.id === product.id);
            if (existing) {
                return prev.map((c) =>
                    c.product.id === product.id
                        ? {
                              ...c,
                              quantity: formatQuantity(
                                  Number(c.quantity || 0) + 1,
                              ),
                          }
                        : c,
                );
            }

            return [
                ...prev,
                {
                    product,
                    quantity: '1',
                    discount_percent: '0',
                },
            ];
        });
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
                setScanHint(
                    `Agregado por código: ${exact.sku} — ${exact.name}`,
                );
                setScanTerm('');
                scanInputRef.current?.focus();
            } else if (list.length === 0) {
                setScanHint(
                    'No se encontraron repuestos activos con ese código o término.',
                );
            }
        } finally {
            setSearching(false);
        }
    }

    function updateCartLine(
        productId: number,
        patch: Partial<Pick<CartItem, 'quantity' | 'discount_percent'>>,
    ): void {
        setCart((prev) =>
            prev.map((item) =>
                item.product.id === productId ? { ...item, ...patch } : item,
            ),
        );
    }

    function removeCartLine(productId: number): void {
        setCart((prev) => prev.filter((item) => item.product.id !== productId));
    }

    function handleCheckout(): void {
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

        const shouldPayNow =
            canRecordImmediatePayment &&
            documentType !== 'quote' &&
            paymentCondition === 'cash' &&
            collectNow &&
            Number(cartSummary.total) > 0;

        const idempotencyKey =
            typeof crypto !== 'undefined' && 'randomUUID' in crypto
                ? crypto.randomUUID()
                : `pos-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;

        router.post(
            posSalesStore.url(),
            {
                ...(isAllBranchesMode && selectedBranchId !== ''
                    ? { branch_id: Number(selectedBranchId) }
                    : {}),
                document_type: documentType,
                client_id: isGenericBoleta ? null : Number(clientId),
                generic_consumer: isGenericBoleta,
                idempotency_key: idempotencyKey,
                payment_condition: paymentCondition,
                payment_term_id:
                    paymentCondition === 'credit' && paymentTermId !== ''
                        ? Number(paymentTermId)
                        : null,
                due_date:
                    paymentCondition === 'credit' && dueDate !== ''
                        ? dueDate
                        : null,
                notes: notes.trim() === '' ? null : notes.trim(),
                items: cart.map((line) => ({
                    product_id: line.product.id,
                    quantity: line.quantity,
                    discount_percent: line.discount_percent || '0',
                })),
                payments: shouldPayNow
                    ? [
                          {
                              payment_method: paymentMethod,
                              bank_id:
                                  paymentMethod === 'bank_transfer' &&
                                  bankId !== ''
                                      ? Number(bankId)
                                      : null,
                              yape_account_id:
                                  (paymentMethod === 'yape' ||
                                      paymentMethod === 'plin') &&
                                  yapeAccountId !== ''
                                      ? Number(yapeAccountId)
                                      : null,
                              amount: cartSummary.total,
                              reference_number:
                                  referenceNumber.trim() === ''
                                      ? null
                                      : referenceNumber.trim(),
                          },
                      ]
                    : [],
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setCart([]);
                    setNotes('');
                    setReferenceNumber('');
                    scanInputRef.current?.focus();
                },
                onError: (errors) => {
                    const firstMsg = Object.values(errors)[0];
                    setServerError(
                        typeof firstMsg === 'string'
                            ? firstMsg
                            : 'No se pudo procesar la venta POS. Revisa el stock disponible y los descuentos.',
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
            title="Punto de Venta (POS)"
            subtitle="Venta rápida de repuestos con escáner USB, control atómico de stock disponible y cobro inmediato"
        >
            {canSubmit && canRecordImmediatePayment && !openCashRegister && (
                <Alert variant="warning">
                    <AlertTriangle />
                    <AlertDescription className="flex flex-wrap items-center justify-between gap-2 text-xs">
                        <span>
                            No hay una caja chica abierta en esta sucursal. Los
                            cobros inmediatos en <strong>Efectivo</strong>{' '}
                            estarán bloqueados hasta abrir caja (Yape, Plin,
                            transferencia y tarjeta siguen disponibles).
                        </span>
                        <Button variant="outline" size="sm" asChild>
                            <Link href={cashRegistersIndex.url()}>
                                Ir a Caja chica
                            </Link>
                        </Button>
                    </AlertDescription>
                </Alert>
            )}

            {/* Last issued POS receipt quick actions */}
            {lastIssued && (
                <Alert variant="success">
                    <CheckCircle2 />
                    <AlertDescription className="flex flex-wrap items-center justify-between gap-2">
                        <span className="text-xs">
                            Último documento emitido:{' '}
                            <strong className="font-mono">
                                {lastIssued.full_number}
                            </strong>{' '}
                            por{' '}
                            <strong className="font-mono">
                                {formatMoney(lastIssued.total, currency)}
                            </strong>
                            .
                        </span>
                        <div className="flex flex-wrap gap-2">
                            <Button variant="outline" size="sm" asChild>
                                <Link href={lastIssued.show_url}>
                                    <FileText className="size-3.5" />
                                    Ver detalle
                                </Link>
                            </Button>
                            <Button variant="outline" size="sm" asChild>
                                <a
                                    href={lastIssued.pdf_a4_url}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                >
                                    <Printer className="size-3.5" />
                                    PDF A4
                                </a>
                            </Button>
                            <Button size="sm" asChild>
                                <a
                                    href={lastIssued.pdf_80mm_url}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                >
                                    <Receipt className="size-3.5" />
                                    Ticket 80 mm
                                </a>
                            </Button>
                        </div>
                    </AlertDescription>
                </Alert>
            )}

            {serverError && (
                <Alert variant="destructive" role="alert">
                    <AlertDescription>{serverError}</AlertDescription>
                </Alert>
            )}

            <div className="grid gap-6 lg:grid-cols-12">
                {/* Left: USB Barcode Scanner + Catalog Grid */}
                <div className="space-y-4 lg:col-span-7">
                    <Card>
                        <CardHeader className="pb-3">
                            <CardTitle className="flex items-center gap-2 text-base">
                                <Barcode className="size-5 text-primary" />
                                Escáner código de barras USB / Buscador rápido
                            </CardTitle>
                            <CardDescription>
                                Escanea el código de barras (o escribe SKU /
                                nombre) y presiona Enter para añadir al carrito.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            <form
                                onSubmit={handleBarcodeSearch}
                                className="flex gap-2"
                            >
                                <Input
                                    ref={scanInputRef}
                                    autoFocus
                                    value={scanTerm}
                                    onChange={(e) =>
                                        setScanTerm(e.target.value)
                                    }
                                    placeholder="Escanear código de barras, SKU o buscar repuesto..."
                                    aria-label="Escanear código de barras o buscar repuesto"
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
                            {scanHint && (
                                <p className="text-xs font-medium text-primary">
                                    {scanHint}
                                </p>
                            )}

                            <div
                                tabIndex={0}
                                role="region"
                                aria-label="Repuestos disponibles en sucursal"
                                className="max-h-[460px] overflow-auto rounded-lg border"
                            >
                                <table className="w-full text-left text-xs">
                                    <thead className="sticky top-0 border-b bg-muted text-muted-foreground uppercase">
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
                                                Disp.
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-3 py-2 text-right"
                                            >
                                                Precio
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-3 py-2 text-right"
                                            >
                                                Añadir
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {products.map((product) => {
                                            const hasStock =
                                                Number(
                                                    product.available_stock,
                                                ) > 0;

                                            return (
                                                <tr key={product.id}>
                                                    <td className="px-3 py-2">
                                                        <p className="font-medium text-foreground">
                                                            {product.name}
                                                        </p>
                                                        <p className="font-mono text-[11px] text-muted-foreground">
                                                            {product.sku}
                                                            {product.barcode
                                                                ? ` · ${product.barcode}`
                                                                : ''}
                                                        </p>
                                                    </td>
                                                    <td className="px-3 py-2 text-right font-mono whitespace-nowrap">
                                                        <Badge
                                                            variant={
                                                                hasStock
                                                                    ? 'success'
                                                                    : 'destructive'
                                                            }
                                                        >
                                                            {formatQuantity(
                                                                product.available_stock,
                                                            )}
                                                        </Badge>
                                                    </td>
                                                    <td className="px-3 py-2 text-right font-mono font-semibold whitespace-nowrap">
                                                        {formatMoney(
                                                            product.effective_price,
                                                            currency,
                                                        )}
                                                    </td>
                                                    <td className="px-3 py-2 text-right">
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="outline"
                                                            className="h-7 px-2"
                                                            onClick={() =>
                                                                addProductToCart(
                                                                    product,
                                                                )
                                                            }
                                                            aria-label={`Agregar ${product.name} al carrito`}
                                                        >
                                                            <Plus className="size-3.5" />
                                                        </Button>
                                                    </td>
                                                </tr>
                                            );
                                        })}
                                    </tbody>
                                </table>
                            </div>
                        </CardContent>
                    </Card>
                </div>

                {/* Right: Document Bar, Cart & Checkout */}
                <div className="space-y-4 lg:col-span-5">
                    <Card>
                        <CardHeader className="pb-3">
                            <CardTitle className="flex items-center justify-between text-base">
                                <span className="flex items-center gap-2">
                                    <ShoppingBag className="size-5 text-primary" />
                                    Carrito POS ({cart.length})
                                </span>
                                <span className="text-xs font-normal text-muted-foreground">
                                    Tope desc.: {maxDiscountPercent}%
                                </span>
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            {/* Quick Document Type Bar */}
                            <div className="space-y-1.5">
                                <Label className="text-xs">
                                    Tipo de documento
                                </Label>
                                <div className="grid grid-cols-2 gap-2">
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant={
                                            documentType ===
                                            'internal_sale_note'
                                                ? 'default'
                                                : 'outline'
                                        }
                                        onClick={() =>
                                            setDocumentType(
                                                'internal_sale_note',
                                            )
                                        }
                                    >
                                        Nota de Venta (NV)
                                    </Button>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant={
                                            documentType === 'quote'
                                                ? 'default'
                                                : 'outline'
                                        }
                                        onClick={() => setDocumentType('quote')}
                                    >
                                        Cotización (COT)
                                    </Button>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant={
                                            documentType === 'boleta'
                                                ? 'default'
                                                : 'outline'
                                        }
                                        onClick={() =>
                                            setDocumentType('boleta')
                                        }
                                    >
                                        Boleta SUNAT (B001)
                                    </Button>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant={
                                            documentType === 'factura'
                                                ? 'default'
                                                : 'outline'
                                        }
                                        disabled={!allowsFacturas}
                                        title={
                                            allowsFacturas
                                                ? 'Emitir Factura electrónica (requiere RUC)'
                                                : 'Bloqueada en régimen NRUS'
                                        }
                                        onClick={() =>
                                            setDocumentType('factura')
                                        }
                                    >
                                        Factura SUNAT (F001)
                                    </Button>
                                </div>
                            </div>

                            {/* Client selector */}
                            <div className="space-y-1">
                                <Label htmlFor="pos_client" className="text-xs">
                                    Cliente{' '}
                                    {documentType === 'boleta'
                                        ? '(genérico permitido hasta S/ 700.00)'
                                        : documentType === 'factura'
                                          ? '(RUC obligatorio) *'
                                          : '*'}
                                </Label>
                                <Select
                                    value={clientId}
                                    onValueChange={setClientId}
                                >
                                    <SelectTrigger
                                        id="pos_client"
                                        className="h-9 text-xs"
                                    >
                                        <SelectValue placeholder="Seleccionar cliente..." />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {documentType === 'boleta' && (
                                            <SelectItem value="generic">
                                                CLIENTES VARIOS — Sin documento
                                                (hasta S/ 700.00)
                                            </SelectItem>
                                        )}
                                        {clients.map((c) => (
                                            <SelectItem
                                                key={c.id}
                                                value={String(c.id)}
                                            >
                                                {c.full_name} (
                                                {
                                                    DOCUMENT_TYPE_LABELS[
                                                        c.document_type
                                                    ]
                                                }{' '}
                                                {c.document_number})
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>

                            {/* Cart items list */}
                            <div className="space-y-2 rounded-lg border p-2.5">
                                {cart.length === 0 ? (
                                    <p className="py-6 text-center text-xs text-muted-foreground">
                                        El carrito está vacío. Escanea o añade
                                        repuestos de la lista.
                                    </p>
                                ) : (
                                    cart.map((line) => {
                                        const preview =
                                            calculateDiscountedLinePreview(
                                                line.quantity || '0',
                                                line.product.effective_price,
                                                line.discount_percent || '0',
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
                                                            {formatMoney(
                                                                line.product
                                                                    .effective_price,
                                                                currency,
                                                            )}{' '}
                                                            · Disp.:{' '}
                                                            {formatQuantity(
                                                                line.product
                                                                    .available_stock,
                                                            )}
                                                        </p>
                                                    </div>
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="icon"
                                                        className="size-6 shrink-0"
                                                        aria-label={`Quitar ${line.product.name}`}
                                                        onClick={() =>
                                                            removeCartLine(
                                                                line.product.id,
                                                            )
                                                        }
                                                    >
                                                        <Trash2 className="size-3.5 text-destructive" />
                                                    </Button>
                                                </div>

                                                <div className="grid grid-cols-3 items-end gap-2">
                                                    <div>
                                                        <Label className="text-[10px]">
                                                            Cant.
                                                        </Label>
                                                        <Input
                                                            type="number"
                                                            step="any"
                                                            min="0.0001"
                                                            className="h-7 font-mono text-xs"
                                                            value={
                                                                line.quantity
                                                            }
                                                            onChange={(e) =>
                                                                updateCartLine(
                                                                    line.product
                                                                        .id,
                                                                    {
                                                                        quantity:
                                                                            e
                                                                                .target
                                                                                .value,
                                                                    },
                                                                )
                                                            }
                                                        />
                                                    </div>
                                                    <div>
                                                        <Label className="text-[10px]">
                                                            Desc. %
                                                        </Label>
                                                        <Input
                                                            type="number"
                                                            step="0.01"
                                                            min="0"
                                                            max="100"
                                                            className="h-7 font-mono text-xs"
                                                            value={
                                                                line.discount_percent
                                                            }
                                                            onChange={(e) =>
                                                                updateCartLine(
                                                                    line.product
                                                                        .id,
                                                                    {
                                                                        discount_percent:
                                                                            e
                                                                                .target
                                                                                .value,
                                                                    },
                                                                )
                                                            }
                                                        />
                                                    </div>
                                                    <div className="text-right font-mono font-bold">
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

                            {/* Branch selector when operating in "Todo" mode */}
                            {isAllBranchesMode &&
                                branchContext &&
                                branchContext.available_branches.length > 0 && (
                                    <div className="space-y-1 rounded-lg border bg-muted/20 p-2.5">
                                        <Label
                                            htmlFor="pos_branch_id"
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
                                                id="pos_branch_id"
                                                className="h-8 text-xs"
                                            >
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
                                    </div>
                                )}

                            {/* Payment condition & immediate payment */}
                            {documentType !== 'quote' && (
                                <div className="space-y-2.5 rounded-lg border bg-muted/20 p-3">
                                    {!canRecordImmediatePayment && (
                                        <p className="rounded-md border border-blue-200 bg-blue-50 px-2.5 py-2 text-xs text-blue-900">
                                            La boleta o recibo de venta se
                                            emitirá como{' '}
                                            <strong>pendiente de cobro</strong>{' '}
                                            para que sea cobrado por{' '}
                                            <strong>Caja</strong>.
                                        </p>
                                    )}
                                    <div className="grid grid-cols-2 gap-2">
                                        <div className="space-y-1">
                                            <Label
                                                htmlFor="pos_cond"
                                                className="text-xs"
                                            >
                                                Condición
                                            </Label>
                                            <Select
                                                value={paymentCondition}
                                                onValueChange={(v) =>
                                                    setPaymentCondition(
                                                        v as PaymentConditionCode,
                                                    )
                                                }
                                            >
                                                <SelectTrigger
                                                    id="pos_cond"
                                                    className="h-8 text-xs"
                                                >
                                                    <SelectValue />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    <SelectItem value="cash">
                                                        Contado
                                                    </SelectItem>
                                                    <SelectItem value="credit">
                                                        Crédito (CxC)
                                                    </SelectItem>
                                                </SelectContent>
                                            </Select>
                                        </div>

                                        {paymentCondition === 'credit' ? (
                                            <div className="space-y-1">
                                                <Label
                                                    htmlFor="pos_term"
                                                    className="text-xs"
                                                >
                                                    Plazo crédito
                                                </Label>
                                                <Select
                                                    value={paymentTermId}
                                                    onValueChange={
                                                        setPaymentTermId
                                                    }
                                                >
                                                    <SelectTrigger
                                                        id="pos_term"
                                                        className="h-8 text-xs"
                                                    >
                                                        <SelectValue placeholder="15 días..." />
                                                    </SelectTrigger>
                                                    <SelectContent>
                                                        {paymentTerms
                                                            .filter(
                                                                (t) =>
                                                                    t.days > 0,
                                                            )
                                                            .map((t) => (
                                                                <SelectItem
                                                                    key={t.id}
                                                                    value={String(
                                                                        t.id,
                                                                    )}
                                                                >
                                                                    {t.name}
                                                                </SelectItem>
                                                            ))}
                                                    </SelectContent>
                                                </Select>
                                            </div>
                                        ) : canRecordImmediatePayment ? (
                                            <div className="space-y-1">
                                                <Label
                                                    htmlFor="pos_pay_method"
                                                    className="text-xs"
                                                >
                                                    Medio de cobro
                                                </Label>
                                                <Select
                                                    value={paymentMethod}
                                                    onValueChange={(v) =>
                                                        setPaymentMethod(
                                                            v as PaymentMethodCode,
                                                        )
                                                    }
                                                >
                                                    <SelectTrigger
                                                        id="pos_pay_method"
                                                        className="h-8 text-xs"
                                                    >
                                                        <SelectValue />
                                                    </SelectTrigger>
                                                    <SelectContent>
                                                        {PAYMENT_METHODS.map(
                                                            (m) => (
                                                                <SelectItem
                                                                    key={m}
                                                                    value={m}
                                                                >
                                                                    {
                                                                        PAYMENT_METHOD_LABELS[
                                                                            m
                                                                        ]
                                                                    }
                                                                </SelectItem>
                                                            ),
                                                        )}
                                                    </SelectContent>
                                                </Select>
                                            </div>
                                        ) : null}
                                    </div>

                                    {paymentCondition === 'credit' && (
                                        <div className="space-y-1">
                                            <Label
                                                htmlFor="pos_due_date"
                                                className="text-xs"
                                            >
                                                Fecha vencimiento (opcional)
                                            </Label>
                                            <Input
                                                id="pos_due_date"
                                                type="date"
                                                className="h-8 text-xs"
                                                value={dueDate}
                                                onChange={(e) =>
                                                    setDueDate(e.target.value)
                                                }
                                            />
                                        </div>
                                    )}

                                    {paymentCondition === 'cash' &&
                                        canRecordImmediatePayment && (
                                            <>
                                                <label className="flex items-center gap-2 text-xs">
                                                    <input
                                                        type="checkbox"
                                                        checked={collectNow}
                                                        onChange={(e) =>
                                                            setCollectNow(
                                                                e.target
                                                                    .checked,
                                                            )
                                                        }
                                                    />
                                                    Registrar cobro completo al
                                                    emitir
                                                </label>

                                                {collectNow &&
                                                    paymentMethod ===
                                                        'bank_transfer' && (
                                                        <Select
                                                            value={bankId}
                                                            onValueChange={
                                                                setBankId
                                                            }
                                                        >
                                                            <SelectTrigger className="h-8 text-xs">
                                                                <SelectValue placeholder="Seleccionar banco..." />
                                                            </SelectTrigger>
                                                            <SelectContent>
                                                                {banks.map(
                                                                    (b) => (
                                                                        <SelectItem
                                                                            key={
                                                                                b.id
                                                                            }
                                                                            value={String(
                                                                                b.id,
                                                                            )}
                                                                        >
                                                                            {
                                                                                b.short_name
                                                                            }{' '}
                                                                            (
                                                                            {
                                                                                b.code
                                                                            }
                                                                            )
                                                                        </SelectItem>
                                                                    ),
                                                                )}
                                                            </SelectContent>
                                                        </Select>
                                                    )}

                                                {collectNow &&
                                                    (paymentMethod === 'yape' ||
                                                        paymentMethod ===
                                                            'plin') && (
                                                        <Select
                                                            value={
                                                                yapeAccountId
                                                            }
                                                            onValueChange={
                                                                setYapeAccountId
                                                            }
                                                        >
                                                            <SelectTrigger className="h-8 text-xs">
                                                                <SelectValue placeholder="Cuenta Yape/Plin..." />
                                                            </SelectTrigger>
                                                            <SelectContent>
                                                                {yapeAccounts.map(
                                                                    (a) => (
                                                                        <SelectItem
                                                                            key={
                                                                                a.id
                                                                            }
                                                                            value={String(
                                                                                a.id,
                                                                            )}
                                                                        >
                                                                            {
                                                                                a.alias
                                                                            }{' '}
                                                                            (
                                                                            {
                                                                                a.phone_number
                                                                            }
                                                                            )
                                                                        </SelectItem>
                                                                    ),
                                                                )}
                                                            </SelectContent>
                                                        </Select>
                                                    )}

                                                {collectNow &&
                                                    paymentMethod !==
                                                        'cash' && (
                                                        <Input
                                                            className="h-8 text-xs"
                                                            value={
                                                                referenceNumber
                                                            }
                                                            onChange={(e) =>
                                                                setReferenceNumber(
                                                                    e.target
                                                                        .value,
                                                                )
                                                            }
                                                            placeholder="N° operación / voucher..."
                                                        />
                                                    )}
                                            </>
                                        )}
                                </div>
                            )}

                            <Textarea
                                rows={2}
                                className="text-xs"
                                value={notes}
                                onChange={(e) => setNotes(e.target.value)}
                                placeholder="Observaciones del comprobante (opcional)..."
                            />

                            {/* Totals preview (decimal.js) */}
                            <div className="space-y-1 rounded-lg border bg-muted/30 p-3 text-xs">
                                <div className="flex justify-between text-[11px] text-muted-foreground">
                                    <span>Régimen</span>
                                    <span>
                                        {
                                            TAX_REGIME_LABELS[
                                                taxContext.tax_regime
                                            ]
                                        }
                                    </span>
                                </div>
                                {taxContext.discriminates_igv && (
                                    <>
                                        <div className="flex justify-between">
                                            <span className="text-muted-foreground">
                                                Op. Gravada (vista previa)
                                            </span>
                                            <span className="font-mono">
                                                {formatMoney(
                                                    cartSummary.base,
                                                    currency,
                                                )}
                                            </span>
                                        </div>
                                        <div className="flex justify-between">
                                            <span className="text-muted-foreground">
                                                IGV (
                                                {taxContext.default_igv_rate}%)
                                            </span>
                                            <span className="font-mono">
                                                {formatMoney(
                                                    cartSummary.tax,
                                                    currency,
                                                )}
                                            </span>
                                        </div>
                                    </>
                                )}
                                <div className="flex justify-between border-t pt-1.5 text-base font-bold">
                                    <span>Total estimado</span>
                                    <span className="font-mono text-primary">
                                        {formatMoney(
                                            cartSummary.total,
                                            currency,
                                        )}
                                    </span>
                                </div>
                            </div>

                            <Button
                                type="button"
                                className="w-full"
                                disabled={
                                    !canSubmit ||
                                    submitting ||
                                    cart.length === 0 ||
                                    clientId === ''
                                }
                                onClick={handleCheckout}
                            >
                                {submitting ? (
                                    <Loader2 className="size-4 animate-spin" />
                                ) : documentType === 'quote' ? (
                                    'Emitir Cotización POS'
                                ) : (
                                    'Emitir Nota de Venta POS'
                                )}
                            </Button>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}
