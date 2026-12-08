import { Link, router, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowRightCircle,
    Bike,
    Camera,
    ClipboardPlus,
    Eye,
    FilterX,
    Printer,
    RefreshCw,
    Search,
    WifiOff,
    Wrench,
} from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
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
import { Switch } from '@/components/ui/switch';
import { AppLayout } from '@/layouts/app-layout';
import {
    FUEL_LEVEL_LABELS,
    SERVICE_ORDER_SERVICE_TYPE_LABELS,
    SERVICE_ORDER_STATUS_LABELS,
} from '@/lib/labels';
import { cn } from '@/lib/utils';
import {
    create as serviceOrdersCreate,
    index as serviceOrdersIndex,
    receiptPdf as serviceOrdersReceiptPdf,
    show as serviceOrdersShow,
    transition as serviceOrdersTransition,
} from '@/routes/service-orders';
import type {
    MechanicOption,
    PaginatedResponse,
    ServiceOrderPatioItem,
    ServiceOrderServiceTypeCode,
    ServiceOrderStatusCode,
    SharedPageProps,
} from '@/types';

type PatioPageProps = {
    orders: PaginatedResponse<ServiceOrderPatioItem>;
    statusCounts: Record<string, number>;
    mechanics: MechanicOption[];
    canCreate: boolean;
    canTransition: boolean;
    filters: {
        status: string;
        service_type: string;
        lead_employee_id: string;
        contingency_only: boolean;
        search: string;
    };
};

type PatioTabDefinition = {
    key: string;
    label: string;
};

const PATIO_TABS: readonly PatioTabDefinition[] = [
    { key: 'active', label: 'Activas en patio' },
    { key: 'quote', label: 'Presupuestos' },
    { key: 'received', label: 'Recibidas' },
    { key: 'in_progress', label: 'En reparación' },
    { key: 'waiting_parts', label: 'Esp. repuestos' },
    { key: 'waiting_approval', label: 'Esp. aprobación' },
    { key: 'ready', label: 'Listas' },
    { key: 'closed', label: 'Entregadas / cerradas' },
    { key: 'all', label: 'Todas' },
];

const SERVICE_TYPES: ServiceOrderServiceTypeCode[] = [
    'preventive',
    'corrective',
    'warranty',
    'insurance',
];

function statusBadgeVariant(
    status: ServiceOrderStatusCode,
): 'default' | 'secondary' | 'destructive' | 'outline' | 'success' | 'warning' {
    switch (status) {
        case 'quote':
            return 'outline';
        case 'received':
            return 'secondary';
        case 'in_progress':
            return 'default';
        case 'waiting_parts':
        case 'waiting_approval':
            return 'warning';
        case 'ready':
        case 'delivered':
            return 'success';
        case 'rejected':
        case 'withdrawn_unfinished':
        case 'cancelled':
            return 'destructive';
    }
}

