import { Link, router, usePage } from '@inertiajs/react';
import {
    ArrowDownLeft,
    ArrowLeft,
    ArrowLeftRight,
    ArrowUpRight,
    FilterX,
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
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { AppLayout } from '@/layouts/app-layout';
import { STOCK_MOVEMENT_TYPE_LABELS } from '@/lib/labels';
import {
    index as inventoryIndex,
    kardex as inventoryKardex,
} from '@/routes/inventory';
import type {
    InventoryProductOption,
    PaginatedResponse,
    SharedPageProps,
    StockMovementItem,
    StockMovementTypeCode,
} from '@/types';

type KardexPageProps = {
    movements: PaginatedResponse<StockMovementItem>;
    products: InventoryProductOption[];
    canViewCosts: boolean;
    filters: {
        product_id: string;
        movement_type: string;
        date_from: string;
        date_to: string;
    };
};

const MOVEMENT_TYPES: StockMovementTypeCode[] = [
    'purchase_in',
    'direct_in',
    'direct_out',
    'reservation_commit_out',
    'customer_return_in',
    'supplier_return_out',
    'adjustment_in',
    'adjustment_out',
];

export default function InventoryKardex({
    movements,
    products,
    canViewCosts,
    filters,
}: KardexPageProps) {
    const { company, branchContext } = usePage<SharedPageProps>().props;
    const [productId, setProductId] = useState(filters.product_id || 'all');
    const [movementType, setMovementType] = useState(
        filters.movement_type || 'all',
    );
    const [dateFrom, setDateFrom] = useState(filters.date_from);
    const [dateTo, setDateTo] = useState(filters.date_to);

    function handleFilter(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        router.get(
            inventoryKardex.url(),
            {
                product_id: productId !== 'all' ? productId : undefined,
                movement_type:
                    movementType !== 'all' ? movementType : undefined,
                date_from: dateFrom || undefined,
                date_to: dateTo || undefined,
            },
            { preserveState: true, replace: true },
        );
    }

    function handleResetFilters(): void {
        setProductId('all');
        setMovementType('all');
        setDateFrom('');
        setDateTo('');
        router.get(inventoryKardex.url(), {}, { replace: true });
    }

    return (
        <AppLayout
            title="Kardex inmutable"
            subtitle="Registro histórico inalterable de entradas, salidas, devoluciones, ajustes y evolución del CPP por sucursal"
        >
            <div>
                <Button variant="outline" size="sm" asChild>
                    <Link href={inventoryIndex.url()}>
                        <ArrowLeft className="size-4" />
                        Volver a existencias
                    </Link>
                </Button>
            </div>

            <Card>
                <CardHeader>
                    <CardTitle className="flex items-center gap-2">
                        <ArrowLeftRight className="size-5 text-primary" />
                        Movimientos de Kardex ({movements.total})
                    </CardTitle>
                    <CardDescription>
                        Cada fila refleja exactamente el stock antes y después
                        del movimiento y no puede modificarse ni eliminarse.
                    </CardDescription>
                </CardHeader>

                <CardContent className="space-y-5">
                    <search>
                        <form
                            onSubmit={handleFilter}
                            className="grid gap-3 rounded-lg border bg-muted/30 p-4 sm:grid-cols-2 lg:grid-cols-5"
                        >
                            <div className="space-y-1">
                                <Label htmlFor="kardex_product">Repuesto</Label>
                                <Select
                                    value={productId}
                                    onValueChange={setProductId}
                                >
                                    <SelectTrigger id="kardex_product">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            Todos los repuestos
                                        </SelectItem>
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
                            </div>

                            <div className="space-y-1">
                                <Label htmlFor="kardex_type">
                                    Tipo de movimiento
                                </Label>
                                <Select
                                    value={movementType}
                                    onValueChange={setMovementType}
                                >
                                    <SelectTrigger id="kardex_type">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            Todos
                                        </SelectItem>
                                        {MOVEMENT_TYPES.map((type) => (
                                            <SelectItem key={type} value={type}>
                                                {
                                                    STOCK_MOVEMENT_TYPE_LABELS[
                                                        type
                                                    ]
                                                }
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="space-y-1">
                                <Label htmlFor="kardex_from">
                                    Fecha doc. desde
                                </Label>
                                <Input
                                    id="kardex_from"
                                    type="date"
                                    value={dateFrom}
                                    onChange={(e) =>
                                        setDateFrom(e.target.value)
                                    }
                                />
                            </div>

                            <div className="space-y-1">
                                <Label htmlFor="kardex_to">
                                    Fecha doc. hasta
                                </Label>
                                <Input
                                    id="kardex_to"
                                    type="date"
                                    value={dateTo}
                                    onChange={(e) => setDateTo(e.target.value)}
                                />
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
                        aria-labelledby="kardex-table-caption"
                        className="overflow-x-auto rounded-lg border"
                    >
                        <table className="w-full text-left text-sm">
                            <caption
                                id="kardex-table-caption"
                                className="sr-only"
                            >
                                Movimientos inmutables del Kardex de inventario
                            </caption>
                            <thead className="border-b bg-muted/50 text-xs text-muted-foreground uppercase">
                                <tr>
                                    <th scope="col" className="px-4 py-3">
                                        Fecha mov. / doc.
                                    </th>
                                    <th scope="col" className="px-4 py-3">
                                        Repuesto
                                    </th>
                                    {branchContext?.is_global && (
                                        <th scope="col" className="px-4 py-3">
                                            Sucursal
                                        </th>
                                    )}
                                    <th scope="col" className="px-4 py-3">
                                        Tipo
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-4 py-3 text-right"
                                    >
                                        Cantidad
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-4 py-3 text-right"
                                    >
                                        Stock (antes → después)
                                    </th>
                                    {canViewCosts && (
                                        <th
                                            scope="col"
                                            className="px-4 py-3 text-right"
                                        >
                                            Costo / CPP
                                        </th>
                                    )}
                                    <th scope="col" className="px-4 py-3">
                                        Responsable y notas
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {movements.data.length === 0 ? (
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
                                            No hay movimientos en el Kardex para
                                            los filtros seleccionados.
                                        </td>
                                    </tr>
                                ) : (
                                    movements.data.map((movement) => (
                                        <tr key={movement.id}>
                                            <td className="px-4 py-3 font-mono text-xs whitespace-nowrap">
                                                <p>{movement.movement_date}</p>
                                                <p className="text-[11px] text-muted-foreground">
                                                    Doc.:{' '}
                                                    {movement.document_date}
                                                </p>
                                            </td>
                                            <td className="px-4 py-3">
                                                <p className="font-mono text-xs font-semibold">
                                                    {movement.sku}
                                                </p>
                                                <p className="text-xs text-muted-foreground">
                                                    {movement.product_name}
                                                </p>
                                            </td>
                                            {branchContext?.is_global && (
                                                <td className="px-4 py-3 text-xs text-muted-foreground">
                                                    {movement.branch_code}
                                                </td>
                                            )}
                                            <td className="px-4 py-3 text-xs whitespace-nowrap">
                                                <Badge
                                                    variant={
                                                        movement.direction ===
                                                        'in'
                                                            ? 'success'
                                                            : 'secondary'
                                                    }
                                                    className="gap-1"
                                                >
                                                    {movement.direction ===
                                                    'in' ? (
                                                        <ArrowDownLeft className="size-3" />
                                                    ) : (
                                                        <ArrowUpRight className="size-3" />
                                                    )}
                                                    {
                                                        STOCK_MOVEMENT_TYPE_LABELS[
                                                            movement
                                                                .movement_type
                                                        ]
                                                    }
                                                </Badge>
                                            </td>
                                            <td className="px-4 py-3 text-right font-mono text-xs font-semibold whitespace-nowrap tabular-nums">
                                                {movement.direction === 'in'
                                                    ? '+'
                                                    : '−'}
                                                {movement.quantity}{' '}
                                                <span className="font-normal text-muted-foreground">
                                                    {movement.sunat_unit_code}
                                                </span>
                                            </td>
                                            <td className="px-4 py-3 text-right font-mono text-xs whitespace-nowrap tabular-nums">
                                                {movement.stock_before} →{' '}
                                                <strong>
                                                    {movement.stock_after}
                                                </strong>
                                            </td>
                                            {canViewCosts && (
                                                <td className="px-4 py-3 text-right font-mono text-xs whitespace-nowrap tabular-nums">
                                                    <p>
                                                        Unit.:{' '}
                                                        {
                                                            company.currency_symbol
                                                        }{' '}
                                                        {movement.unit_cost}
                                                    </p>
                                                    <p className="text-[11px] text-muted-foreground">
                                                        CPP:{' '}
                                                        {
                                                            movement.avg_cost_before
                                                        }{' '}
                                                        →{' '}
                                                        {
                                                            movement.avg_cost_after
                                                        }
                                                    </p>
                                                </td>
                                            )}
                                            <td className="max-w-xs px-4 py-3 text-xs">
                                                <p className="font-medium">
                                                    {movement.user_name}
                                                </p>
                                                {movement.notes && (
                                                    <p className="truncate text-muted-foreground">
                                                        {movement.notes}
                                                    </p>
                                                )}
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>

                    {movements.last_page > 1 && (
                        <div className="flex flex-wrap items-center justify-between gap-2 text-xs text-muted-foreground">
                            <span>
                                Mostrando {movements.from ?? 0}–
                                {movements.to ?? 0} de {movements.total}{' '}
                                movimientos
                            </span>
                            <div className="flex flex-wrap gap-1">
                                {movements.links.map((link, index) =>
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
        </AppLayout>
    );
}
