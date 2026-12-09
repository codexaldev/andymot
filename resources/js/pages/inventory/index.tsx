import { Link, router, useForm, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeftRight,
    Boxes,
    FilterX,
    Lock,
    MapPin,
    Plus,
    Printer,
    Search,
    SlidersHorizontal,
    Tag,
    Trash2,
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
import { Switch } from '@/components/ui/switch';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Textarea } from '@/components/ui/textarea';
import { AppLayout } from '@/layouts/app-layout';
import { formatMoney } from '@/lib/decimal';
import {
    adjust as inventoryAdjust,
    index as inventoryIndex,
    kardex as inventoryKardex,
} from '@/routes/inventory';
import { store as closureStore } from '@/routes/inventory/closures';
import { update as stockSettingsUpdate } from '@/routes/inventory/stocks';
import type {
    BranchStockItem,
    InventoryClosureItem,
    InventoryProductOption,
    PaginatedResponse,
    SharedPageProps,
} from '@/types';

type CategoryOption = {
    id: number;
    name: string;
};

type BranchOption = {
    id: number;
    code: string;
    name: string;
    is_main: boolean;
};

type RecentTransferRow = {
    id: number;
    transfer_number: string;
    source_branch_label: string;
    destination_branch_label: string;
    created_by_name: string;
    items_count: number;
    transferred_at: string;
    receipt_url: string;
};

type InventoryPageProps = {
    stocks: PaginatedResponse<BranchStockItem>;
    closures: InventoryClosureItem[];
    products: InventoryProductOption[];
    categories: CategoryOption[];
    branches: BranchOption[];
    recentTransfers: RecentTransferRow[];
    lastTransferReceipt: {
        id: number;
        transfer_number: string;
        receipt_url: string;
    } | null;
    lowStockCount: number;
    totalInventoryValue?: string | null;
    canAdjust: boolean;
    canTransfer: boolean;
    canManagePrices: boolean;
    canClosePeriod: boolean;
    canViewCosts: boolean;
    filters: {
        search: string;
        category_id: string;
        low_stock: boolean;
    };
};

const MONTHS = [
    { value: '1', label: 'Enero' },
    { value: '2', label: 'Febrero' },
    { value: '3', label: 'Marzo' },
    { value: '4', label: 'Abril' },
    { value: '5', label: 'Mayo' },
    { value: '6', label: 'Junio' },
    { value: '7', label: 'Julio' },
    { value: '8', label: 'Agosto' },
    { value: '9', label: 'Septiembre' },
    { value: '10', label: 'Octubre' },
    { value: '11', label: 'Noviembre' },
    { value: '12', label: 'Diciembre' },
];