export default function ServiceOrdersIndex({
    orders,
    statusCounts,
    mechanics,
    canCreate,
    filters,
}: PatioPageProps) {
    const { branchContext } = usePage<SharedPageProps>().props;
    const [search, setSearch] = useState(filters.search);
    const [serviceType, setServiceType] = useState(
        filters.service_type || 'all',
    );
    const [leadEmployeeId, setLeadEmployeeId] = useState(
        filters.lead_employee_id || 'all',
    );
    const [contingencyOnly, setContingencyOnly] = useState(
        filters.contingency_only,
    );
    const [convertingId, setConvertingId] = useState<number | null>(null);
    const [conflictMessage, setConflictMessage] = useState<string | null>(null);

    function navigateWithFilters(nextStatus = filters.status): void {
        router.get(
            serviceOrdersIndex.url(),
            {
                status: nextStatus,
                service_type: serviceType !== 'all' ? serviceType : undefined,
                lead_employee_id:
                    leadEmployeeId !== 'all' ? leadEmployeeId : undefined,
                contingency_only: contingencyOnly ? '1' : undefined,
                search: search.trim() !== '' ? search.trim() : undefined,
            },
            { preserveState: true, replace: true },
        );
    }

    function handleSearchSubmit(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        navigateWithFilters(filters.status);
    }

    function handleResetFilters(): void {
        setSearch('');
        setServiceType('all');
        setLeadEmployeeId('all');
        setContingencyOnly(false);
        router.get(
            serviceOrdersIndex.url(),
            { status: 'active' },
            { replace: true },
        );
    }

    function handleQuickConvertQuote(order: ServiceOrderPatioItem): void {
        setConflictMessage(null);
        setConvertingId(order.id);

        router.post(
            serviceOrdersTransition.url(order.id),
            {
                to_status: 'received',
                lock_version: order.lock_version,
                reason: 'Presupuesto convertido a orden recibida desde control de patio.',
            },
            {
                preserveScroll: true,
                onHttpException: (response) => {
                    if (response.status === 409) {
                        setConflictMessage(
                            `La orden ${order.order_code} fue modificada por otro usuario. Recarga el control de patio para ver la versión actual.`,
                        );

                        return false;
                    }
                },
                onFinish: () => {
                    setConvertingId(null);
                },
            },
        );
    }

    return (
        <AppLayout
            title="Control de patio — Taller Bajaj"
            subtitle="Seguimiento en vivo de mototaxis por estado, recepción móvil, contingencia y conversión rápida de presupuestos"
        >
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                    <Badge variant="secondary" className="gap-1.5 py-1">
                        <Bike className="size-3.5" />
                        En patio: {statusCounts.active ?? 0}
                    </Badge>
                    <Badge variant="outline" className="py-1">
                        Presupuestos: {statusCounts.quote ?? 0}
                    </Badge>
                    <Badge variant="success" className="py-1">
                        Listas para entrega: {statusCounts.ready ?? 0}
                    </Badge>
                </div>

                {canCreate && (
                    <Button
                        asChild
                        className="min-h-11 w-full sm:min-h-9 sm:w-auto"
                    >
                        <Link href={serviceOrdersCreate.url()}>
                            <ClipboardPlus className="size-4" />
                            Nueva recepción móvil
                        </Link>
                    </Button>
                )}
            </div>

            {conflictMessage && (
                <Alert variant="destructive" role="alert">
                    <AlertTriangle />
                    <AlertDescription className="flex flex-wrap items-center justify-between gap-2">
                        <span>{conflictMessage}</span>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => {
                                setConflictMessage(null);
                                router.reload();
                            }}
                        >
                            <RefreshCw className="size-3.5" />
                            Recargar patio
                        </Button>
                    </AlertDescription>
                </Alert>
            )}

            {/* Status Tabs */}
            <nav
                aria-label="Pestañas de estado de patio"
                className="flex gap-1.5 overflow-x-auto pb-1"
            >
                {PATIO_TABS.map((tab) => {
                    const isActive = filters.status === tab.key;
                    const count = statusCounts[tab.key] ?? 0;

                    return (
                        <button
                            key={tab.key}
                            type="button"
                            aria-current={isActive ? 'page' : undefined}
                            onClick={() => navigateWithFilters(tab.key)}
                            className={cn(
                                'inline-flex min-h-11 shrink-0 cursor-pointer items-center gap-2 rounded-lg border px-3 py-1.5 text-xs font-medium whitespace-nowrap transition-colors focus-visible:ring-2 focus-visible:ring-ring sm:min-h-9',
                                isActive
                                    ? 'border-primary bg-primary text-primary-foreground shadow-xs'
                                    : 'border-border bg-card text-muted-foreground hover:bg-muted hover:text-foreground',
                            )}
                        >
                            <span>{tab.label}</span>
                            <span
                                className={cn(
                                    'rounded-full px-1.5 py-0.5 font-mono text-[11px]',
                                    isActive
                                        ? 'bg-primary-foreground/20 text-primary-foreground'
                                        : 'bg-muted text-foreground',
                                )}
                            >
                                {count}
                            </span>
                        </button>
                    );
                })}
            </nav>

            {/* Filters */}
            <Card>
                <CardContent className="pt-5">
                    <search>
                        <form
                            onSubmit={handleSearchSubmit}
                            className="grid gap-3 md:grid-cols-12"
                        >
                            <div className="space-y-1 md:col-span-4">
                                <Label
                                    htmlFor="patio_search"
                                    className="text-xs"
                                >
                                    Buscar orden, placa, VIN, motor o cliente
                                </Label>
                                <div className="relative">
                                    <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                                    <Input
                                        id="patio_search"
                                        type="search"
                                        autoCorrect="off"
                                        spellCheck={false}
                                        value={search}
                                        onChange={(e) =>
                                            setSearch(e.target.value)
                                        }
                                        placeholder="OS01-, B1-4821, VIN, DNI, ticket manual..."
                                        className="min-h-11 pl-9 text-base sm:min-h-9 sm:text-sm"
                                    />
                                </div>
                            </div>

                            <div className="space-y-1 md:col-span-3">
                                <Label
                                    htmlFor="patio_service_type"
                                    className="text-xs"
                                >
                                    Tipo de servicio
                                </Label>
                                <Select
                                    value={serviceType}
                                    onValueChange={setServiceType}
                                >
                                    <SelectTrigger
                                        id="patio_service_type"
                                        className="min-h-11 sm:min-h-9"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            Todos los tipos
                                        </SelectItem>
                                        {SERVICE_TYPES.map((type) => (
                                            <SelectItem key={type} value={type}>
                                                {
                                                    SERVICE_ORDER_SERVICE_TYPE_LABELS[
                                                        type
                                                    ]
                                                }
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="space-y-1 md:col-span-3">
                                <Label
                                    htmlFor="patio_mechanic"
                                    className="text-xs"
                                >
                                    Mecánico líder
                                </Label>
                                <Select
                                    value={leadEmployeeId}
                                    onValueChange={setLeadEmployeeId}
                                >
                                    <SelectTrigger
                                        id="patio_mechanic"
                                        className="min-h-11 sm:min-h-9"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            Todos los mecánicos
                                        </SelectItem>
                                        {mechanics.map((mechanic) => (
                                            <SelectItem
                                                key={mechanic.id}
                                                value={String(mechanic.id)}
                                            >
                                                {mechanic.full_name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="flex items-end gap-2 md:col-span-2">
                                <Button
                                    type="submit"
                                    className="min-h-11 flex-1 sm:min-h-9"
                                >
                                    Filtrar
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="icon"
                                    className="min-h-11 min-w-11 sm:min-h-9 sm:min-w-9"
                                    onClick={handleResetFilters}
                                    aria-label="Limpiar filtros"
                                >
                                    <FilterX className="size-4" />
                                </Button>
                            </div>

                            <div className="flex items-center gap-2 md:col-span-12">
                                <Switch
                                    id="patio_contingency_only"
                                    checked={contingencyOnly}
                                    onCheckedChange={setContingencyOnly}
                                />
                                <Label
                                    htmlFor="patio_contingency_only"
                                    className="cursor-pointer text-xs font-normal text-muted-foreground"
                                >
                                    Mostrar solo órdenes ingresadas en modo
                                    contingencia offline
                                </Label>
                            </div>
                        </form>
                    </search>
                </CardContent>
            </Card>

            {/* Patio list */}
            <Card>
                <CardHeader>
                    <CardTitle className="flex items-center gap-2 text-base">
                        <Wrench className="size-5 text-primary" />
                        Órdenes de servicio ({orders.total})
                    </CardTitle>
                    <CardDescription>
                        Los presupuestos pueden convertirse a unidad recibida en
                        1 clic conservando su código y bitácora inmutable.
                    </CardDescription>
                </CardHeader>
                <CardContent className="space-y-4">
                    {orders.data.length === 0 ? (
                        <div className="rounded-lg border border-dashed p-8 text-center text-sm text-muted-foreground">
                            No hay órdenes de servicio en esta pestaña con los
                            filtros actuales.
                        </div>
                    ) : (
                        <>
                            {/* Mobile / Tablet cards */}
                            <div className="grid gap-3 lg:hidden">
                                {orders.data.map((order) => (
                                    <div
                                        key={order.id}
                                        className="space-y-3 rounded-lg border bg-card p-4 shadow-xs"
                                    >
                                        <div className="flex flex-wrap items-start justify-between gap-2">
                                            <div>
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <Link
                                                        href={serviceOrdersShow.url(
                                                            order.id,
                                                        )}
                                                        className="font-mono text-sm font-bold text-primary hover:underline"
                                                    >
                                                        {order.order_code}
                                                    </Link>
                                                    <Badge
                                                        variant={statusBadgeVariant(
                                                            order.status,
                                                        )}
                                                    >
                                                        {
                                                            SERVICE_ORDER_STATUS_LABELS[
                                                                order.status
                                                            ]
                                                        }
                                                    </Badge>
                                                    {order.is_contingency && (
                                                        <Badge
                                                            variant="warning"
                                                            className="gap-1"
                                                        >
                                                            <WifiOff className="size-3" />
                                                            Contingencia
                                                        </Badge>
                                                    )}
                                                </div>
                                                <p className="mt-1 text-xs text-muted-foreground">
                                                    {order.received_at}
                                                    {branchContext?.is_global
                                                        ? ` · ${order.branch_code}`
                                                        : ''}
                                                </p>
                                            </div>
                                            <Badge
                                                variant="outline"
                                                className="font-mono"
                                            >
                                                {order.vehicle_plate ??
                                                    'SIN PLACA'}
                                            </Badge>
                                        </div>

                                        <div className="space-y-1 text-xs">
                                            <p className="font-medium text-foreground">
                                                {order.vehicle_label}
                                                {order.vehicle_color
                                                    ? ` (${order.vehicle_color})`
                                                    : ''}{' '}
                                                ·{' '}
                                                {order.mileage.toLocaleString(
                                                    'es-PE',
                                                )}{' '}
                                                km · Comb.:{' '}
                                                {
                                                    FUEL_LEVEL_LABELS[
                                                        order.fuel_level
                                                    ]
                                                }
                                            </p>
                                            <p className="text-muted-foreground">
                                                Cliente:{' '}
                                                <span className="font-medium text-foreground">
                                                    {order.client_name}
                                                </span>
                                                {order.lead_employee_name
                                                    ? ` · Mec.: ${order.lead_employee_name}`
                                                    : ''}
                                            </p>
                                            <p className="line-clamp-2 text-muted-foreground">
                                                {order.reported_issue}
                                            </p>
                                        </div>

                                        <div className="flex flex-wrap gap-2">
                                            {order.can_convert_to_received && (
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    className="min-h-11 flex-1"
                                                    disabled={
                                                        convertingId ===
                                                        order.id
                                                    }
                                                    onClick={() =>
                                                        handleQuickConvertQuote(
                                                            order,
                                                        )
                                                    }
                                                >
                                                    <ArrowRightCircle className="size-4" />
                                                    {convertingId === order.id
                                                        ? 'Recibiendo...'
                                                        : 'Recibir (1 clic)'}
                                                </Button>
                                            )}
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                className="min-h-11 flex-1"
                                                asChild
                                            >
                                                <Link
                                                    href={serviceOrdersShow.url(
                                                        order.id,
                                                    )}
                                                >
                                                    <Eye className="size-4" />
                                                    Gestionar
                                                </Link>
                                            </Button>
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                className="min-h-11"
                                                asChild
                                            >
                                                <a
                                                    href={serviceOrdersReceiptPdf.url(
                                                        order.id,
                                                    )}
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    aria-label={`Ticket 80 mm de ${order.order_code}`}
                                                >
                                                    <Printer className="size-4" />
                                                    80 mm
                                                </a>
                                            </Button>
                                        </div>
                                    </div>
                                ))}
                            </div>

                            {/* Desktop table */}
                            <div className="hidden overflow-x-auto rounded-lg border lg:block">
                                <table className="w-full text-left text-sm">
                                    <thead className="border-b bg-muted/50 text-xs text-muted-foreground uppercase">
                                        <tr>
                                            <th
                                                scope="col"
                                                className="px-4 py-3"
                                            >
                                                Orden / Recepción
                                            </th>
                                            {branchContext?.is_global && (
                                                <th
                                                    scope="col"
                                                    className="px-4 py-3"
                                                >
                                                    Sede
                                                </th>
                                            )}
                                            <th
                                                scope="col"
                                                className="px-4 py-3"
                                            >
                                                Mototaxi Bajaj
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-4 py-3"
                                            >
                                                Cliente / Mecánico
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-4 py-3"
                                            >
                                                Estado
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
                                        {orders.data.map((order) => (
                                            <tr
                                                key={order.id}
                                                className="hover:bg-muted/30"
                                            >
                                                <td className="px-4 py-3">
                                                    <div className="flex flex-wrap items-center gap-1.5">
                                                        <Link
                                                            href={serviceOrdersShow.url(
                                                                order.id,
                                                            )}
                                                            className="font-mono font-bold text-primary hover:underline"
                                                        >
                                                            {order.order_code}
                                                        </Link>
                                                        {order.is_contingency && (
                                                            <Badge
                                                                variant="warning"
                                                                className="gap-1"
                                                            >
                                                                <WifiOff className="size-3" />
                                                                {order.manual_ticket_number ??
                                                                    'Offline'}
                                                            </Badge>
                                                        )}
                                                    </div>
                                                    <p className="mt-0.5 font-mono text-xs text-muted-foreground">
                                                        {order.received_at}
                                                    </p>
                                                    <p className="mt-0.5 text-xs text-muted-foreground">
                                                        {
                                                            SERVICE_ORDER_SERVICE_TYPE_LABELS[
                                                                order
                                                                    .service_type
                                                            ]
                                                        }
                                                    </p>
                                                </td>
                                                {branchContext?.is_global && (
                                                    <td className="px-4 py-3 text-xs">
                                                        <Badge variant="outline">
                                                            {order.branch_code}
                                                        </Badge>
                                                    </td>
                                                )}
                                                <td className="px-4 py-3">
                                                    <div className="flex items-center gap-1.5">
                                                        <Badge
                                                            variant="outline"
                                                            className="font-mono"
                                                        >
                                                            {order.vehicle_plate ??
                                                                'SIN PLACA'}
                                                        </Badge>
                                                        {order.photos_count >
                                                            0 && (
                                                            <Badge
                                                                variant="secondary"
                                                                className="gap-1"
                                                            >
                                                                <Camera className="size-3" />
                                                                {
                                                                    order.photos_count
                                                                }
                                                            </Badge>
                                                        )}
                                                    </div>
                                                    <p className="mt-1 text-xs font-medium">
                                                        {order.vehicle_label} ·{' '}
                                                        {order.mileage.toLocaleString(
                                                            'es-PE',
                                                        )}{' '}
                                                        km
                                                    </p>
                                                    <p className="max-w-xs truncate text-xs text-muted-foreground">
                                                        {order.reported_issue}
                                                    </p>
                                                </td>
                                                <td className="px-4 py-3 text-xs">
                                                    <p className="font-medium text-foreground">
                                                        {order.client_name}
                                                    </p>
                                                    <p className="font-mono text-muted-foreground">
                                                        {order.client_document}
                                                    </p>
                                                    <p className="mt-0.5 text-muted-foreground">
                                                        Mec.:{' '}
                                                        {order.lead_employee_name ??
                                                            'Por asignar'}
                                                    </p>
                                                </td>
                                                <td className="px-4 py-3">
                                                    <Badge
                                                        variant={statusBadgeVariant(
                                                            order.status,
                                                        )}
                                                    >
                                                        {
                                                            SERVICE_ORDER_STATUS_LABELS[
                                                                order.status
                                                            ]
                                                        }
                                                    </Badge>
                                                    {order.estimated_delivery_at && (
                                                        <p className="mt-1 font-mono text-[11px] text-muted-foreground">
                                                            Est.:{' '}
                                                            {
                                                                order.estimated_delivery_at
                                                            }
                                                        </p>
                                                    )}
                                                </td>
                                                <td className="px-4 py-3 text-right">
                                                    <div className="flex justify-end gap-1.5">
                                                        {order.can_convert_to_received && (
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                disabled={
                                                                    convertingId ===
                                                                    order.id
                                                                }
                                                                onClick={() =>
                                                                    handleQuickConvertQuote(
                                                                        order,
                                                                    )
                                                                }
                                                            >
                                                                <ArrowRightCircle className="size-3.5" />
                                                                {convertingId ===
                                                                order.id
                                                                    ? '...'
                                                                    : 'Recibir'}
                                                            </Button>
                                                        )}
                                                        <Button
                                                            variant="outline"
                                                            size="sm"
                                                            asChild
                                                        >
                                                            <Link
                                                                href={serviceOrdersShow.url(
                                                                    order.id,
                                                                )}
                                                            >
                                                                <Eye className="size-3.5" />
                                                                Ver
                                                            </Link>
                                                        </Button>
                                                        <Button
                                                            variant="outline"
                                                            size="sm"
                                                            asChild
                                                        >
                                                            <a
                                                                href={serviceOrdersReceiptPdf.url(
                                                                    order.id,
                                                                )}
                                                                target="_blank"
                                                                rel="noopener noreferrer"
                                                                aria-label={`Ticket 80 mm de ${order.order_code}`}
                                                            >
                                                                <Printer className="size-3.5" />
                                                                80 mm
                                                            </a>
                                                        </Button>
                                                    </div>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>

                            {orders.last_page > 1 && (
                                <div className="flex flex-wrap items-center justify-between gap-2 pt-2 text-xs text-muted-foreground">
                                    <span>
                                        Mostrando {orders.from ?? 0}–
                                        {orders.to ?? 0} de {orders.total}{' '}
                                        órdenes
                                    </span>
                                    <div className="flex flex-wrap gap-1">
                                        {orders.links.map((link, idx) => (
                                            <Button
                                                key={`${link.label}-${idx}`}
                                                type="button"
                                                size="sm"
                                                variant={
                                                    link.active
                                                        ? 'default'
                                                        : 'outline'
                                                }
                                                disabled={!link.url}
                                                onClick={() => {
                                                    if (link.url) {
                                                        router.get(
                                                            link.url,
                                                            {},
                                                            {
                                                                preserveState: true,
                                                            },
                                                        );
                                                    }
                                                }}
                                            >
                                                {link.label
                                                    .replace('&laquo;', '«')
                                                    .replace('&raquo;', '»')}
                                            </Button>
                                        ))}
                                    </div>
                                </div>
                            )}
                        </>
                    )}
                </CardContent>
            </Card>
        </AppLayout>
    );
}
