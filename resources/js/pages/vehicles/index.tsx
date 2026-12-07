import { Link, router, useForm, usePage } from '@inertiajs/react';
import { Bike, Eye, FilterX, Info, Pencil, Plus, Search } from 'lucide-react';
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
import { Textarea } from '@/components/ui/textarea';
import { AppLayout } from '@/layouts/app-layout';
import {
    ACTIVE_STATUS_LABELS,
    BAJAJ_MODEL_SUGGESTIONS,
    DOCUMENT_TYPE_LABELS,
    FUEL_TYPE_LABELS,
} from '@/lib/labels';
import {
    index as vehiclesIndex,
    show as vehiclesShow,
    store as vehiclesStore,
    update as vehiclesUpdate,
} from '@/routes/vehicles';
import type {
    ClientOption,
    FuelTypeCode,
    PaginatedResponse,
    SharedPageProps,
    VehicleItem,
} from '@/types';

type VehiclesPageProps = {
    vehicles: PaginatedResponse<VehicleItem>;
    clients: ClientOption[];
    canCreate: boolean;
    canUpdate: boolean;
    filters: {
        fuel_type: string;
        without_plate: boolean;
        search: string;
    };
};

type VehicleFormState = {
    plate: string;
    vin: string;
    engine_number: string;
    municipal_code: string;
    brand: string;
    model: string;
    year: string;
    color: string;
    engine_displacement_cc: string;
    fuel_type: FuelTypeCode;
    current_odometer_km: string;
    current_owner_id: string;
    notes: string;
    is_active: boolean;
};

const FUEL_TYPES: FuelTypeCode[] = [
    'gasoline',
    'lpg',
    'cng',
    'dual_lpg',
    'dual_cng',
];

