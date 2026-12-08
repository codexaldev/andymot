import { router, useForm, usePage } from '@inertiajs/react';
import {
    Layers,
    Package,
    Pencil,
    Plus,
    Search,
    Trash2,
    Wrench,
} from 'lucide-react';
import type { FormEvent } from 'react';
import { useMemo, useState } from 'react';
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
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { AppLayout } from '@/layouts/app-layout';
import {
    addTotals,
    formatMoney,
    formatQuantity,
    multiplyPreview,
} from '@/lib/decimal';
import {
    ACTIVE_STATUS_LABELS,
    BAJAJ_MODEL_SUGGESTIONS,
    SERVICE_ORDER_SERVICE_TYPE_LABELS,
} from '@/lib/labels';
import {
    index as maintenanceKitsIndex,
    store as maintenanceKitsStore,
    update as maintenanceKitsUpdate,
} from '@/routes/maintenance-kits';
import type {
    MaintenanceKitItemRecord,
    ServiceOrderServiceTypeCode,
    SharedPageProps,
} from '@/types';

type KitProductOption = {
    id: number;
    sku: string;
    name: string;
    sunat_unit_code: string;
    is_fractional: boolean;
    effective_price: string;
};

type KitServiceOption = {
    id: number;
    code: string;
    name: string;
    effective_price: string;
};

type MaintenanceKitsPageProps = {
    kits: MaintenanceKitItemRecord[];
    products: KitProductOption[];
    services: KitServiceOption[];
    canManage: boolean;
    filters: {
        search: string;
    };
};

type KitDraftLine = {
    item_type: 'part_stock' | 'labor';
    product_id: string;
    service_id: string;
    description: string;
    quantity: string;
};

const SERVICE_TYPES: readonly ServiceOrderServiceTypeCode[] = [
    'preventive',
    'corrective',
    'warranty',
    'insurance',
];

function createEmptyLine(): KitDraftLine {
    return {
        item_type: 'part_stock',
        product_id: '',
        service_id: '',
        description: '',
        quantity: '1',
    };
}