export default function InventoryIndex({
    stocks,
    closures,
    products,
    categories,
    branches,
    recentTransfers,
    lastTransferReceipt,
    lowStockCount,
    totalInventoryValue,
    canAdjust,
    canTransfer,
    canManagePrices,
    canClosePeriod,
    canViewCosts,
    filters,
}: InventoryPageProps) {
    const { auth, company, branchContext } = usePage<SharedPageProps>().props;
    const [search, setSearch] = useState(filters.search);
    const [categoryId, setCategoryId] = useState(filters.category_id || 'all');
    const [lowStockOnly, setLowStockOnly] = useState(filters.low_stock);

    const [adjustOpen, setAdjustOpen] = useState(false);
    const [editingStock, setEditingStock] = useState<BranchStockItem | null>(
        null,
    );
    const [closeMonthOpen, setCloseMonthOpen] = useState(false);
    const [pricingStock, setPricingStock] = useState<BranchStockItem | null>(
        null,
    );
    const [transferOpen, setTransferOpen] = useState(false);

    const defaultSourceId = branchContext?.current_branch
        ? String(branchContext.current_branch.id)
        : branches[0]
          ? String(branches[0].id)
          : '';
    const defaultDestId =
        branches.find((b) => String(b.id) !== defaultSourceId)?.id !== undefined
            ? String(branches.find((b) => String(b.id) !== defaultSourceId)?.id)
            : '';

    const priceForm = useForm({
        base_sale_price: '0.00',
        preferential_sale_price: '0.00',
        vip_sale_price: '0.00',
    });

    const transferForm = useForm<{
        source_branch_id: string;
        destination_branch_id: string;
        notes: string;
        items: Array<{ product_id: string; quantity: string }>;
    }>({
        source_branch_id: defaultSourceId,
        destination_branch_id: defaultDestId,
        notes: '',
        items: [
            {
                product_id: products[0] ? String(products[0].id) : '',
                quantity: '1',
            },
        ],
    });

    const now = new Date();

    const adjustForm = useForm({
        product_id: '',
        direction: 'in',
        quantity: '1',
        unit_cost: '',
        document_date: now.toISOString().slice(0, 10),
        reason: '',
    });

    const settingsForm = useForm({
        min_stock: '0.0000',
        bin_location: '',
    });

    const closeForm = useForm({
        year: String(now.getFullYear()),
        month: String(now.getMonth() + 1),
        notes: '',
    });

    function handleFilter(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        router.get(
            inventoryIndex.url(),
            {
                search: search || undefined,
                category_id: categoryId !== 'all' ? categoryId : undefined,
                low_stock: lowStockOnly ? '1' : undefined,
            },
            { preserveState: true, replace: true },
        );
    }

    function handleResetFilters(): void {
        setSearch('');
        setCategoryId('all');
        setLowStockOnly(false);
        router.get(inventoryIndex.url(), {}, { replace: true });
    }

    function openPriceEditor(stock: BranchStockItem): void {
        setPricingStock(stock);
        priceForm.setData({
            base_sale_price: stock.base_sale_price,
            preferential_sale_price: stock.preferential_sale_price,
            vip_sale_price: stock.vip_sale_price,
        });
        priceForm.clearErrors();
    }

    function handlePriceSubmit(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        if (!pricingStock) {
            return;
        }
        priceForm.patch(`/products/${pricingStock.product_id}/prices`, {
            preserveScroll: true,
            onSuccess: () => {
                setPricingStock(null);
            },
        });
    }

    function openTransferDialog(): void {
        transferForm.setData({
            source_branch_id: defaultSourceId,
            destination_branch_id: defaultDestId,
            notes: '',
            items: [
                {
                    product_id: products[0] ? String(products[0].id) : '',
                    quantity: '1',
                },
            ],
        });
        transferForm.clearErrors();
        setTransferOpen(true);
    }

    function handleTransferSubmit(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        transferForm.transform((data) => ({
            source_branch_id: Number(data.source_branch_id),
            destination_branch_id: Number(data.destination_branch_id),
            notes: data.notes.trim() === '' ? null : data.notes.trim(),
            items: data.items
                .filter((line) => line.product_id !== '')
                .map((line) => ({
                    product_id: Number(line.product_id),
                    quantity: line.quantity,
                })),
        }));
        transferForm.post('/inventory/transfers', {
            preserveScroll: true,
            onSuccess: () => {
                setTransferOpen(false);
            },
        });
    }

    function openAdjust(productId?: number): void {
        adjustForm.setData({
            product_id: productId !== undefined ? String(productId) : '',
            direction: 'in',
            quantity: '1',
            unit_cost: '',
            document_date: new Date().toISOString().slice(0, 10),
            reason: '',
        });
        adjustForm.clearErrors();
        setAdjustOpen(true);
    }

    function handleAdjustSubmit(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();

        adjustForm.transform((data) => ({
            ...data,
            product_id: data.product_id === '' ? null : Number(data.product_id),
            unit_cost: data.unit_cost.trim() === '' ? null : data.unit_cost,
        }));

        adjustForm.post(inventoryAdjust.url(), {
            preserveScroll: true,
            onSuccess: () => {
                adjustForm.reset();
                setAdjustOpen(false);
            },
        });
    }

    function openStockSettings(stock: BranchStockItem): void {
        setEditingStock(stock);
        settingsForm.setData({
            min_stock: stock.min_stock,
            bin_location: stock.bin_location,
        });
        settingsForm.clearErrors();
    }

    function handleSettingsSubmit(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();

        if (!editingStock) {
            return;
        }

        settingsForm.put(stockSettingsUpdate.url(editingStock.id), {
            preserveScroll: true,
            onSuccess: () => setEditingStock(null),
        });
    }

    function handleCloseMonthSubmit(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();

        closeForm.transform((data) => ({
            ...data,
            year: Number(data.year),
            month: Number(data.month),
        }));

        closeForm.post(closureStore.url(), {
            preserveScroll: true,
            onSuccess: () => {
                closeForm.reset('notes');
                setCloseMonthOpen(false);
            },
        });
    }

    return (
        <AppLayout
            title="Inventario por sucursal"
            subtitle="Existencias blindadas (Físico / Reservado / Disponible), alertas de stock bajo, ajustes auditados y cierres mensuales"
        >
            {lowStockCount > 0 && (
                <Alert variant="warning">
                    <AlertTriangle />
                    <AlertDescription className="flex flex-wrap items-center justify-between gap-2">
                        <span>
                            Hay <strong>{lowStockCount}</strong> repuesto(s) con
                            stock disponible en o por debajo de su mínimo
                            configurado.
                        </span>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => {
                                setLowStockOnly(true);
                                router.get(
                                    inventoryIndex.url(),
                                    { low_stock: '1' },
                                    { preserveState: true, replace: true },
                                );
                            }}
                        >
                            Ver alertas de stock bajo
                        </Button>
                    </AlertDescription>
                </Alert>
            )}

            <div className="grid gap-4 sm:grid-cols-3">
                <Card>
                    <CardHeader className="pb-2">
                        <CardDescription>
                            Repuestos con existencia
                        </CardDescription>
                        <CardTitle className="font-mono text-2xl tabular-nums">
                            {stocks.total}
                        </CardTitle>
                    </CardHeader>
                </Card>

                <Card>
                    <CardHeader className="pb-2">
                        <CardDescription>Alertas de stock bajo</CardDescription>
                        <CardTitle className="font-mono text-2xl tabular-nums">
                            {lowStockCount}
                        </CardTitle>
                    </CardHeader>
                </Card>

                {canViewCosts && totalInventoryValue !== undefined && (
                    <Card>
                        <CardHeader className="pb-2">
                            <CardDescription>
                                Valorización CPP (stock físico)
                            </CardDescription>
                            <CardTitle className="font-mono text-2xl tabular-nums">
                                {formatMoney(
                                    totalInventoryValue ?? '0.00',
                                    company.currency_symbol,
                                )}
                            </CardTitle>
                        </CardHeader>
                    </Card>
                )}
            </div>

            {lastTransferReceipt && (
                <Alert variant="success">
                    <AlertDescription className="flex flex-wrap items-center justify-between gap-2">
                        <span>
                            Boleta de traslado{' '}
                            <strong className="font-mono">
                                #{lastTransferReceipt.transfer_number}
                            </strong>{' '}
                            generada y registrada en auditoría.
                        </span>
                        <Button size="sm" variant="outline" asChild>
                            <a
                                href={lastTransferReceipt.receipt_url}
                                target="_blank"
                                rel="noreferrer"
                            >
                                <Printer className="size-4" />
                                Ver / Imprimir boleta
                            </a>
                        </Button>
                    </AlertDescription>
                </Alert>
            )}

            <Tabs defaultValue="stocks">
                <TabsList
                    aria-label="Secciones de inventario"
                    className="flex-nowrap overflow-x-auto"
                >
                    <TabsTrigger
                        value="stocks"
                        className="border-b-2 border-transparent data-[state=active]:border-primary"
                    >
                        <Boxes className="size-4" />
                        Existencias ({stocks.total})
                    </TabsTrigger>
                    <TabsTrigger
                        value="transfers"
                        className="border-b-2 border-transparent data-[state=active]:border-primary"
                    >
                        <ArrowLeftRight className="size-4" />
                        Traslados ({recentTransfers.length})
                    </TabsTrigger>
                    <TabsTrigger
                        value="closures"
                        className="border-b-2 border-transparent data-[state=active]:border-primary"
                    >
                        <Lock className="size-4" />
                        Cierres mensuales ({closures.length})
                    </TabsTrigger>
                </TabsList>

                <TabsContent value="stocks">
                    <Card>
                        <CardHeader className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div className="space-y-1">
                                <CardTitle className="flex items-center gap-2">
                                    <Boxes className="size-5 text-primary" />
                                    Existencias blindadas
                                </CardTitle>
                                <CardDescription>
                                    Disponible = Físico − Reservado (columna
                                    generada STORED con protección contra
                                    negativos).
                                </CardDescription>
                            </div>
                            <div className="flex flex-wrap gap-2">
                                <Button variant="outline" asChild>
                                    <Link href={inventoryKardex.url()}>
                                        <ArrowLeftRight className="size-4" />
                                        Ver Kardex
                                    </Link>
                                </Button>
                                {canTransfer && (
                                    <Button
                                        type="button"
                                        variant="secondary"
                                        onClick={openTransferDialog}
                                    >
                                        <ArrowLeftRight className="size-4" />
                                        Trasladar entre sedes
                                    </Button>
                                )}
                                {auth.can.adjust_inventory && (
                                    <Button
                                        type="button"
                                        onClick={() => openAdjust()}
                                        disabled={!canAdjust}
                                    >
                                        <SlidersHorizontal className="size-4" />
                                        Ajuste manual
                                    </Button>
                                )}
                            </div>
                        </CardHeader>

                        <CardContent className="space-y-5">
                            <search>
                                <form
                                    onSubmit={handleFilter}
                                    className="grid gap-3 rounded-lg border bg-muted/30 p-4 sm:grid-cols-4"
                                >
                                    <div className="space-y-1">
                                        <Label htmlFor="inv_search">
                                            Buscar producto
                                        </Label>
                                        <Input
                                            id="inv_search"
                                            type="search"
                                            placeholder="Nombre, SKU, OEM o anaquel..."
                                            value={search}
                                            onChange={(e) =>
                                                setSearch(e.target.value)
                                            }
                                        />
                                    </div>

                                    <div className="space-y-1">
                                        <Label htmlFor="inv_category">
                                            Sección / Categoría
                                        </Label>
                                        <Select
                                            value={categoryId}
                                            onValueChange={setCategoryId}
                                        >
                                            <SelectTrigger id="inv_category">
                                                <SelectValue placeholder="Todas las secciones" />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="all">
                                                    Todas las secciones
                                                </SelectItem>
                                                {categories.map((cat) => (
                                                    <SelectItem
                                                        key={cat.id}
                                                        value={String(cat.id)}
                                                    >
                                                        {cat.name}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    </div>

                                    <div className="flex items-end pb-1">
                                        <div className="flex items-center gap-2">
                                            <Switch
                                                id="inv_low_stock"
                                                checked={lowStockOnly}
                                                onCheckedChange={
                                                    setLowStockOnly
                                                }
                                            />
                                            <Label htmlFor="inv_low_stock">
                                                Solo alertas de stock bajo
                                            </Label>
                                        </div>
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
                                aria-labelledby="inventory-stocks-caption"
                                className="overflow-x-auto rounded-lg border"
                            >
                                <table className="w-full text-left text-sm">
                                    <caption
                                        id="inventory-stocks-caption"
                                        className="sr-only"
                                    >
                                        Existencias de repuestos por sucursal
                                    </caption>
                                    <thead className="border-b bg-muted/50 text-xs text-muted-foreground uppercase">
                                        <tr>
                                            <th
                                                scope="col"
                                                className="px-4 py-3"
                                            >
                                                Repuesto
                                            </th>
                                            {branchContext?.is_global && (
                                                <th
                                                    scope="col"
                                                    className="px-4 py-3"
                                                >
                                                    Sucursal
                                                </th>
                                            )}
                                            <th
                                                scope="col"
                                                className="px-4 py-3 text-right"
                                            >
                                                Físico
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-4 py-3 text-right"
                                            >
                                                Reservado
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-4 py-3 text-right"
                                            >
                                                Tarifas (Normal / Pref. / VIP)
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-4 py-3 text-right"
                                            >
                                                Disponible
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-4 py-3"
                                            >
                                                Mín. / Anaquel
                                            </th>
                                            {canViewCosts && (
                                                <th
                                                    scope="col"
                                                    className="px-4 py-3 text-right"
                                                >
                                                    CPP / Valor
                                                </th>
                                            )}
                                            <th
                                                scope="col"
                                                className="px-4 py-3 text-right"
                                            >
                                                Acciones
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {stocks.data.length === 0 ? (
                                            <tr>
                                                <td
                                                    colSpan={
                                                        6 +
                                                        (branchContext?.is_global
                                                            ? 1
                                                            : 0) +
                                                        (canViewCosts ? 1 : 0)
                                                    }
                                                    className="px-4 py-8 text-center text-muted-foreground"
                                                >
                                                    No hay existencias
                                                    registradas para los filtros
                                                    actuales.
                                                </td>
                                            </tr>
                                        ) : (
                                            stocks.data.map((stock) => (
                                                <tr key={stock.id}>
                                                    <td className="px-4 py-3">
                                                        <div className="flex flex-wrap items-center gap-1.5">
                                                            <span className="font-mono text-xs font-semibold">
                                                                {stock.sku}
                                                            </span>
                                                            <Badge
                                                                variant="outline"
                                                                className="font-mono text-[11px]"
                                                            >
                                                                {
                                                                    stock.sunat_unit_code
                                                                }
                                                            </Badge>
                                                            {stock.is_low_stock && (
                                                                <Badge variant="destructive">
                                                                    Stock bajo
                                                                </Badge>
                                                            )}
                                                        </div>
                                                        <p className="text-sm font-medium">
                                                            {stock.product_name}
                                                        </p>
                                                    </td>
                                                    {branchContext?.is_global && (
                                                        <td className="px-4 py-3 text-xs text-muted-foreground">
                                                            {stock.branch_code}{' '}
                                                            —{' '}
                                                            {stock.branch_name}
                                                        </td>
                                                    )}
                                                    <td className="px-4 py-3 text-right font-mono text-xs tabular-nums">
                                                        {stock.physical_stock}
                                                    </td>
                                                    <td className="px-4 py-3 text-right font-mono text-xs text-muted-foreground tabular-nums">
                                                        {stock.reserved_stock}
                                                    </td>
                                                    <td className="px-4 py-3 text-right font-mono text-[11px] whitespace-nowrap tabular-nums">
                                                        <p className="font-semibold text-foreground">
                                                            N:{' '}
                                                            {formatMoney(
                                                                stock.base_sale_price,
                                                                company.currency_symbol,
                                                            )}
                                                        </p>
                                                        <p className="text-blue-700">
                                                            P:{' '}
                                                            {formatMoney(
                                                                stock.preferential_sale_price,
                                                                company.currency_symbol,
                                                            )}
                                                        </p>
                                                        <p className="text-emerald-700">
                                                            V:{' '}
                                                            {formatMoney(
                                                                stock.vip_sale_price,
                                                                company.currency_symbol,
                                                            )}
                                                        </p>
                                                    </td>
                                                    <td className="px-4 py-3 text-right font-mono text-sm font-semibold tabular-nums">
                                                        {stock.available_stock}
                                                    </td>
                                                    <td className="px-4 py-3 text-xs">
                                                        <p className="font-mono tabular-nums">
                                                            Mín.:{' '}
                                                            {stock.min_stock}
                                                        </p>
                                                        {stock.bin_location && (
                                                            <p className="inline-flex items-center gap-1 text-muted-foreground">
                                                                <MapPin className="size-3" />
                                                                {
                                                                    stock.bin_location
                                                                }
                                                            </p>
                                                        )}
                                                    </td>
                                                    {canViewCosts && (
                                                        <td className="px-4 py-3 text-right font-mono text-xs whitespace-nowrap tabular-nums">
                                                            <p>
                                                                CPP:{' '}
                                                                {
                                                                    company.currency_symbol
                                                                }{' '}
                                                                {stock.average_cost ??
                                                                    '0.0000'}
                                                            </p>
                                                            <p className="text-muted-foreground">
                                                                Val.:{' '}
                                                                {formatMoney(
                                                                    stock.total_value ??
                                                                        '0.00',
                                                                    company.currency_symbol,
                                                                )}
                                                            </p>
                                                        </td>
                                                    )}
                                                    <td className="px-4 py-3 text-right">
                                                        <div className="flex justify-end gap-1.5">
                                                            {canManagePrices && (
                                                                <Button
                                                                    type="button"
                                                                    variant="outline"
                                                                    size="sm"
                                                                    onClick={() =>
                                                                        openPriceEditor(
                                                                            stock,
                                                                        )
                                                                    }
                                                                >
                                                                    <Tag className="size-3.5" />
                                                                    Precios
                                                                </Button>
                                                            )}
                                                            <Button
                                                                variant="outline"
                                                                size="sm"
                                                                asChild
                                                            >
                                                                <Link
                                                                    href={inventoryKardex.url(
                                                                        {
                                                                            query: {
                                                                                product_id:
                                                                                    stock.product_id,
                                                                            },
                                                                        },
                                                                    )}
                                                                >
                                                                    Kardex
                                                                </Link>
                                                            </Button>
                                                            {canAdjust && (
                                                                <>
                                                                    <Button
                                                                        type="button"
                                                                        variant="ghost"
                                                                        size="sm"
                                                                        onClick={() =>
                                                                            openAdjust(
                                                                                stock.product_id,
                                                                            )
                                                                        }
                                                                    >
                                                                        Ajustar
                                                                    </Button>
                                                                    <Button
                                                                        type="button"
                                                                        variant="ghost"
                                                                        size="sm"
                                                                        onClick={() =>
                                                                            openStockSettings(
                                                                                stock,
                                                                            )
                                                                        }
                                                                    >
                                                                        Anaquel
                                                                    </Button>
                                                                </>
                                                            )}
                                                        </div>
                                                    </td>
                                                </tr>
                                            ))
                                        )}
                                    </tbody>
                                </table>
                            </div>

                            {stocks.last_page > 1 && (
                                <div className="flex flex-wrap items-center justify-between gap-2 text-xs text-muted-foreground">
                                    <span>
                                        Mostrando {stocks.from ?? 0}–
                                        {stocks.to ?? 0} de {stocks.total}{' '}
                                        registros
                                    </span>
                                    <div className="flex flex-wrap gap-1">
                                        {stocks.links.map((link, index) =>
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
                                                            .replace(
                                                                '&laquo;',
                                                                '«',
                                                            )
                                                            .replace(
                                                                '&raquo;',
                                                                '»',
                                                            )}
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
                                                        .replace(
                                                            '&raquo;',
                                                            '»',
                                                        )}
                                                </Button>
                                            ),
                                        )}
                                    </div>
                                </div>
                            )}
                        </CardContent>
                    </Card>
                </TabsContent>

                <TabsContent value="transfers">
                    <Card>
                        <CardHeader className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <CardTitle className="flex items-center gap-2">
                                    <ArrowLeftRight className="size-5 text-primary" />
                                    Boletas de traslado entre sedes
                                </CardTitle>
                                <CardDescription>
                                    Historial de traslados atómicos entre sedes
                                    con boleta imprimible.
                                </CardDescription>
                            </div>
                            {canTransfer && (
                                <Button
                                    type="button"
                                    onClick={openTransferDialog}
                                >
                                    <Plus className="size-4" />
                                    Nuevo traslado
                                </Button>
                            )}
                        </CardHeader>
                        <CardContent>
                            <div className="overflow-x-auto rounded-lg border">
                                <table className="w-full text-left text-sm">
                                    <thead className="border-b bg-muted/50 text-xs text-muted-foreground uppercase">
                                        <tr>
                                            <th className="px-4 py-3">
                                                N° Boleta
                                            </th>
                                            <th className="px-4 py-3">
                                                Origen → Destino
                                            </th>
                                            <th className="px-4 py-3">
                                                Responsable
                                            </th>
                                            <th className="px-4 py-3">
                                                Fecha y hora
                                            </th>
                                            <th className="px-4 py-3 text-right">
                                                Boleta
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {recentTransfers.length === 0 ? (
                                            <tr>
                                                <td
                                                    colSpan={5}
                                                    className="px-4 py-8 text-center text-muted-foreground"
                                                >
                                                    No hay traslados registrados
                                                    todavía.
                                                </td>
                                            </tr>
                                        ) : (
                                            recentTransfers.map((tr) => (
                                                <tr key={tr.id}>
                                                    <td className="px-4 py-3 font-mono font-semibold">
                                                        #{tr.transfer_number}
                                                    </td>
                                                    <td className="px-4 py-3 text-xs">
                                                        <span className="font-medium">
                                                            {
                                                                tr.source_branch_label
                                                            }
                                                        </span>{' '}
                                                        →{' '}
                                                        <span className="font-medium">
                                                            {
                                                                tr.destination_branch_label
                                                            }
                                                        </span>{' '}
                                                        ({tr.items_count}{' '}
                                                        ítem(s))
                                                    </td>
                                                    <td className="px-4 py-3 text-xs">
                                                        {tr.created_by_name}
                                                    </td>
                                                    <td className="px-4 py-3 font-mono text-xs text-muted-foreground">
                                                        {tr.transferred_at}
                                                    </td>
                                                    <td className="px-4 py-3 text-right">
                                                        <Button
                                                            size="sm"
                                                            variant="outline"
                                                            asChild
                                                        >
                                                            <a
                                                                href={
                                                                    tr.receipt_url
                                                                }
                                                                target="_blank"
                                                                rel="noreferrer"
                                                            >
                                                                <Printer className="size-3.5" />
                                                                Ver boleta
                                                            </a>
                                                        </Button>
                                                    </td>
                                                </tr>
                                            ))
                                        )}
                                    </tbody>
                                </table>
                            </div>
                        </CardContent>
                    </Card>
                </TabsContent>

                <TabsContent value="closures">
                    <Card>
                        <CardHeader className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div className="space-y-1">
                                <CardTitle className="flex items-center gap-2">
                                    <Lock className="size-5 text-primary" />
                                    Cierres mensuales de inventario
                                </CardTitle>
                                <CardDescription>
                                    Un cierre mensual bloquea movimientos
                                    retroactivos y compras con fecha igual o
                                    anterior al cierre en esta sucursal.
                                </CardDescription>
                            </div>
                            {auth.can.close_inventory_period && (
                                <Button
                                    type="button"
                                    onClick={() => setCloseMonthOpen(true)}
                                    disabled={!canClosePeriod}
                                >
                                    <Lock className="size-4" />
                                    Cerrar mes
                                </Button>
                            )}
                        </CardHeader>
                        <CardContent>
                            <div
                                tabIndex={0}
                                role="region"
                                aria-labelledby="inventory-closures-caption"
                                className="overflow-x-auto rounded-lg border"
                            >
                                <table className="w-full text-left text-sm">
                                    <caption
                                        id="inventory-closures-caption"
                                        className="sr-only"
                                    >
                                        Historial de cierres mensuales de
                                        inventario
                                    </caption>
                                    <thead className="border-b bg-muted/50 text-xs text-muted-foreground uppercase">
                                        <tr>
                                            <th
                                                scope="col"
                                                className="px-4 py-3"
                                            >
                                                Periodo
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-4 py-3"
                                            >
                                                Bloqueado hasta
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-4 py-3"
                                            >
                                                Sucursal
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-4 py-3"
                                            >
                                                Ejecutado por
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-4 py-3"
                                            >
                                                Fecha cierre
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-4 py-3"
                                            >
                                                Notas
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {closures.length === 0 ? (
                                            <tr>
                                                <td
                                                    colSpan={6}
                                                    className="px-4 py-8 text-center text-muted-foreground"
                                                >
                                                    Aún no se registran cierres
                                                    mensuales para esta
                                                    sucursal.
                                                </td>
                                            </tr>
                                        ) : (
                                            closures.map((closure) => (
                                                <tr key={closure.id}>
                                                    <td className="px-4 py-3 font-mono text-xs font-semibold">
                                                        {String(
                                                            closure.month,
                                                        ).padStart(2, '0')}
                                                        /{closure.year}
                                                    </td>
                                                    <td className="px-4 py-3 font-mono text-xs">
                                                        {
                                                            closure.closed_through_date
                                                        }
                                                    </td>
                                                    <td className="px-4 py-3 text-xs">
                                                        {closure.branch_code} —{' '}
                                                        {closure.branch_name}
                                                    </td>
                                                    <td className="px-4 py-3 text-xs">
                                                        {closure.closed_by_name}
                                                    </td>
                                                    <td className="px-4 py-3 font-mono text-xs text-muted-foreground">
                                                        {closure.closed_at}
                                                    </td>
                                                    <td className="px-4 py-3 text-xs text-muted-foreground">
                                                        {closure.notes || '—'}
                                                    </td>
                                                </tr>
                                            ))
                                        )}
                                    </tbody>
                                </table>
                            </div>
                        </CardContent>
                    </Card>
                </TabsContent>
            </Tabs>

            {/* Manual Stock Adjustment Dialog */}
            <Dialog open={adjustOpen} onOpenChange={setAdjustOpen}>
                <DialogContent className="sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>Ajuste manual de inventario</DialogTitle>
                        <DialogDescription>
                            Exclusivo de administración/jefatura. Genera un
                            asiento inmutable en Kardex y registro auditado con
                            motivo obligatorio.
                        </DialogDescription>
                    </DialogHeader>
                    <form
                        onSubmit={handleAdjustSubmit}
                        className="space-y-4"
                        noValidate
                    >
                        <div className="space-y-1.5">
                            <Label htmlFor="adj_product">
                                Repuesto{' '}
                                <span
                                    aria-hidden="true"
                                    className="text-destructive"
                                >
                                    *
                                </span>
                            </Label>
                            <Select
                                value={adjustForm.data.product_id}
                                onValueChange={(value) =>
                                    adjustForm.setData('product_id', value)
                                }
                            >
                                <SelectTrigger id="adj_product">
                                    <SelectValue placeholder="Seleccionar repuesto..." />
                                </SelectTrigger>
                                <SelectContent>
                                    {products.map((product) => (
                                        <SelectItem
                                            key={product.id}
                                            value={String(product.id)}
                                        >
                                            {product.sku} — {product.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError
                                message={adjustForm.errors.product_id}
                            />
                        </div>

                        <div className="grid gap-4 sm:grid-cols-3">
                            <div className="space-y-1.5">
                                <Label htmlFor="adj_direction">
                                    Tipo de ajuste{' '}
                                    <span
                                        aria-hidden="true"
                                        className="text-destructive"
                                    >
                                        *
                                    </span>
                                </Label>
                                <Select
                                    value={adjustForm.data.direction}
                                    onValueChange={(value) =>
                                        adjustForm.setData('direction', value)
                                    }
                                >
                                    <SelectTrigger id="adj_direction">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="in">
                                            Ingreso (+)
                                        </SelectItem>
                                        <SelectItem value="out">
                                            Salida (−)
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="adj_quantity">
                                    Cantidad{' '}
                                    <span
                                        aria-hidden="true"
                                        className="text-destructive"
                                    >
                                        *
                                    </span>
                                </Label>
                                <Input
                                    id="adj_quantity"
                                    name="quantity"
                                    type="text"
                                    inputMode="decimal"
                                    value={adjustForm.data.quantity}
                                    onChange={(e) =>
                                        adjustForm.setData(
                                            'quantity',
                                            e.target.value,
                                        )
                                    }
                                    required
                                    aria-invalid={Boolean(
                                        adjustForm.errors.quantity,
                                    )}
                                />
                                <InputError
                                    message={adjustForm.errors.quantity}
                                />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="adj_date">Fecha doc.</Label>
                                <Input
                                    id="adj_date"
                                    name="document_date"
                                    type="date"
                                    value={adjustForm.data.document_date}
                                    onChange={(e) =>
                                        adjustForm.setData(
                                            'document_date',
                                            e.target.value,
                                        )
                                    }
                                />
                            </div>
                        </div>

                        {adjustForm.data.direction === 'in' && (
                            <div className="space-y-1.5">
                                <Label htmlFor="adj_unit_cost">
                                    Costo unitario ({company.currency_symbol}{' '}
                                    opcional — usa CPP actual si queda vacío)
                                </Label>
                                <Input
                                    id="adj_unit_cost"
                                    name="unit_cost"
                                    type="text"
                                    inputMode="decimal"
                                    value={adjustForm.data.unit_cost}
                                    onChange={(e) =>
                                        adjustForm.setData(
                                            'unit_cost',
                                            e.target.value,
                                        )
                                    }
                                    placeholder="Ej. 18.5000"
                                    aria-invalid={Boolean(
                                        adjustForm.errors.unit_cost,
                                    )}
                                />
                                <InputError
                                    message={adjustForm.errors.unit_cost}
                                />
                            </div>
                        )}

                        <div className="space-y-1.5">
                            <Label htmlFor="adj_reason">
                                Motivo obligatorio{' '}
                                <span
                                    aria-hidden="true"
                                    className="text-destructive"
                                >
                                    *
                                </span>
                            </Label>
                            <Textarea
                                id="adj_reason"
                                name="reason"
                                rows={3}
                                value={adjustForm.data.reason}
                                onChange={(e) =>
                                    adjustForm.setData('reason', e.target.value)
                                }
                                placeholder="Ej. Inventario físico mensual: diferencia detectada en anaquel B1-MOT..."
                                required
                                aria-invalid={Boolean(adjustForm.errors.reason)}
                            />
                            <InputError message={adjustForm.errors.reason} />
                        </div>

                        <DialogFooter>
                            <DialogClose asChild>
                                <Button type="button" variant="outline">
                                    Cancelar
                                </Button>
                            </DialogClose>
                            <Button
                                type="submit"
                                disabled={adjustForm.processing}
                            >
                                {adjustForm.processing
                                    ? 'Registrando...'
                                    : 'Registrar ajuste'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Stock Settings (Min Stock & Bin Location) Dialog */}
            <Dialog
                open={editingStock !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setEditingStock(null);
                    }
                }}
            >
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>
                            Stock mínimo y ubicación ({editingStock?.sku})
                        </DialogTitle>
                        <DialogDescription>
                            Define el umbral de alerta y el anaquel físico en la
                            sucursal activa.
                        </DialogDescription>
                    </DialogHeader>
                    <form
                        onSubmit={handleSettingsSubmit}
                        className="space-y-4"
                        noValidate
                    >
                        <div className="space-y-1.5">
                            <Label htmlFor="st_min_stock">Stock mínimo</Label>
                            <Input
                                id="st_min_stock"
                                name="min_stock"
                                type="text"
                                inputMode="decimal"
                                value={settingsForm.data.min_stock}
                                onChange={(e) =>
                                    settingsForm.setData(
                                        'min_stock',
                                        e.target.value,
                                    )
                                }
                                required
                                aria-invalid={Boolean(
                                    settingsForm.errors.min_stock,
                                )}
                            />
                            <InputError
                                message={settingsForm.errors.min_stock}
                            />
                        </div>
                        <div className="space-y-1.5">
                            <Label htmlFor="st_bin">
                                Ubicación / Anaquel (opcional)
                            </Label>
                            <Input
                                id="st_bin"
                                name="bin_location"
                                value={settingsForm.data.bin_location}
                                onChange={(e) =>
                                    settingsForm.setData(
                                        'bin_location',
                                        e.target.value,
                                    )
                                }
                                placeholder="A1-LUB"
                                aria-invalid={Boolean(
                                    settingsForm.errors.bin_location,
                                )}
                            />
                            <InputError
                                message={settingsForm.errors.bin_location}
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
                                disabled={settingsForm.processing}
                            >
                                Guardar
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Close Inventory Month Dialog */}
            <Dialog open={closeMonthOpen} onOpenChange={setCloseMonthOpen}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Cerrar mes de inventario</DialogTitle>
                        <DialogDescription>
                            Bloqueará nuevos movimientos y compras con fecha de
                            documento anterior o igual al último día del mes
                            cerrado en la sucursal activa.
                        </DialogDescription>
                    </DialogHeader>
                    <form
                        onSubmit={handleCloseMonthSubmit}
                        className="space-y-4"
                        noValidate
                    >
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label htmlFor="close_year">Año</Label>
                                <Input
                                    id="close_year"
                                    name="year"
                                    type="text"
                                    inputMode="numeric"
                                    value={closeForm.data.year}
                                    onChange={(e) =>
                                        closeForm.setData(
                                            'year',
                                            e.target.value.replace(/\D/g, ''),
                                        )
                                    }
                                    required
                                    aria-invalid={Boolean(
                                        closeForm.errors.year,
                                    )}
                                />
                                <InputError message={closeForm.errors.year} />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="close_month">Mes</Label>
                                <Select
                                    value={closeForm.data.month}
                                    onValueChange={(value) =>
                                        closeForm.setData('month', value)
                                    }
                                >
                                    <SelectTrigger id="close_month">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {MONTHS.map((m) => (
                                            <SelectItem
                                                key={m.value}
                                                value={m.value}
                                            >
                                                {m.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={closeForm.errors.month} />
                            </div>
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="close_notes">Notas</Label>
                            <Textarea
                                id="close_notes"
                                name="notes"
                                rows={2}
                                value={closeForm.data.notes}
                                onChange={(e) =>
                                    closeForm.setData('notes', e.target.value)
                                }
                                placeholder="Conciliación mensual aprobada..."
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
                                disabled={closeForm.processing}
                            >
                                {closeForm.processing
                                    ? 'Cerrando...'
                                    : 'Confirmar cierre'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
            {/* Admin-only 3-Price Tier Dialog */}
            <Dialog
                open={pricingStock !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setPricingStock(null);
                    }
                }}
            >
                <DialogContent>
                    <form onSubmit={handlePriceSubmit} className="space-y-4">
                        <DialogHeader>
                            <DialogTitle>
                                Editar 3 tarifas — {pricingStock?.product_name}
                            </DialogTitle>
                            <DialogDescription>
                                Tarifas fijas en totales finales directos (sin
                                IGV). Solo el Administrador puede modificarlas.
                            </DialogDescription>
                        </DialogHeader>

                        <div className="grid gap-3 sm:grid-cols-3">
                            <div className="space-y-1.5">
                                <Label htmlFor="tier_normal">
                                    Precio Normal ({company.currency_symbol})
                                </Label>
                                <Input
                                    id="tier_normal"
                                    type="text"
                                    inputMode="decimal"
                                    required
                                    value={priceForm.data.base_sale_price}
                                    onChange={(e) =>
                                        priceForm.setData(
                                            'base_sale_price',
                                            e.target.value,
                                        )
                                    }
                                />
                                <InputError
                                    message={priceForm.errors.base_sale_price}
                                />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="tier_pref">
                                    Precio Preferencial (
                                    {company.currency_symbol})
                                </Label>
                                <Input
                                    id="tier_pref"
                                    type="text"
                                    inputMode="decimal"
                                    required
                                    value={
                                        priceForm.data.preferential_sale_price
                                    }
                                    onChange={(e) =>
                                        priceForm.setData(
                                            'preferential_sale_price',
                                            e.target.value,
                                        )
                                    }
                                />
                                <InputError
                                    message={
                                        priceForm.errors.preferential_sale_price
                                    }
                                />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="tier_vip">
                                    Precio VIP ({company.currency_symbol})
                                </Label>
                                <Input
                                    id="tier_vip"
                                    type="text"
                                    inputMode="decimal"
                                    required
                                    value={priceForm.data.vip_sale_price}
                                    onChange={(e) =>
                                        priceForm.setData(
                                            'vip_sale_price',
                                            e.target.value,
                                        )
                                    }
                                />
                                <InputError
                                    message={priceForm.errors.vip_sale_price}
                                />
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
                                disabled={priceForm.processing}
                            >
                                {priceForm.processing
                                    ? 'Guardando...'
                                    : 'Guardar precios'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Inter-Branch Stock Transfer Dialog */}
            <Dialog open={transferOpen} onOpenChange={setTransferOpen}>
                <DialogContent className="max-w-xl">
                    <form onSubmit={handleTransferSubmit} className="space-y-4">
                        <DialogHeader>
                            <DialogTitle>
                                Traslado de stock entre sedes
                            </DialogTitle>
                            <DialogDescription>
                                Descuenta stock de la sede origen, ingresa en la
                                sede destino y genera automáticamente una Boleta
                                de Traslado auditable.
                            </DialogDescription>
                        </DialogHeader>

                        <div className="grid gap-3 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label htmlFor="tr_source">Sede origen</Label>
                                <Select
                                    value={transferForm.data.source_branch_id}
                                    onValueChange={(val) =>
                                        transferForm.setData(
                                            'source_branch_id',
                                            val,
                                        )
                                    }
                                >
                                    <SelectTrigger id="tr_source">
                                        <SelectValue placeholder="Seleccionar origen" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {branches.map((b) => (
                                            <SelectItem
                                                key={b.id}
                                                value={String(b.id)}
                                            >
                                                {b.code} — {b.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError
                                    message={
                                        transferForm.errors.source_branch_id
                                    }
                                />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="tr_dest">Sede destino</Label>
                                <Select
                                    value={
                                        transferForm.data.destination_branch_id
                                    }
                                    onValueChange={(val) =>
                                        transferForm.setData(
                                            'destination_branch_id',
                                            val,
                                        )
                                    }
                                >
                                    <SelectTrigger id="tr_dest">
                                        <SelectValue placeholder="Seleccionar destino" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {branches.map((b) => (
                                            <SelectItem
                                                key={b.id}
                                                value={String(b.id)}
                                            >
                                                {b.code} — {b.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError
                                    message={
                                        transferForm.errors
                                            .destination_branch_id
                                    }
                                />
                            </div>
                        </div>

                        <div className="space-y-2">
                            <div className="flex items-center justify-between">
                                <Label>Productos a trasladar</Label>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    onClick={() =>
                                        transferForm.setData('items', [
                                            ...transferForm.data.items,
                                            {
                                                product_id: products[0]
                                                    ? String(products[0].id)
                                                    : '',
                                                quantity: '1',
                                            },
                                        ])
                                    }
                                >
                                    <Plus className="size-3.5" />
                                    Agregar producto
                                </Button>
                            </div>
                            <div className="space-y-2">
                                {transferForm.data.items.map((line, idx) => (
                                    <div
                                        key={idx}
                                        className="grid grid-cols-12 items-center gap-2"
                                    >
                                        <div className="col-span-8">
                                            <Select
                                                value={line.product_id}
                                                onValueChange={(val) => {
                                                    const next = [
                                                        ...transferForm.data
                                                            .items,
                                                    ];
                                                    next[idx] = {
                                                        ...next[idx],
                                                        product_id: val,
                                                    };
                                                    transferForm.setData(
                                                        'items',
                                                        next,
                                                    );
                                                }}
                                            >
                                                <SelectTrigger className="h-9 text-xs">
                                                    <SelectValue placeholder="Producto..." />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    {products.map((p) => (
                                                        <SelectItem
                                                            key={p.id}
                                                            value={String(p.id)}
                                                        >
                                                            {p.sku} — {p.name}
                                                        </SelectItem>
                                                    ))}
                                                </SelectContent>
                                            </Select>
                                        </div>
                                        <div className="col-span-3">
                                            <Input
                                                type="number"
                                                step="0.01"
                                                min="0.01"
                                                className="h-9 font-mono text-xs"
                                                value={line.quantity}
                                                onChange={(e) => {
                                                    const next = [
                                                        ...transferForm.data
                                                            .items,
                                                    ];
                                                    next[idx] = {
                                                        ...next[idx],
                                                        quantity:
                                                            e.target.value,
                                                    };
                                                    transferForm.setData(
                                                        'items',
                                                        next,
                                                    );
                                                }}
                                            />
                                        </div>
                                        <div className="col-span-1 text-right">
                                            {transferForm.data.items.length >
                                                1 && (
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    className="size-8"
                                                    onClick={() =>
                                                        transferForm.setData(
                                                            'items',
                                                            transferForm.data.items.filter(
                                                                (_, i) =>
                                                                    i !== idx,
                                                            ),
                                                        )
                                                    }
                                                >
                                                    <Trash2 className="size-3.5 text-destructive" />
                                                </Button>
                                            )}
                                        </div>
                                    </div>
                                ))}
                            </div>
                            <InputError message={transferForm.errors.items} />
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="tr_notes">
                                Observaciones (opcional)
                            </Label>
                            <Textarea
                                id="tr_notes"
                                rows={2}
                                value={transferForm.data.notes}
                                onChange={(e) =>
                                    transferForm.setData(
                                        'notes',
                                        e.target.value,
                                    )
                                }
                                placeholder="Motivo o referencia del traslado..."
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
                                disabled={transferForm.processing}
                            >
                                {transferForm.processing
                                    ? 'Trasladando...'
                                    : 'Confirmar traslado'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
