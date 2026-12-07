import { Link, router, useForm, usePage } from '@inertiajs/react';
import {
    Clock,
    Cog,
    FilterX,
    Pencil,
    Plus,
    RotateCcw,
    Search,
    Tag,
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
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { AppLayout } from '@/layouts/app-layout';
import { formatMoney } from '@/lib/decimal';
import {
    ACTIVE_STATUS_LABELS,
    SERVICE_CATEGORY_LABELS,
    TAX_AFFECTATION_LABELS,
} from '@/lib/labels';
import {
    index as servicesIndex,
    store as servicesStore,
    update as servicesUpdate,
} from '@/routes/services';
import {
    destroy as serviceBranchPriceDestroy,
    upsert as serviceBranchPriceUpsert,
} from '@/routes/services/branch-price';
import type {
    PaginatedResponse,
    ServiceCategoryCode,
    ServiceItem,
    SharedPageProps,
    TaxAffectationCode,
} from '@/types';

type ServicesPageProps = {
    services: PaginatedResponse<ServiceItem>;
    canManage: boolean;
    canManageBranchPrices: boolean;
    filters: {
        category: string;
        tax_affectation: string;
        search: string;
    };
};

type ServiceFormState = {
    code: string;
    name: string;
    category: ServiceCategoryCode;
    description: string;
    sunat_unit_code: 'ZZ';
    tax_affectation: TaxAffectationCode;
    base_price: string;
    estimated_minutes: string;
    applies_detraction: boolean;
    is_active: boolean;
};

const SERVICE_CATEGORIES: ServiceCategoryCode[] = [
    'maintenance',
    'engine',
    'electrical',
    'bodywork',
    'brakes_suspension',
    'conversion_gas',
    'diagnostic',
    'general',
];

const TAX_AFFECTATIONS: TaxAffectationCode[] = [
    'taxed',
    'exempt',
    'unaffected',
];

export default function ServicesCatalog({
    services,
    canManage,
    canManageBranchPrices,
    filters,
}: ServicesPageProps) {
    const { auth, company, branchContext } = usePage<SharedPageProps>().props;
    const [search, setSearch] = useState(filters.search);
    const [categoryFilter, setCategoryFilter] = useState(
        filters.category || 'all',
    );
    const [taxFilter, setTaxFilter] = useState(
        filters.tax_affectation || 'all',
    );

    const [dialogOpen, setDialogOpen] = useState(false);
    const [editingService, setEditingService] = useState<ServiceItem | null>(
        null,
    );
    const [branchPriceService, setBranchPriceService] =
        useState<ServiceItem | null>(null);

    const form = useForm<ServiceFormState>({
        code: '',
        name: '',
        category: 'maintenance',
        description: '',
        sunat_unit_code: 'ZZ',
        tax_affectation: 'taxed',
        base_price: '0.00',
        estimated_minutes: '45',
        applies_detraction: false,
        is_active: true,
    });

    const branchPriceForm = useForm({
        price: '',
    });

    function handleFilter(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        router.get(
            servicesIndex.url(),
            {
                search: search || undefined,
                category: categoryFilter !== 'all' ? categoryFilter : undefined,
                tax_affectation: taxFilter !== 'all' ? taxFilter : undefined,
            },
            { preserveState: true, replace: true },
        );
    }

    function handleResetFilters(): void {
        setSearch('');
        setCategoryFilter('all');
        setTaxFilter('all');
        router.get(servicesIndex.url(), {}, { replace: true });
    }

    function openCreate(): void {
        setEditingService(null);
        form.setData({
            code: '',
            name: '',
            category: 'maintenance',
            description: '',
            sunat_unit_code: 'ZZ',
            tax_affectation: 'taxed',
            base_price: '0.00',
            estimated_minutes: '45',
            applies_detraction: false,
            is_active: true,
        });
        form.clearErrors();
        setDialogOpen(true);
    }

    function openEdit(service: ServiceItem): void {
        setEditingService(service);
        form.setData({
            code: service.code,
            name: service.name,
            category: service.category,
            description: service.description,
            sunat_unit_code: 'ZZ',
            tax_affectation: service.tax_affectation,
            base_price: service.base_price,
            estimated_minutes: String(service.estimated_minutes),
            applies_detraction: service.applies_detraction,
            is_active: service.is_active,
        });
        form.clearErrors();
        setDialogOpen(true);
    }

    function handleSubmit(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();

        form.transform((data) => ({
            ...data,
            estimated_minutes:
                data.estimated_minutes === ''
                    ? 30
                    : Number(data.estimated_minutes),
        }));

        if (editingService) {
            form.put(servicesUpdate.url(editingService.id), {
                preserveScroll: true,
                onSuccess: () => setDialogOpen(false),
            });

            return;
        }

        form.post(servicesStore.url(), {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                setDialogOpen(false);
            },
        });
    }

    function openBranchPrice(service: ServiceItem): void {
        setBranchPriceService(service);
        branchPriceForm.setData(
            'price',
            service.branch_override_price ?? service.base_price,
        );
        branchPriceForm.clearErrors();
    }

    function handleBranchPriceSubmit(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();

        if (!branchPriceService) {
            return;
        }

        branchPriceForm.put(
            serviceBranchPriceUpsert.url(branchPriceService.id),
            {
                preserveScroll: true,
                onSuccess: () => setBranchPriceService(null),
            },
        );
    }

    function handleRemoveBranchPrice(): void {
        if (!branchPriceService) {
            return;
        }

        router.delete(serviceBranchPriceDestroy.url(branchPriceService.id), {
            preserveScroll: true,
            onSuccess: () => setBranchPriceService(null),
        });
    }

    return (
        <AppLayout
            title="Servicios y mano de obra"
            subtitle="Catálogo compartido de servicios técnicos Bajaj con unidad SUNAT ZZ, afectación IGV y tarifas opcionales por sucursal"
        >
            <Card>
                <CardHeader className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div className="space-y-1">
                        <CardTitle className="flex flex-wrap items-center gap-2">
                            <Cog className="size-5 text-primary" />
                            <span>
                                Servicios registrados ({services.total})
                            </span>
                            <Badge variant="outline">
                                Unidad SUNAT ZZ obligatoria
                            </Badge>
                        </CardTitle>
                        <CardDescription>
                            {branchContext?.current_branch
                                ? `Tarifas efectivas para ${branchContext.current_branch.code} — ${branchContext.current_branch.name}.`
                                : 'En Vista Global se muestran las tarifas base del catálogo.'}
                        </CardDescription>
                    </div>
                    {auth.can.manage_services && (
                        <Button
                            type="button"
                            onClick={openCreate}
                            disabled={!canManage}
                        >
                            <Plus className="size-4" />
                            Nuevo servicio
                        </Button>
                    )}
                </CardHeader>

                <CardContent className="space-y-5">
                    <search>
                        <form
                            onSubmit={handleFilter}
                            className="grid gap-3 rounded-lg border bg-muted/30 p-4 sm:grid-cols-2 lg:grid-cols-4"
                        >
                            <div className="space-y-1">
                                <Label htmlFor="service_search">Buscar</Label>
                                <Input
                                    id="service_search"
                                    type="search"
                                    placeholder="Código o nombre del servicio..."
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                />
                            </div>

                            <div className="space-y-1">
                                <Label htmlFor="service_category_filter">
                                    Categoría
                                </Label>
                                <Select
                                    value={categoryFilter}
                                    onValueChange={setCategoryFilter}
                                >
                                    <SelectTrigger id="service_category_filter">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            Todas
                                        </SelectItem>
                                        {SERVICE_CATEGORIES.map((category) => (
                                            <SelectItem
                                                key={category}
                                                value={category}
                                            >
                                                {
                                                    SERVICE_CATEGORY_LABELS[
                                                        category
                                                    ]
                                                }
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="space-y-1">
                                <Label htmlFor="service_tax_filter">
                                    Afectación IGV
                                </Label>
                                <Select
                                    value={taxFilter}
                                    onValueChange={setTaxFilter}
                                >
                                    <SelectTrigger id="service_tax_filter">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            Todas
                                        </SelectItem>
                                        {TAX_AFFECTATIONS.map((tax) => (
                                            <SelectItem key={tax} value={tax}>
                                                {TAX_AFFECTATION_LABELS[tax]}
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
                        aria-labelledby="services-table-caption"
                        className="overflow-x-auto rounded-lg border"
                    >
                        <table className="w-full text-left text-sm">
                            <caption
                                id="services-table-caption"
                                className="sr-only"
                            >
                                Catálogo de servicios de mano de obra Bajaj
                            </caption>
                            <thead className="border-b bg-muted/50 text-xs text-muted-foreground uppercase">
                                <tr>
                                    <th scope="col" className="px-4 py-3">
                                        Código
                                    </th>
                                    <th scope="col" className="px-4 py-3">
                                        Servicio y categoría
                                    </th>
                                    <th scope="col" className="px-4 py-3">
                                        SUNAT / IGV
                                    </th>
                                    <th scope="col" className="px-4 py-3">
                                        Tiempo est.
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-4 py-3 text-right"
                                    >
                                        Tarifa vigente
                                    </th>
                                    <th scope="col" className="px-4 py-3">
                                        Estado
                                    </th>
                                    {(canManage || canManageBranchPrices) && (
                                        <th
                                            scope="col"
                                            className="px-4 py-3 text-right"
                                        >
                                            Acciones
                                        </th>
                                    )}
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {services.data.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={
                                                6 +
                                                (canManage ||
                                                canManageBranchPrices
                                                    ? 1
                                                    : 0)
                                            }
                                            className="px-4 py-8 text-center text-muted-foreground"
                                        >
                                            No se encontraron servicios con los
                                            filtros aplicados.
                                        </td>
                                    </tr>
                                ) : (
                                    services.data.map((service) => (
                                        <tr key={service.id}>
                                            <td className="px-4 py-3 font-mono text-xs font-semibold whitespace-nowrap">
                                                {service.code}
                                            </td>
                                            <td className="px-4 py-3">
                                                <div className="flex flex-wrap items-center gap-1.5">
                                                    <span className="font-medium">
                                                        {service.name}
                                                    </span>
                                                    {service.applies_detraction && (
                                                        <Badge variant="warning">
                                                            Detracción
                                                        </Badge>
                                                    )}
                                                </div>
                                                <p className="text-xs text-muted-foreground">
                                                    {
                                                        SERVICE_CATEGORY_LABELS[
                                                            service.category
                                                        ]
                                                    }
                                                </p>
                                            </td>
                                            <td className="px-4 py-3 text-xs whitespace-nowrap">
                                                <Badge
                                                    variant="outline"
                                                    className="font-mono"
                                                >
                                                    {service.sunat_unit_code}
                                                </Badge>
                                                <p className="mt-1 text-muted-foreground">
                                                    {
                                                        TAX_AFFECTATION_LABELS[
                                                            service
                                                                .tax_affectation
                                                        ]
                                                    }
                                                </p>
                                            </td>
                                            <td className="px-4 py-3 font-mono text-xs whitespace-nowrap tabular-nums">
                                                <span className="inline-flex items-center gap-1">
                                                    <Clock className="size-3.5 text-muted-foreground" />
                                                    {service.estimated_minutes}{' '}
                                                    min
                                                </span>
                                            </td>
                                            <td className="px-4 py-3 text-right font-mono text-xs whitespace-nowrap tabular-nums">
                                                <p className="text-sm font-semibold text-foreground">
                                                    {formatMoney(
                                                        service.effective_price,
                                                        company.currency_symbol,
                                                    )}
                                                </p>
                                                {service.is_branch_price_overridden ? (
                                                    <div className="mt-0.5 space-y-0.5">
                                                        <Badge variant="warning">
                                                            Precio sucursal
                                                        </Badge>
                                                        <p className="text-[11px] text-muted-foreground">
                                                            Base:{' '}
                                                            {formatMoney(
                                                                service.base_price,
                                                                company.currency_symbol,
                                                            )}
                                                        </p>
                                                    </div>
                                                ) : (
                                                    <span className="text-[11px] text-muted-foreground">
                                                        Precio base
                                                    </span>
                                                )}
                                            </td>
                                            <td className="px-4 py-3">
                                                <Badge
                                                    variant={
                                                        service.is_active
                                                            ? 'success'
                                                            : 'secondary'
                                                    }
                                                >
                                                    {service.is_active
                                                        ? ACTIVE_STATUS_LABELS.active
                                                        : ACTIVE_STATUS_LABELS.inactive}
                                                </Badge>
                                            </td>
                                            {(canManage ||
                                                canManageBranchPrices) && (
                                                <td className="px-4 py-3 text-right">
                                                    <div className="flex justify-end gap-1.5">
                                                        {canManageBranchPrices && (
                                                            <Button
                                                                type="button"
                                                                variant="outline"
                                                                size="sm"
                                                                onClick={() =>
                                                                    openBranchPrice(
                                                                        service,
                                                                    )
                                                                }
                                                            >
                                                                <Tag className="size-3.5" />
                                                                Precio sede
                                                            </Button>
                                                        )}
                                                        {canManage && (
                                                            <Button
                                                                type="button"
                                                                variant="ghost"
                                                                size="sm"
                                                                onClick={() =>
                                                                    openEdit(
                                                                        service,
                                                                    )
                                                                }
                                                            >
                                                                <Pencil className="size-3.5" />
                                                                Editar
                                                            </Button>
                                                        )}
                                                    </div>
                                                </td>
                                            )}
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>

                    {services.last_page > 1 && (
                        <div className="flex flex-wrap items-center justify-between gap-2 text-xs text-muted-foreground">
                            <span>
                                Mostrando {services.from ?? 0}–
                                {services.to ?? 0} de {services.total} servicios
                            </span>
                            <div className="flex flex-wrap gap-1">
                                {services.links.map((link, index) =>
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

            {/* Service Create / Edit Dialog */}
            <Dialog open={dialogOpen} onOpenChange={setDialogOpen}>
                <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-xl">
                    <DialogHeader>
                        <DialogTitle>
                            {editingService
                                ? 'Editar servicio'
                                : 'Registrar servicio de mano de obra'}
                        </DialogTitle>
                        <DialogDescription>
                            Los servicios se emiten obligatoriamente con código
                            de unidad SUNAT ZZ y afectación IGV.
                        </DialogDescription>
                    </DialogHeader>

                    <form
                        onSubmit={handleSubmit}
                        className="space-y-4"
                        noValidate
                    >
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label htmlFor="srv_code">
                                    Código{' '}
                                    <span
                                        aria-hidden="true"
                                        className="text-destructive"
                                    >
                                        *
                                    </span>
                                </Label>
                                <Input
                                    id="srv_code"
                                    name="code"
                                    value={form.data.code}
                                    onChange={(e) =>
                                        form.setData(
                                            'code',
                                            e.target.value.toUpperCase(),
                                        )
                                    }
                                    placeholder="SRV-MANT-5K"
                                    required
                                    aria-invalid={Boolean(form.errors.code)}
                                />
                                <InputError message={form.errors.code} />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="srv_category">
                                    Categoría{' '}
                                    <span
                                        aria-hidden="true"
                                        className="text-destructive"
                                    >
                                        *
                                    </span>
                                </Label>
                                <Select
                                    value={form.data.category}
                                    onValueChange={(value) =>
                                        form.setData(
                                            'category',
                                            value as ServiceCategoryCode,
                                        )
                                    }
                                >
                                    <SelectTrigger id="srv_category">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {SERVICE_CATEGORIES.map((category) => (
                                            <SelectItem
                                                key={category}
                                                value={category}
                                            >
                                                {
                                                    SERVICE_CATEGORY_LABELS[
                                                        category
                                                    ]
                                                }
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={form.errors.category} />
                            </div>
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="srv_name">
                                Nombre del servicio{' '}
                                <span
                                    aria-hidden="true"
                                    className="text-destructive"
                                >
                                    *
                                </span>
                            </Label>
                            <Input
                                id="srv_name"
                                name="name"
                                value={form.data.name}
                                onChange={(e) =>
                                    form.setData('name', e.target.value)
                                }
                                placeholder="Mantenimiento preventivo 5,000 km Bajaj"
                                required
                                aria-invalid={Boolean(form.errors.name)}
                            />
                            <InputError message={form.errors.name} />
                        </div>

                        <div className="grid gap-4 sm:grid-cols-3">
                            <div className="space-y-1.5">
                                <Label htmlFor="srv_sunat_unit">
                                    Unidad SUNAT
                                </Label>
                                <Input
                                    id="srv_sunat_unit"
                                    value="ZZ — Unidad (servicios)"
                                    readOnly
                                    disabled
                                />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="srv_tax">
                                    Afectación IGV{' '}
                                    <span
                                        aria-hidden="true"
                                        className="text-destructive"
                                    >
                                        *
                                    </span>
                                </Label>
                                <Select
                                    value={form.data.tax_affectation}
                                    onValueChange={(value) =>
                                        form.setData(
                                            'tax_affectation',
                                            value as TaxAffectationCode,
                                        )
                                    }
                                >
                                    <SelectTrigger id="srv_tax">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {TAX_AFFECTATIONS.map((tax) => (
                                            <SelectItem key={tax} value={tax}>
                                                {TAX_AFFECTATION_LABELS[tax]}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError
                                    message={form.errors.tax_affectation}
                                />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="srv_minutes">
                                    Tiempo est. (min){' '}
                                    <span
                                        aria-hidden="true"
                                        className="text-destructive"
                                    >
                                        *
                                    </span>
                                </Label>
                                <Input
                                    id="srv_minutes"
                                    name="estimated_minutes"
                                    type="text"
                                    inputMode="numeric"
                                    value={form.data.estimated_minutes}
                                    onChange={(e) =>
                                        form.setData(
                                            'estimated_minutes',
                                            e.target.value.replace(/\D/g, ''),
                                        )
                                    }
                                    required
                                    aria-invalid={Boolean(
                                        form.errors.estimated_minutes,
                                    )}
                                />
                                <InputError
                                    message={form.errors.estimated_minutes}
                                />
                            </div>
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="srv_base_price">
                                Precio base ({company.currency_symbol}){' '}
                                <span
                                    aria-hidden="true"
                                    className="text-destructive"
                                >
                                    *
                                </span>
                            </Label>
                            <Input
                                id="srv_base_price"
                                name="base_price"
                                type="text"
                                inputMode="decimal"
                                value={form.data.base_price}
                                onChange={(e) =>
                                    form.setData('base_price', e.target.value)
                                }
                                required
                                aria-invalid={Boolean(form.errors.base_price)}
                            />
                            <InputError message={form.errors.base_price} />
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="srv_description">Descripción</Label>
                            <Textarea
                                id="srv_description"
                                name="description"
                                rows={2}
                                value={form.data.description}
                                onChange={(e) =>
                                    form.setData('description', e.target.value)
                                }
                            />
                        </div>

                        <div className="space-y-3 rounded-lg border p-3">
                            <div className="flex items-center justify-between gap-2">
                                <Label
                                    htmlFor="srv_detraction"
                                    className="font-normal"
                                >
                                    Sujeto a detracción SUNAT (SPOT)
                                </Label>
                                <Switch
                                    id="srv_detraction"
                                    checked={form.data.applies_detraction}
                                    onCheckedChange={(checked) =>
                                        form.setData(
                                            'applies_detraction',
                                            checked,
                                        )
                                    }
                                />
                            </div>

                            <div className="flex items-center justify-between gap-2">
                                <Label htmlFor="srv_is_active">
                                    Servicio activo
                                </Label>
                                <Switch
                                    id="srv_is_active"
                                    checked={form.data.is_active}
                                    onCheckedChange={(checked) =>
                                        form.setData('is_active', checked)
                                    }
                                />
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
                                    : 'Guardar servicio'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Branch Service Price Override Dialog */}
            <Dialog
                open={branchPriceService !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setBranchPriceService(null);
                    }
                }}
            >
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>
                            Tarifa del servicio por sucursal
                        </DialogTitle>
                        <DialogDescription>
                            Sobrescritura auditada para{' '}
                            <strong className="text-foreground">
                                {branchPriceService?.name}
                            </strong>{' '}
                            en {branchContext?.current_branch?.name}. Tarifa
                            base:{' '}
                            {branchPriceService
                                ? formatMoney(
                                      branchPriceService.base_price,
                                      company.currency_symbol,
                                  )
                                : ''}
                            .
                        </DialogDescription>
                    </DialogHeader>
                    <form
                        onSubmit={handleBranchPriceSubmit}
                        className="space-y-4"
                        noValidate
                    >
                        <div className="space-y-1.5">
                            <Label htmlFor="branch_override_service_price">
                                Tarifa en esta sucursal (
                                {company.currency_symbol}){' '}
                                <span
                                    aria-hidden="true"
                                    className="text-destructive"
                                >
                                    *
                                </span>
                            </Label>
                            <Input
                                id="branch_override_service_price"
                                name="price"
                                type="text"
                                inputMode="decimal"
                                value={branchPriceForm.data.price}
                                onChange={(e) =>
                                    branchPriceForm.setData(
                                        'price',
                                        e.target.value,
                                    )
                                }
                                required
                                aria-invalid={Boolean(
                                    branchPriceForm.errors.price,
                                )}
                            />
                            <InputError
                                message={branchPriceForm.errors.price}
                            />
                        </div>

                        <DialogFooter className="flex-col gap-2 sm:flex-row sm:justify-between">
                            {branchPriceService?.is_branch_price_overridden ? (
                                <Button
                                    type="button"
                                    variant="destructive"
                                    size="sm"
                                    onClick={handleRemoveBranchPrice}
                                >
                                    <RotateCcw className="size-3.5" />
                                    Volver a tarifa base
                                </Button>
                            ) : (
                                <span />
                            )}
                            <div className="flex gap-2">
                                <DialogClose asChild>
                                    <Button type="button" variant="outline">
                                        Cancelar
                                    </Button>
                                </DialogClose>
                                <Button
                                    type="submit"
                                    disabled={branchPriceForm.processing}
                                >
                                    {branchPriceForm.processing
                                        ? 'Guardando...'
                                        : 'Guardar tarifa'}
                                </Button>
                            </div>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