export default function MaintenanceKitsIndex({
    kits,
    products,
    services,
    canManage,
    filters,
}: MaintenanceKitsPageProps) {
    const { company } = usePage<SharedPageProps>().props;
    const [search, setSearch] = useState(filters.search);
    const [dialogOpen, setDialogOpen] = useState(false);
    const [editingKit, setEditingKit] =
        useState<MaintenanceKitItemRecord | null>(null);

    const form = useForm({
        code: '',
        name: '',
        description: '',
        service_type: 'preventive' as ServiceOrderServiceTypeCode,
        compatible_models: [] as string[],
        recommended_interval_km: '',
        estimated_minutes: '60',
        is_active: true,
        items: [createEmptyLine()] as KitDraftLine[],
    });

    const productsById = useMemo(
        () => new Map(products.map((item) => [String(item.id), item])),
        [products],
    );

    const servicesById = useMemo(
        () => new Map(services.map((item) => [String(item.id), item])),
        [services],
    );

    const estimatedDraftTotal = useMemo(() => {
        let total = '0.00';

        for (const line of form.data.items) {
            let unitPrice = '0.0000';
            if (line.item_type === 'part_stock') {
                unitPrice =
                    productsById.get(line.product_id)?.effective_price ??
                    '0.0000';
            } else {
                unitPrice =
                    servicesById.get(line.service_id)?.effective_price ??
                    '0.0000';
            }
            const lineTotal = multiplyPreview(
                line.quantity || '0',
                unitPrice,
                2,
            );
            total = addTotals(total, lineTotal);
        }

        return total;
    }, [form.data.items, productsById, servicesById]);

    function handleFilterSubmit(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        router.get(
            maintenanceKitsIndex.url({
                query: search.trim() !== '' ? { search: search.trim() } : {},
            }),
            {},
            { preserveState: true, replace: true },
        );
    }

    function openCreateDialog(): void {
        setEditingKit(null);
        form.setData({
            code: '',
            name: '',
            description: '',
            service_type: 'preventive',
            compatible_models: ['Torito RE 4T'],
            recommended_interval_km: '5000',
            estimated_minutes: '60',
            is_active: true,
            items: [createEmptyLine()],
        });
        form.clearErrors();
        setDialogOpen(true);
    }

    function openEditDialog(kit: MaintenanceKitItemRecord): void {
        setEditingKit(kit);
        form.setData({
            code: kit.code,
            name: kit.name,
            description: kit.description,
            service_type: kit.service_type,
            compatible_models: kit.compatible_models,
            recommended_interval_km:
                kit.recommended_interval_km !== null
                    ? String(kit.recommended_interval_km)
                    : '',
            estimated_minutes: String(kit.estimated_minutes),
            is_active: kit.is_active,
            items:
                kit.items.length > 0
                    ? kit.items.map((line) => ({
                          item_type: line.item_type,
                          product_id: line.product_id
                              ? String(line.product_id)
                              : '',
                          service_id: line.service_id
                              ? String(line.service_id)
                              : '',
                          description: line.description,
                          quantity: formatQuantity(line.quantity),
                      }))
                    : [createEmptyLine()],
        });
        form.clearErrors();
        setDialogOpen(true);
    }

    function toggleCompatibleModel(model: string): void {
        const current = form.data.compatible_models;
        if (current.includes(model)) {
            form.setData(
                'compatible_models',
                current.filter((item) => item !== model),
            );
        } else {
            form.setData('compatible_models', [...current, model]);
        }
    }

    function updateDraftLine(
        index: number,
        patch: Partial<KitDraftLine>,
    ): void {
        const next = form.data.items.map((line, idx) =>
            idx === index ? { ...line, ...patch } : line,
        );
        form.setData('items', next);
    }

    function addDraftLine(): void {
        form.setData('items', [...form.data.items, createEmptyLine()]);
    }

    function removeDraftLine(index: number): void {
        if (form.data.items.length <= 1) {
            return;
        }
        form.setData(
            'items',
            form.data.items.filter((_, idx) => idx !== index),
        );
    }

    function handleSubmit(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();

        form.transform((data) => ({
            ...data,
            recommended_interval_km:
                data.recommended_interval_km.trim() === ''
                    ? null
                    : Number(data.recommended_interval_km),
            estimated_minutes: Number(data.estimated_minutes || 0),
            items: data.items.map((line) => ({
                item_type: line.item_type,
                product_id:
                    line.item_type === 'part_stock' && line.product_id !== ''
                        ? Number(line.product_id)
                        : null,
                service_id:
                    line.item_type === 'labor' && line.service_id !== ''
                        ? Number(line.service_id)
                        : null,
                description:
                    line.description.trim() === ''
                        ? null
                        : line.description.trim(),
                quantity: line.quantity,
            })),
        }));

        if (editingKit) {
            form.put(maintenanceKitsUpdate.url(editingKit.id), {
                preserveScroll: true,
                onSuccess: () => {
                    setDialogOpen(false);
                },
            });
        } else {
            form.post(maintenanceKitsStore.url(), {
                preserveScroll: true,
                onSuccess: () => {
                    setDialogOpen(false);
                },
            });
        }
    }

    return (
        <AppLayout
            title="Kits de mantenimiento Bajaj"
            subtitle="Combos compartidos de repuestos y mano de obra cargables en 1 clic en presupuestos y órdenes"
        >
            <div className="flex flex-wrap items-center justify-between gap-3">
                <form
                    onSubmit={handleFilterSubmit}
                    className="flex flex-1 items-center gap-2 sm:max-w-md"
                >
                    <div className="relative flex-1">
                        <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                        <Input
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="Buscar kit por código o nombre..."
                            className="pl-9"
                            aria-label="Buscar kit de mantenimiento"
                        />
                    </div>
                    <Button type="submit" variant="outline">
                        Buscar
                    </Button>
                </form>

                {canManage && (
                    <Button type="button" onClick={openCreateDialog}>
                        <Plus className="size-4" />
                        Nuevo kit Bajaj
                    </Button>
                )}
            </div>

            {kits.length === 0 ? (
                <Card>
                    <CardContent className="py-12 text-center text-sm text-muted-foreground">
                        No se encontraron kits de mantenimiento con los filtros
                        aplicados.
                    </CardContent>
                </Card>
            ) : (
                <div className="grid gap-4 md:grid-cols-2">
                    {kits.map((kit) => (
                        <Card key={kit.id} className="flex flex-col">
                            <CardHeader className="pb-3">
                                <div className="flex items-start justify-between gap-2">
                                    <div className="space-y-1">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <Badge
                                                variant="outline"
                                                className="font-mono"
                                            >
                                                {kit.code}
                                            </Badge>
                                            <Badge
                                                variant={
                                                    kit.is_active
                                                        ? 'success'
                                                        : 'secondary'
                                                }
                                            >
                                                {kit.is_active
                                                    ? ACTIVE_STATUS_LABELS.active
                                                    : ACTIVE_STATUS_LABELS.inactive}
                                            </Badge>
                                            <Badge variant="secondary">
                                                {
                                                    SERVICE_ORDER_SERVICE_TYPE_LABELS[
                                                        kit.service_type
                                                    ]
                                                }
                                            </Badge>
                                        </div>
                                        <CardTitle className="text-base">
                                            {kit.name}
                                        </CardTitle>
                                    </div>

                                    {canManage && (
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            onClick={() => openEditDialog(kit)}
                                            aria-label={`Editar kit ${kit.code}`}
                                        >
                                            <Pencil className="size-4" />
                                            Editar
                                        </Button>
                                    )}
                                </div>
                                {kit.description && (
                                    <CardDescription>
                                        {kit.description}
                                    </CardDescription>
                                )}
                            </CardHeader>
                            <CardContent className="flex flex-1 flex-col justify-between space-y-4">
                                <div className="space-y-2">
                                    <div className="flex flex-wrap gap-1.5 text-xs text-muted-foreground">
                                        {kit.recommended_interval_km !==
                                            null && (
                                            <Badge variant="outline">
                                                Cada{' '}
                                                {kit.recommended_interval_km.toLocaleString(
                                                    'es-PE',
                                                )}{' '}
                                                km
                                            </Badge>
                                        )}
                                        <Badge variant="outline">
                                            Est. {kit.estimated_minutes} min
                                        </Badge>
                                        {kit.compatible_models.map((model) => (
                                            <Badge
                                                key={model}
                                                variant="secondary"
                                            >
                                                {model}
                                            </Badge>
                                        ))}
                                    </div>

                                    <div
                                        tabIndex={0}
                                        role="region"
                                        aria-label={`Ítems del kit ${kit.code}`}
                                        className="overflow-x-auto rounded-lg border"
                                    >
                                        <table className="w-full text-left text-xs">
                                            <thead className="border-b bg-muted/50 text-muted-foreground uppercase">
                                                <tr>
                                                    <th
                                                        scope="col"
                                                        className="px-3 py-2"
                                                    >
                                                        Ítem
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
                                                        Subtotal
                                                    </th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y">
                                                {kit.items.map((line) => (
                                                    <tr key={line.id}>
                                                        <td className="px-3 py-2">
                                                            <div className="flex items-center gap-1.5">
                                                                {line.item_type ===
                                                                'part_stock' ? (
                                                                    <Package className="size-3.5 shrink-0 text-primary" />
                                                                ) : (
                                                                    <Wrench className="size-3.5 shrink-0 text-amber-600" />
                                                                )}
                                                                <span className="font-medium">
                                                                    {
                                                                        line.description
                                                                    }
                                                                </span>
                                                            </div>
                                                            <span className="font-mono text-[11px] text-muted-foreground">
                                                                {line.code}
                                                            </span>
                                                        </td>
                                                        <td className="px-3 py-2 text-right font-mono">
                                                            {formatQuantity(
                                                                line.quantity,
                                                            )}
                                                        </td>
                                                        <td className="px-3 py-2 text-right font-mono">
                                                            {formatMoney(
                                                                line.line_total,
                                                                company.currency_symbol,
                                                            )}
                                                        </td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                </div>

                                <div className="flex items-center justify-between border-t pt-3 text-sm">
                                    <span className="text-xs text-muted-foreground">
                                        Total estimado en sucursal activa
                                    </span>
                                    <span className="font-mono font-bold text-primary">
                                        {formatMoney(
                                            kit.estimated_total,
                                            company.currency_symbol,
                                        )}
                                    </span>
                                </div>
                            </CardContent>
                        </Card>
                    ))}
                </div>
            )}

            <Dialog open={dialogOpen} onOpenChange={setDialogOpen}>
                <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <Layers className="size-5 text-primary" />
                            {editingKit
                                ? `Editar kit ${editingKit.code}`
                                : 'Crear kit de mantenimiento Bajaj'}
                        </DialogTitle>
                        <DialogDescription>
                            Los kits son compartidos entre sucursales y aplican
                            los precios vigentes de cada sede al cargarse en una
                            orden.
                        </DialogDescription>
                    </DialogHeader>

                    <form
                        onSubmit={handleSubmit}
                        className="space-y-4"
                        noValidate
                    >
                        <div className="grid gap-3 sm:grid-cols-3">
                            <div className="space-y-1.5">
                                <Label htmlFor="kit_code">Código *</Label>
                                <Input
                                    id="kit_code"
                                    value={form.data.code}
                                    onChange={(e) =>
                                        form.setData(
                                            'code',
                                            e.target.value.toUpperCase(),
                                        )
                                    }
                                    placeholder="KIT-MANT-5K"
                                    aria-invalid={Boolean(form.errors.code)}
                                />
                                <InputError message={form.errors.code} />
                            </div>
                            <div className="space-y-1.5 sm:col-span-2">
                                <Label htmlFor="kit_name">
                                    Nombre del kit *
                                </Label>
                                <Input
                                    id="kit_name"
                                    value={form.data.name}
                                    onChange={(e) =>
                                        form.setData('name', e.target.value)
                                    }
                                    placeholder="Kit Mantenimiento Preventivo 5,000 km"
                                    aria-invalid={Boolean(form.errors.name)}
                                />
                                <InputError message={form.errors.name} />
                            </div>
                        </div>

                        <div className="grid gap-3 sm:grid-cols-3">
                            <div className="space-y-1.5">
                                <Label htmlFor="kit_service_type">
                                    Tipo de servicio
                                </Label>
                                <Select
                                    value={form.data.service_type}
                                    onValueChange={(value) =>
                                        form.setData(
                                            'service_type',
                                            value as ServiceOrderServiceTypeCode,
                                        )
                                    }
                                >
                                    <SelectTrigger id="kit_service_type">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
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
                            <div className="space-y-1.5">
                                <Label htmlFor="kit_interval_km">
                                    Intervalo recomendado (km)
                                </Label>
                                <Input
                                    id="kit_interval_km"
                                    type="number"
                                    min={0}
                                    value={form.data.recommended_interval_km}
                                    onChange={(e) =>
                                        form.setData(
                                            'recommended_interval_km',
                                            e.target.value,
                                        )
                                    }
                                    placeholder="5000"
                                />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="kit_estimated_minutes">
                                    Duración estimada (min) *
                                </Label>
                                <Input
                                    id="kit_estimated_minutes"
                                    type="number"
                                    min={0}
                                    value={form.data.estimated_minutes}
                                    onChange={(e) =>
                                        form.setData(
                                            'estimated_minutes',
                                            e.target.value,
                                        )
                                    }
                                />
                            </div>
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="kit_description">Descripción</Label>
                            <Textarea
                                id="kit_description"
                                rows={2}
                                value={form.data.description}
                                onChange={(e) =>
                                    form.setData('description', e.target.value)
                                }
                                placeholder="Detalle de trabajos incluidos en este combo..."
                            />
                        </div>

                        <div className="space-y-1.5">
                            <Label>Modelos Bajaj compatibles</Label>
                            <div className="flex flex-wrap gap-1.5">
                                {BAJAJ_MODEL_SUGGESTIONS.map((model) => {
                                    const selected =
                                        form.data.compatible_models.includes(
                                            model,
                                        );

                                    return (
                                        <Button
                                            key={model}
                                            type="button"
                                            size="sm"
                                            variant={
                                                selected ? 'default' : 'outline'
                                            }
                                            onClick={() =>
                                                toggleCompatibleModel(model)
                                            }
                                        >
                                            {model}
                                        </Button>
                                    );
                                })}
                            </div>
                        </div>

                        <div className="flex items-center justify-between rounded-lg border px-3 py-2">
                            <div>
                                <Label htmlFor="kit_is_active">
                                    Kit activo para taller
                                </Label>
                                <p className="text-xs text-muted-foreground">
                                    Solo los kits activos aparecen en el
                                    cargador rápido de órdenes.
                                </p>
                            </div>
                            <Switch
                                id="kit_is_active"
                                checked={form.data.is_active}
                                onCheckedChange={(checked) =>
                                    form.setData('is_active', checked)
                                }
                            />
                        </div>

                        <div className="space-y-3 rounded-lg border p-3">
                            <div className="flex items-center justify-between">
                                <h3 className="text-sm font-semibold">
                                    Componentes del kit (
                                    {form.data.items.length})
                                </h3>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    onClick={addDraftLine}
                                >
                                    <Plus className="size-3.5" />
                                    Agregar línea
                                </Button>
                            </div>
                            <InputError message={form.errors.items} />

                            <div className="space-y-3">
                                {form.data.items.map((line, index) => (
                                    <div
                                        key={index}
                                        className="grid gap-2 rounded-md border bg-muted/20 p-2.5 sm:grid-cols-12"
                                    >
                                        <div className="sm:col-span-3">
                                            <Label className="text-xs">
                                                Tipo
                                            </Label>
                                            <Select
                                                value={line.item_type}
                                                onValueChange={(value) =>
                                                    updateDraftLine(index, {
                                                        item_type: value as
                                                            | 'part_stock'
                                                            | 'labor',
                                                        product_id: '',
                                                        service_id: '',
                                                    })
                                                }
                                            >
                                                <SelectTrigger className="mt-1 h-9 text-xs">
                                                    <SelectValue />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    <SelectItem value="part_stock">
                                                        Repuesto
                                                    </SelectItem>
                                                    <SelectItem value="labor">
                                                        Mano de obra
                                                    </SelectItem>
                                                </SelectContent>
                                            </Select>
                                        </div>

                                        <div className="sm:col-span-6">
                                            <Label className="text-xs">
                                                {line.item_type === 'part_stock'
                                                    ? 'Repuesto del catálogo'
                                                    : 'Servicio del catálogo'}
                                            </Label>
                                            {line.item_type === 'part_stock' ? (
                                                <Select
                                                    value={line.product_id}
                                                    onValueChange={(value) =>
                                                        updateDraftLine(index, {
                                                            product_id: value,
                                                        })
                                                    }
                                                >
                                                    <SelectTrigger className="mt-1 h-9 text-xs">
                                                        <SelectValue placeholder="Seleccionar repuesto..." />
                                                    </SelectTrigger>
                                                    <SelectContent>
                                                        {products.map((p) => (
                                                            <SelectItem
                                                                key={p.id}
                                                                value={String(
                                                                    p.id,
                                                                )}
                                                            >
                                                                {p.sku} —{' '}
                                                                {p.name} (
                                                                {formatMoney(
                                                                    p.effective_price,
                                                                    company.currency_symbol,
                                                                )}
                                                                )
                                                            </SelectItem>
                                                        ))}
                                                    </SelectContent>
                                                </Select>
                                            ) : (
                                                <Select
                                                    value={line.service_id}
                                                    onValueChange={(value) =>
                                                        updateDraftLine(index, {
                                                            service_id: value,
                                                        })
                                                    }
                                                >
                                                    <SelectTrigger className="mt-1 h-9 text-xs">
                                                        <SelectValue placeholder="Seleccionar servicio..." />
                                                    </SelectTrigger>
                                                    <SelectContent>
                                                        {services.map((s) => (
                                                            <SelectItem
                                                                key={s.id}
                                                                value={String(
                                                                    s.id,
                                                                )}
                                                            >
                                                                {s.code} —{' '}
                                                                {s.name} (
                                                                {formatMoney(
                                                                    s.effective_price,
                                                                    company.currency_symbol,
                                                                )}
                                                                )
                                                            </SelectItem>
                                                        ))}
                                                    </SelectContent>
                                                </Select>
                                            )}
                                        </div>

                                        <div className="sm:col-span-2">
                                            <Label className="text-xs">
                                                Cant.
                                            </Label>
                                            <Input
                                                type="number"
                                                step="any"
                                                min="0.0001"
                                                className="mt-1 h-9 font-mono text-xs"
                                                value={line.quantity}
                                                onChange={(e) =>
                                                    updateDraftLine(index, {
                                                        quantity:
                                                            e.target.value,
                                                    })
                                                }
                                            />
                                        </div>

                                        <div className="flex items-end justify-end sm:col-span-1">
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                disabled={
                                                    form.data.items.length <= 1
                                                }
                                                aria-label={`Quitar línea ${index + 1}`}
                                                onClick={() =>
                                                    removeDraftLine(index)
                                                }
                                            >
                                                <Trash2 className="size-4 text-destructive" />
                                            </Button>
                                        </div>
                                    </div>
                                ))}
                            </div>

                            <div className="flex items-center justify-between border-t pt-2 text-xs">
                                <span className="text-muted-foreground">
                                    Vista previa estimada en sucursal activa
                                </span>
                                <span className="font-mono text-sm font-bold text-primary">
                                    {formatMoney(
                                        estimatedDraftTotal,
                                        company.currency_symbol,
                                    )}
                                </span>
                            </div>
                        </div>

                        <DialogFooter>
                            <DialogClose asChild>
                                <Button type="button" variant="outline">
                                    Cancelar
                                </Button>
                            </DialogClose>
                            <Button type="submit" disabled={form.processing}>
                                {form.processing
                                    ? 'Guardando...'
                                    : editingKit
                                      ? 'Actualizar kit'
                                      : 'Guardar kit'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