export default function VehiclesIndex({
    vehicles,
    clients,
    canCreate,
    canUpdate,
    filters,
}: VehiclesPageProps) {
    const { auth } = usePage<SharedPageProps>().props;
    const [search, setSearch] = useState(filters.search);
    const [fuelTypeFilter, setFuelTypeFilter] = useState(
        filters.fuel_type || 'all',
    );
    const [withoutPlate, setWithoutPlate] = useState(filters.without_plate);
    const [dialogOpen, setDialogOpen] = useState(false);
    const [editingVehicle, setEditingVehicle] = useState<VehicleItem | null>(
        null,
    );

    const form = useForm<VehicleFormState>({
        plate: '',
        vin: '',
        engine_number: '',
        municipal_code: '',
        brand: 'Bajaj',
        model: 'Torito RE 4T',
        year: String(new Date().getFullYear()),
        color: '',
        engine_displacement_cc: '200',
        fuel_type: 'gasoline',
        current_odometer_km: '0',
        current_owner_id: '',
        notes: '',
        is_active: true,
    });

    function handleFilter(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        router.get(
            vehiclesIndex.url(),
            {
                search: search || undefined,
                fuel_type:
                    fuelTypeFilter !== 'all' ? fuelTypeFilter : undefined,
                without_plate: withoutPlate ? '1' : undefined,
            },
            { preserveState: true, replace: true },
        );
    }

    function handleResetFilters(): void {
        setSearch('');
        setFuelTypeFilter('all');
        setWithoutPlate(false);
        router.get(vehiclesIndex.url(), {}, { replace: true });
    }

    function openCreate(): void {
        setEditingVehicle(null);
        form.setData({
            plate: '',
            vin: '',
            engine_number: '',
            municipal_code: '',
            brand: 'Bajaj',
            model: 'Torito RE 4T',
            year: String(new Date().getFullYear()),
            color: '',
            engine_displacement_cc: '200',
            fuel_type: 'gasoline',
            current_odometer_km: '0',
            current_owner_id: '',
            notes: '',
            is_active: true,
        });
        form.clearErrors();
        setDialogOpen(true);
    }

    function openEdit(vehicle: VehicleItem): void {
        setEditingVehicle(vehicle);
        form.setData({
            plate: vehicle.plate ?? '',
            vin: vehicle.vin ?? '',
            engine_number: vehicle.engine_number ?? '',
            municipal_code: vehicle.municipal_code ?? '',
            brand: vehicle.brand,
            model: vehicle.model,
            year: vehicle.year !== null ? String(vehicle.year) : '',
            color: vehicle.color ?? '',
            engine_displacement_cc:
                vehicle.engine_displacement_cc !== null
                    ? String(vehicle.engine_displacement_cc)
                    : '',
            fuel_type: vehicle.fuel_type,
            current_odometer_km: String(vehicle.current_odometer_km),
            current_owner_id:
                vehicle.current_owner_id !== null
                    ? String(vehicle.current_owner_id)
                    : '',
            notes: vehicle.notes,
            is_active: vehicle.is_active,
        });
        form.clearErrors();
        setDialogOpen(true);
    }

    function handleSubmit(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();

        form.transform((data) => ({
            ...data,
            year: data.year === '' ? null : Number(data.year),
            engine_displacement_cc:
                data.engine_displacement_cc === ''
                    ? null
                    : Number(data.engine_displacement_cc),
            current_odometer_km:
                data.current_odometer_km === ''
                    ? 0
                    : Number(data.current_odometer_km),
            current_owner_id:
                data.current_owner_id === ''
                    ? null
                    : Number(data.current_owner_id),
        }));

        if (editingVehicle) {
            form.put(vehiclesUpdate.url(editingVehicle.id), {
                preserveScroll: true,
                onSuccess: () => setDialogOpen(false),
            });

            return;
        }

        form.post(vehiclesStore.url(), {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                setDialogOpen(false);
            },
        });
    }

    return (
        <AppLayout
            title="Mototaxis Bajaj"
            subtitle="Registro especializado de unidades Bajaj de 3 ruedas (Torito / Maxima), con o sin placa, compartido entre sucursales"
        >
            <Card>
                <CardHeader className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div className="space-y-1">
                        <CardTitle className="flex flex-wrap items-center gap-2">
                            <Bike className="size-5 text-primary" />
                            <span>
                                Mototaxis registradas ({vehicles.total})
                            </span>
                            <Badge variant="outline">
                                Compartido entre sucursales
                            </Badge>
                        </CardTitle>
                        <CardDescription>
                            Admite unidades con placa única normalizada o sin
                            placa identificadas mediante VIN/chasis o número de
                            motor.
                        </CardDescription>
                    </div>
                    {auth.can.create_vehicles && (
                        <Button
                            type="button"
                            onClick={openCreate}
                            disabled={!canCreate}
                            title={
                                !canCreate
                                    ? 'Selecciona una sucursal activa para registrar mototaxis.'
                                    : undefined
                            }
                        >
                            <Plus className="size-4" />
                            Registrar mototaxi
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
                                <Label htmlFor="vehicle_search">Buscar</Label>
                                <Input
                                    id="vehicle_search"
                                    type="search"
                                    placeholder="Placa, VIN, motor o propietario..."
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                />
                            </div>

                            <div className="space-y-1">
                                <Label htmlFor="vehicle_fuel_filter">
                                    Combustible
                                </Label>
                                <Select
                                    value={fuelTypeFilter}
                                    onValueChange={setFuelTypeFilter}
                                >
                                    <SelectTrigger id="vehicle_fuel_filter">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            Todos
                                        </SelectItem>
                                        {FUEL_TYPES.map((fuel) => (
                                            <SelectItem key={fuel} value={fuel}>
                                                {FUEL_TYPE_LABELS[fuel]}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="flex items-end pb-1">
                                <div className="flex items-center gap-2">
                                    <Switch
                                        id="vehicle_without_plate"
                                        checked={withoutPlate}
                                        onCheckedChange={setWithoutPlate}
                                    />
                                    <Label htmlFor="vehicle_without_plate">
                                        Solo unidades sin placa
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

                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full text-left text-sm">
                            <thead className="border-b bg-muted/50 text-xs text-muted-foreground uppercase">
                                <tr>
                                    <th className="px-4 py-3">
                                        Identificación
                                    </th>
                                    <th className="px-4 py-3">Unidad Bajaj</th>
                                    <th className="px-4 py-3">Combustible</th>
                                    <th className="px-4 py-3">Kilometraje</th>
                                    <th className="px-4 py-3">
                                        Propietario vigente
                                    </th>
                                    <th className="px-4 py-3">Estado</th>
                                    <th className="px-4 py-3 text-right">
                                        Acciones
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {vehicles.data.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={7}
                                            className="px-4 py-8 text-center text-muted-foreground"
                                        >
                                            No se encontraron mototaxis con los
                                            filtros aplicados.
                                        </td>
                                    </tr>
                                ) : (
                                    vehicles.data.map((vehicle) => (
                                        <tr key={vehicle.id}>
                                            <td className="px-4 py-3 text-xs">
                                                <div className="flex flex-wrap items-center gap-1.5">
                                                    {vehicle.plate ? (
                                                        <Badge
                                                            variant="default"
                                                            className="font-mono"
                                                        >
                                                            {vehicle.plate}
                                                        </Badge>
                                                    ) : (
                                                        <Badge variant="warning">
                                                            Sin placa
                                                        </Badge>
                                                    )}
                                                    {vehicle.municipal_code && (
                                                        <Badge
                                                            variant="outline"
                                                            className="font-mono text-[11px]"
                                                        >
                                                            Mun.:{' '}
                                                            {
                                                                vehicle.municipal_code
                                                            }
                                                        </Badge>
                                                    )}
                                                </div>
                                                {vehicle.vin && (
                                                    <p className="mt-1 font-mono text-[11px] text-muted-foreground">
                                                        VIN: {vehicle.vin}
                                                    </p>
                                                )}
                                                {vehicle.engine_number && (
                                                    <p className="font-mono text-[11px] text-muted-foreground">
                                                        Motor:{' '}
                                                        {vehicle.engine_number}
                                                    </p>
                                                )}
                                            </td>
                                            <td className="px-4 py-3">
                                                <p className="font-medium">
                                                    {vehicle.brand}{' '}
                                                    {vehicle.model}
                                                </p>
                                                <p className="text-xs text-muted-foreground">
                                                    {[
                                                        vehicle.year
                                                            ? String(
                                                                  vehicle.year,
                                                              )
                                                            : null,
                                                        vehicle.color,
                                                        vehicle.engine_displacement_cc
                                                            ? `${vehicle.engine_displacement_cc} cc`
                                                            : null,
                                                    ]
                                                        .filter(Boolean)
                                                        .join(' · ') || '—'}
                                                </p>
                                            </td>
                                            <td className="px-4 py-3 text-xs">
                                                <Badge variant="secondary">
                                                    {
                                                        FUEL_TYPE_LABELS[
                                                            vehicle.fuel_type
                                                        ]
                                                    }
                                                </Badge>
                                            </td>
                                            <td className="px-4 py-3 font-mono text-xs whitespace-nowrap">
                                                {vehicle.current_odometer_km.toLocaleString(
                                                    'es-PE',
                                                )}{' '}
                                                km
                                            </td>
                                            <td className="px-4 py-3 text-xs">
                                                {vehicle.current_owner_name ? (
                                                    <>
                                                        <p className="font-medium">
                                                            {
                                                                vehicle.current_owner_name
                                                            }
                                                        </p>
                                                        {vehicle.current_owner_document && (
                                                            <p className="font-mono text-muted-foreground">
                                                                {
                                                                    vehicle.current_owner_document
                                                                }
                                                            </p>
                                                        )}
                                                    </>
                                                ) : (
                                                    <span className="text-muted-foreground">
                                                        Sin propietario asignado
                                                    </span>
                                                )}
                                            </td>
                                            <td className="px-4 py-3">
                                                <Badge
                                                    variant={
                                                        vehicle.is_active
                                                            ? 'success'
                                                            : 'secondary'
                                                    }
                                                >
                                                    {vehicle.is_active
                                                        ? ACTIVE_STATUS_LABELS.active
                                                        : ACTIVE_STATUS_LABELS.inactive}
                                                </Badge>
                                            </td>
                                            <td className="px-4 py-3 text-right">
                                                <div className="flex justify-end gap-2">
                                                    <Button
                                                        variant="outline"
                                                        size="sm"
                                                        asChild
                                                    >
                                                        <Link
                                                            href={vehiclesShow.url(
                                                                vehicle.id,
                                                            )}
                                                        >
                                                            <Eye className="size-3.5" />
                                                            Detalle
                                                        </Link>
                                                    </Button>
                                                    {canUpdate && (
                                                        <Button
                                                            type="button"
                                                            variant="ghost"
                                                            size="sm"
                                                            onClick={() =>
                                                                openEdit(
                                                                    vehicle,
                                                                )
                                                            }
                                                        >
                                                            <Pencil className="size-3.5" />
                                                            Editar
                                                        </Button>
                                                    )}
                                                </div>
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>

                    {vehicles.last_page > 1 && (
                        <div className="flex flex-wrap items-center justify-between gap-2 text-xs text-muted-foreground">
                            <span>
                                Mostrando {vehicles.from ?? 0}–
                                {vehicles.to ?? 0} de {vehicles.total} mototaxis
                            </span>
                            <div className="flex flex-wrap gap-1">
                                {vehicles.links.map((link, index) =>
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

            <Dialog open={dialogOpen} onOpenChange={setDialogOpen}>
                <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle>
                            {editingVehicle
                                ? 'Editar mototaxi Bajaj'
                                : 'Registrar mototaxi Bajaj'}
                        </DialogTitle>
                        <DialogDescription>
                            Especializado en unidades de 3 ruedas (Torito RE
                            2T/4T, Torito Crom, Maxima Z/C).
                        </DialogDescription>
                    </DialogHeader>

                    <form
                        onSubmit={handleSubmit}
                        className="space-y-4"
                        noValidate
                    >
                        <Alert>
                            <Info />
                            <AlertDescription>
                                La placa es opcional (por ejemplo, unidades
                                nuevas o en trámite). Si no ingresa placa, debe
                                registrar obligatoriamente el{' '}
                                <strong>VIN / chasis</strong> o el{' '}
                                <strong>número de motor</strong>.
                            </AlertDescription>
                        </Alert>

                        <div className="grid gap-4 sm:grid-cols-3">
                            <div className="space-y-1.5">
                                <Label htmlFor="vehicle_plate">
                                    Placa (opcional)
                                </Label>
                                <Input
                                    id="vehicle_plate"
                                    name="plate"
                                    value={form.data.plate}
                                    onChange={(e) =>
                                        form.setData(
                                            'plate',
                                            e.target.value.toUpperCase(),
                                        )
                                    }
                                    autoCorrect="off"
                                    spellCheck={false}
                                    placeholder="B1A-482"
                                    aria-invalid={Boolean(form.errors.plate)}
                                />
                                <InputError message={form.errors.plate} />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="vehicle_vin">
                                    VIN / Serie de chasis
                                </Label>
                                <Input
                                    id="vehicle_vin"
                                    name="vin"
                                    value={form.data.vin}
                                    onChange={(e) =>
                                        form.setData(
                                            'vin',
                                            e.target.value.toUpperCase(),
                                        )
                                    }
                                    autoCorrect="off"
                                    spellCheck={false}
                                    placeholder="MD2A25BZ8PWL10482"
                                    aria-invalid={Boolean(form.errors.vin)}
                                />
                                <InputError message={form.errors.vin} />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="vehicle_engine_number">
                                    Número de motor
                                </Label>
                                <Input
                                    id="vehicle_engine_number"
                                    name="engine_number"
                                    value={form.data.engine_number}
                                    onChange={(e) =>
                                        form.setData(
                                            'engine_number',
                                            e.target.value.toUpperCase(),
                                        )
                                    }
                                    autoCorrect="off"
                                    spellCheck={false}
                                    placeholder="AZZWPL90421"
                                    aria-invalid={Boolean(
                                        form.errors.engine_number,
                                    )}
                                />
                                <InputError
                                    message={form.errors.engine_number}
                                />
                            </div>
                        </div>

                        <div className="grid gap-4 sm:grid-cols-3">
                            <div className="space-y-1.5">
                                <Label htmlFor="vehicle_brand">Marca</Label>
                                <Input
                                    id="vehicle_brand"
                                    name="brand"
                                    value={form.data.brand}
                                    onChange={(e) =>
                                        form.setData('brand', e.target.value)
                                    }
                                    placeholder="Bajaj"
                                    aria-invalid={Boolean(form.errors.brand)}
                                />
                                <InputError message={form.errors.brand} />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="vehicle_model">
                                    Modelo{' '}
                                    <span
                                        aria-hidden="true"
                                        className="text-destructive"
                                    >
                                        *
                                    </span>
                                </Label>
                                <Input
                                    id="vehicle_model"
                                    name="model"
                                    list="bajaj-model-suggestions"
                                    value={form.data.model}
                                    onChange={(e) =>
                                        form.setData('model', e.target.value)
                                    }
                                    placeholder="Torito RE 4T"
                                    required
                                    aria-invalid={Boolean(form.errors.model)}
                                />
                                <datalist id="bajaj-model-suggestions">
                                    {BAJAJ_MODEL_SUGGESTIONS.map((model) => (
                                        <option key={model} value={model} />
                                    ))}
                                </datalist>
                                <InputError message={form.errors.model} />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="vehicle_municipal_code">
                                    Código municipal (opcional)
                                </Label>
                                <Input
                                    id="vehicle_municipal_code"
                                    name="municipal_code"
                                    value={form.data.municipal_code}
                                    onChange={(e) =>
                                        form.setData(
                                            'municipal_code',
                                            e.target.value.toUpperCase(),
                                        )
                                    }
                                    placeholder="MUN-COM-204"
                                    aria-invalid={Boolean(
                                        form.errors.municipal_code,
                                    )}
                                />
                                <InputError
                                    message={form.errors.municipal_code}
                                />
                            </div>
                        </div>

                        <div className="grid gap-4 sm:grid-cols-4">
                            <div className="space-y-1.5">
                                <Label htmlFor="vehicle_year">Año</Label>
                                <Input
                                    id="vehicle_year"
                                    name="year"
                                    type="text"
                                    inputMode="numeric"
                                    maxLength={4}
                                    value={form.data.year}
                                    onChange={(e) =>
                                        form.setData(
                                            'year',
                                            e.target.value.replace(/\D/g, ''),
                                        )
                                    }
                                    placeholder="2025"
                                    aria-invalid={Boolean(form.errors.year)}
                                />
                                <InputError message={form.errors.year} />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="vehicle_color">Color</Label>
                                <Input
                                    id="vehicle_color"
                                    name="color"
                                    value={form.data.color}
                                    onChange={(e) =>
                                        form.setData('color', e.target.value)
                                    }
                                    placeholder="Rojo / Negro"
                                    aria-invalid={Boolean(form.errors.color)}
                                />
                                <InputError message={form.errors.color} />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="vehicle_cc">
                                    Cilindrada (cc)
                                </Label>
                                <Input
                                    id="vehicle_cc"
                                    name="engine_displacement_cc"
                                    type="text"
                                    inputMode="numeric"
                                    value={form.data.engine_displacement_cc}
                                    onChange={(e) =>
                                        form.setData(
                                            'engine_displacement_cc',
                                            e.target.value.replace(/\D/g, ''),
                                        )
                                    }
                                    placeholder="200"
                                    aria-invalid={Boolean(
                                        form.errors.engine_displacement_cc,
                                    )}
                                />
                                <InputError
                                    message={form.errors.engine_displacement_cc}
                                />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="vehicle_odometer">
                                    Kilometraje (km)
                                </Label>
                                <Input
                                    id="vehicle_odometer"
                                    name="current_odometer_km"
                                    type="text"
                                    inputMode="numeric"
                                    value={form.data.current_odometer_km}
                                    onChange={(e) =>
                                        form.setData(
                                            'current_odometer_km',
                                            e.target.value.replace(/\D/g, ''),
                                        )
                                    }
                                    placeholder="12500"
                                    aria-invalid={Boolean(
                                        form.errors.current_odometer_km,
                                    )}
                                />
                                <InputError
                                    message={form.errors.current_odometer_km}
                                />
                            </div>
                        </div>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label htmlFor="vehicle_fuel_type">
                                    Tipo de combustible{' '}
                                    <span
                                        aria-hidden="true"
                                        className="text-destructive"
                                    >
                                        *
                                    </span>
                                </Label>
                                <Select
                                    value={form.data.fuel_type}
                                    onValueChange={(value) =>
                                        form.setData(
                                            'fuel_type',
                                            value as FuelTypeCode,
                                        )
                                    }
                                >
                                    <SelectTrigger id="vehicle_fuel_type">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {FUEL_TYPES.map((fuel) => (
                                            <SelectItem key={fuel} value={fuel}>
                                                {FUEL_TYPE_LABELS[fuel]}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={form.errors.fuel_type} />
                            </div>

                            {!editingVehicle ? (
                                <div className="space-y-1.5">
                                    <Label htmlFor="vehicle_current_owner_id">
                                        Propietario inicial (opcional)
                                    </Label>
                                    <Select
                                        value={
                                            form.data.current_owner_id || 'none'
                                        }
                                        onValueChange={(value) =>
                                            form.setData(
                                                'current_owner_id',
                                                value === 'none' ? '' : value,
                                            )
                                        }
                                    >
                                        <SelectTrigger id="vehicle_current_owner_id">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="none">
                                                Sin asignar por ahora
                                            </SelectItem>
                                            {clients.map((client) => (
                                                <SelectItem
                                                    key={client.id}
                                                    value={String(client.id)}
                                                >
                                                    {client.full_name} (
                                                    {
                                                        DOCUMENT_TYPE_LABELS[
                                                            client.document_type
                                                        ]
                                                    }{' '}
                                                    {client.document_number})
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError
                                        message={form.errors.current_owner_id}
                                    />
                                </div>
                            ) : (
                                <div className="flex items-end">
                                    <p className="rounded-md border bg-muted/40 p-2.5 text-xs text-muted-foreground">
                                        Para cambiar el propietario vigente
                                        conservando el historial atómico, usa la
                                        acción{' '}
                                        <strong>Cambiar propietario</strong> en
                                        el detalle de la unidad.
                                    </p>
                                </div>
                            )}
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="vehicle_notes">Notas</Label>
                            <Textarea
                                id="vehicle_notes"
                                name="notes"
                                rows={2}
                                value={form.data.notes}
                                onChange={(e) =>
                                    form.setData('notes', e.target.value)
                                }
                                placeholder="Detalles de conversión GLP/GNV, carrocería, observaciones..."
                                aria-invalid={Boolean(form.errors.notes)}
                            />
                            <InputError message={form.errors.notes} />
                        </div>

                        <div className="flex items-center justify-between gap-2 rounded-lg border p-3">
                            <Label htmlFor="vehicle_is_active">
                                Unidad activa
                            </Label>
                            <Switch
                                id="vehicle_is_active"
                                checked={form.data.is_active}
                                onCheckedChange={(checked) =>
                                    form.setData('is_active', checked)
                                }
                            />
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
                                    : 'Guardar mototaxi'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
