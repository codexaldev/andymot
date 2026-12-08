import { Link, router, usePage } from '@inertiajs/react';
import {
    AlertCircle,
    ArrowLeft,
    Bike,
    Camera,
    CheckCircle2,
    Loader2,
    Plus,
    Search,
    Trash2,
    UserPlus,
    WifiOff,
} from 'lucide-react';
import type { ChangeEvent, FormEvent } from 'react';
import { useEffect, useRef, useState } from 'react';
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
    createDefaultInspectionChecklist,
    InspectionChecklistFields,
} from '@/components/workshop/inspection-checklist-fields';
import { QuickClientModal } from '@/components/workshop/quick-client-modal';
import { QuickVehicleModal } from '@/components/workshop/quick-vehicle-modal';
import { AppLayout } from '@/layouts/app-layout';
import {
    compressInspectionPhoto,
    formatKilobytes,
} from '@/lib/image-compression';
import {
    COMMON_BAJAJ_ISSUE_PRESETS,
    DOCUMENT_TYPE_LABELS,
    FUEL_LEVEL_LABELS,
    FUEL_TYPE_LABELS,
    SERVICE_ORDER_PAYER_TYPE_LABELS,
    SERVICE_ORDER_SERVICE_TYPE_LABELS,
} from '@/lib/labels';
import { cn } from '@/lib/utils';
import {
    index as serviceOrdersIndex,
    lookupVehicles as serviceOrdersLookupVehicles,
    store as serviceOrdersStore,
} from '@/routes/service-orders';
import type {
    ExteriorConditionTagCode,
    FuelLevelCode,
    InspectionChecklistKey,
    InspectionChecklistMap,
    InspectionItemStatusCode,
    MechanicOption,
    QuickClientOption,
    ServiceOrderPayerTypeCode,
    ServiceOrderServiceTypeCode,
    SharedPageProps,
    VehicleLookupItem,
} from '@/types';

type ReceptionPageProps = {
    mechanics: MechanicOption[];
    clients: QuickClientOption[];
    recentVehicles: VehicleLookupItem[];
    preselectedVehicle: VehicleLookupItem | null;
    canSubmit: boolean;
    canCreateClient: boolean;
    canCreateVehicle: boolean;
    photoLimits: {
        max_count: number;
        max_kb: number;
    };
};

type PendingPhoto = {
    id: string;
    file: File;
    previewUrl: string;
    compressedBytes: number;
    caption: string;
};

const FUEL_LEVELS: readonly FuelLevelCode[] = [
    'empty',
    'quarter',
    'half',
    'three_quarters',
    'full',
];

const SERVICE_TYPES: readonly ServiceOrderServiceTypeCode[] = [
    'corrective',
    'preventive',
    'warranty',
    'insurance',
];

const PAYER_TYPES: readonly ServiceOrderPayerTypeCode[] = [
    'client',
    'workshop_warranty',
    'brand_warranty',
    'insurance',
];

function nowLocalDateTimeInput(): string {
    const now = new Date();
    const pad = (n: number): string => String(n).padStart(2, '0');

    return `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}T${pad(now.getHours())}:${pad(now.getMinutes())}`;
}

export default function ServiceOrderCreate({
    mechanics,
    clients: initialClients,
    recentVehicles,
    preselectedVehicle,
    canSubmit,
    canCreateClient,
    canCreateVehicle,
    photoLimits,
}: ReceptionPageProps) {
    const { errors } = usePage<SharedPageProps>().props;

    const [clients, setClients] = useState<QuickClientOption[]>(initialClients);
    const [vehicleSearch, setVehicleSearch] = useState('');
    const [vehicleResults, setVehicleResults] =
        useState<VehicleLookupItem[]>(recentVehicles);
    const [searchingVehicles, setSearchingVehicles] = useState(false);

    const [selectedVehicle, setSelectedVehicle] =
        useState<VehicleLookupItem | null>(preselectedVehicle);
    const [clientId, setClientId] = useState<string>(
        preselectedVehicle?.current_owner_id
            ? String(preselectedVehicle.current_owner_id)
            : '',
    );

    const [initialStatus, setInitialStatus] = useState<'received' | 'quote'>(
        'received',
    );
    const [leadEmployeeId, setLeadEmployeeId] = useState<string>('none');
    const [serviceType, setServiceType] =
        useState<ServiceOrderServiceTypeCode>('corrective');
    const [payerType, setPayerType] =
        useState<ServiceOrderPayerTypeCode>('client');
    const [clientIsDriver, setClientIsDriver] = useState(true);
    const [driverName, setDriverName] = useState('');
    const [driverPhone, setDriverPhone] = useState('');
    const [mileage, setMileage] = useState<string>(
        preselectedVehicle
            ? String(preselectedVehicle.current_odometer_km)
            : '',
    );
    const [fuelLevel, setFuelLevel] = useState<FuelLevelCode>('half');
    const [gasLevel, setGasLevel] = useState<FuelLevelCode | ''>('');
    const [reportedIssue, setReportedIssue] = useState('');
    const [diagnosisNotes, setDiagnosisNotes] = useState('');
    const [estimatedDeliveryAt, setEstimatedDeliveryAt] = useState('');

    // Offline contingency mode (R-CONT-01 / CA-06-03)
    const [isContingency, setIsContingency] = useState(false);
    const [manualTicketNumber, setManualTicketNumber] = useState('');
    const [receivedAt, setReceivedAt] = useState(nowLocalDateTimeInput());

    // Bajaj 3-wheel inspection checklist
    const vehicleUsesGas =
        selectedVehicle !== null && selectedVehicle.fuel_type !== 'gasoline';
    const [checklist, setChecklist] = useState<InspectionChecklistMap>(() =>
        createDefaultInspectionChecklist(vehicleUsesGas),
    );
    const [exteriorTags, setExteriorTags] = useState<
        ExteriorConditionTagCode[]
    >([]);
    const [exteriorNotes, setExteriorNotes] = useState('');
    const [valuablesNotes, setValuablesNotes] = useState('');

    // Photos (max 4, compressed < 300 KB client-side)
    const [pendingPhotos, setPendingPhotos] = useState<PendingPhoto[]>([]);
    const [compressingPhotos, setCompressingPhotos] = useState(false);
    const [photoError, setPhotoError] = useState<string | null>(null);
    const [submitting, setSubmitting] = useState(false);

    // Quick inline modals (siblings outside <form>)
    const [clientModalOpen, setClientModalOpen] = useState(false);
    const [vehicleModalOpen, setVehicleModalOpen] = useState(false);

    const fileInputRef = useRef<HTMLInputElement | null>(null);
    const pendingPhotosRef = useRef<PendingPhoto[]>([]);

    useEffect(() => {
        pendingPhotosRef.current = pendingPhotos;
    }, [pendingPhotos]);

    useEffect(() => {
        return () => {
            for (const photo of pendingPhotosRef.current) {
                URL.revokeObjectURL(photo.previewUrl);
            }
        };
    }, []);

    // Debounced vehicle search by plate / VIN / engine / municipal code
    useEffect(() => {
        const trimmed = vehicleSearch.trim();
        if (trimmed === '') {
            setVehicleResults(recentVehicles);

            return;
        }

        const controller = new AbortController();
        const timer = window.setTimeout(() => {
            setSearchingVehicles(true);
            void fetch(
                serviceOrdersLookupVehicles.url({ query: { q: trimmed } }),
                {
                    headers: { Accept: 'application/json' },
                    signal: controller.signal,
                },
            )
                .then(async (res) => {
                    if (!res.ok) {
                        return;
                    }
                    const json = (await res.json()) as {
                        data: VehicleLookupItem[];
                    };
                    setVehicleResults(json.data);
                })
                .catch(() => {
                    // Ignore aborted requests
                })
                .finally(() => {
                    setSearchingVehicles(false);
                });
        }, 250);

        return () => {
            window.clearTimeout(timer);
            controller.abort();
        };
    }, [vehicleSearch, recentVehicles]);

    function applySelectedVehicle(vehicle: VehicleLookupItem): void {
        setSelectedVehicle(vehicle);
        setMileage(String(vehicle.current_odometer_km));

        if (vehicle.current_owner_id) {
            setClientId(String(vehicle.current_owner_id));
            setClients((prev) => {
                if (prev.some((c) => c.id === vehicle.current_owner_id)) {
                    return prev;
                }

                return [
                    {
                        id: vehicle.current_owner_id as number,
                        document_type: 'dni',
                        document_number: vehicle.current_owner_document ?? '',
                        full_name: vehicle.current_owner_name ?? 'Cliente',
                        phone_whatsapp: vehicle.current_owner_whatsapp ?? '',
                    },
                    ...prev,
                ];
            });
        }

        const usesGas = vehicle.fuel_type !== 'gasoline';
        setGasLevel(usesGas ? 'half' : '');
        setChecklist((prev) => ({
            ...prev,
            gas_tank_valve: usesGas ? 'ok' : 'not_applicable',
        }));
    }

    function handleChecklistChange(
        key: InspectionChecklistKey,
        value: InspectionItemStatusCode,
    ): void {
        setChecklist((prev) => ({ ...prev, [key]: value }));
    }

    function handleMarkAllOk(): void {
        setChecklist({
            spare_tire: 'ok',
            jack_and_wrench: 'ok',
            canopy_roof: 'ok',
            windshield: 'ok',
            wiper: 'ok',
            doors_curtains: 'ok',
            mirrors: 'ok',
            radio_speakers: 'ok',
            battery: 'ok',
            gas_tank_valve: vehicleUsesGas ? 'ok' : 'not_applicable',
            ownership_card_soat: 'ok',
        });
    }

    function handleToggleExteriorTag(tag: ExteriorConditionTagCode): void {
        setExteriorTags((prev) => {
            if (prev.includes(tag)) {
                return prev.filter((item) => item !== tag);
            }
            if (tag === 'good_condition') {
                return ['good_condition'];
            }

            return [...prev.filter((item) => item !== 'good_condition'), tag];
        });
    }

    async function handlePhotosSelected(
        event: ChangeEvent<HTMLInputElement>,
    ): Promise<void> {
        const files = Array.from(event.target.files ?? []);
        event.target.value = '';

        if (files.length === 0) {
            return;
        }

        setPhotoError(null);
        const remainingSlots = photoLimits.max_count - pendingPhotos.length;

        if (remainingSlots <= 0) {
            setPhotoError(
                `Ya alcanzaste el máximo de ${photoLimits.max_count} fotografías por orden.`,
            );

            return;
        }

        const batch = files.slice(0, remainingSlots);
        if (files.length > remainingSlots) {
            setPhotoError(
                `Solo se tomaron ${remainingSlots} foto(s) para respetar el límite máximo de ${photoLimits.max_count}.`,
            );
        }

        setCompressingPhotos(true);
        const added: PendingPhoto[] = [];

        try {
            for (const file of batch) {
                const compressed = await compressInspectionPhoto(
                    file,
                    photoLimits.max_kb,
                );
                added.push({
                    id: `${Date.now()}-${Math.random().toString(36).slice(2, 8)}`,
                    file: compressed.file,
                    previewUrl: compressed.previewUrl,
                    compressedBytes: compressed.compressedBytes,
                    caption: '',
                });
            }

            setPendingPhotos((prev) => [...prev, ...added]);
        } catch (err) {
            for (const item of added) {
                URL.revokeObjectURL(item.previewUrl);
            }
            setPhotoError(
                err instanceof Error
                    ? err.message
                    : 'No se pudo comprimir una de las fotografías seleccionadas.',
            );
        } finally {
            setCompressingPhotos(false);
        }
    }

    function handleRemovePhoto(photoId: string): void {
        setPendingPhotos((prev) => {
            const target = prev.find((item) => item.id === photoId);
            if (target) {
                URL.revokeObjectURL(target.previewUrl);
            }

            return prev.filter((item) => item.id !== photoId);
        });
    }

    function handleSubmit(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();

        if (!canSubmit || submitting) {
            return;
        }

        const formData = new FormData();
        formData.append('initial_status', initialStatus);
        formData.append('client_id', clientId);
        formData.append(
            'vehicle_id',
            selectedVehicle ? String(selectedVehicle.id) : '',
        );
        if (leadEmployeeId !== 'none') {
            formData.append('lead_employee_id', leadEmployeeId);
        }
        if (!clientIsDriver) {
            formData.append('driver_name', driverName);
            formData.append('driver_phone', driverPhone);
        }
        formData.append('service_type', serviceType);
        formData.append('payer_type', payerType);
        formData.append('mileage', mileage);
        formData.append('fuel_level', fuelLevel);
        if (vehicleUsesGas && gasLevel !== '') {
            formData.append('gas_level', gasLevel);
        }
        formData.append('reported_issue', reportedIssue);
        if (diagnosisNotes.trim() !== '') {
            formData.append('diagnosis_notes', diagnosisNotes);
        }
        if (estimatedDeliveryAt !== '') {
            formData.append('estimated_delivery_at', estimatedDeliveryAt);
        }
        formData.append('is_contingency', isContingency ? '1' : '0');
        if (isContingency) {
            formData.append('manual_ticket_number', manualTicketNumber);
            formData.append('received_at', receivedAt);
        }

        for (const [key, value] of Object.entries(checklist)) {
            formData.append(`inspection[${key}]`, value);
        }
        for (const tag of exteriorTags) {
            formData.append('inspection[exterior_condition_tags][]', tag);
        }
        if (exteriorNotes.trim() !== '') {
            formData.append('inspection[exterior_notes]', exteriorNotes);
        }
        if (valuablesNotes.trim() !== '') {
            formData.append('inspection[valuables_notes]', valuablesNotes);
        }

        pendingPhotos.forEach((photo, index) => {
            formData.append(`photos[${index}]`, photo.file);
            formData.append(`photo_captions[${index}]`, photo.caption);
        });

        setSubmitting(true);
        router.post(serviceOrdersStore.url(), formData, {
            forceFormData: true,
            preserveScroll: true,
            onFinish: () => {
                setSubmitting(false);
            },
        });
    }

    const firstPhotoServerError = Object.entries(errors).find(([key]) =>
        key.startsWith('photos'),
    )?.[1];

    return (
        <AppLayout
            title="Recepción rápida de mototaxi Bajaj"
            subtitle="Flujo continuo responsive para celular y tablet: unidad, cliente, contingencia offline, checklist 3 ruedas y fotos privadas"
        >
            <div className="flex flex-wrap items-center justify-between gap-3">
                <Button
                    variant="outline"
                    size="sm"
                    className="min-h-11 sm:min-h-9"
                    asChild
                >
                    <Link href={serviceOrdersIndex.url()}>
                        <ArrowLeft className="size-4" />
                        Volver al control de patio
                    </Link>
                </Button>

                <div className="flex flex-wrap gap-2">
                    {canCreateClient && (
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            className="min-h-11 sm:min-h-9"
                            onClick={() => setClientModalOpen(true)}
                        >
                            <UserPlus className="size-4" />
                            Nuevo cliente
                        </Button>
                    )}
                    {canCreateVehicle && (
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            className="min-h-11 sm:min-h-9"
                            onClick={() => setVehicleModalOpen(true)}
                        >
                            <Plus className="size-4" />
                            Nueva mototaxi
                        </Button>
                    )}
                </div>
            </div>

            {!canSubmit && (
                <Alert variant="warning">
                    <AlertCircle />
                    <AlertDescription>
                        Debes seleccionar una sucursal activa (no Vista Global)
                        para registrar una recepción en taller.
                    </AlertDescription>
                </Alert>
            )}

            <form onSubmit={handleSubmit} className="space-y-6 pb-8" noValidate>
                {/* STEP 1: VEHICLE & CLIENT */}
                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2 text-base">
                            <span className="inline-flex size-6 items-center justify-center rounded-full bg-primary text-xs font-bold text-primary-foreground">
                                1
                            </span>
                            Identificación de mototaxi Bajaj y cliente
                        </CardTitle>
                        <CardDescription>
                            Busca por placa, VIN/chasis, número de motor o
                            código municipal. Si es unidad nueva, créala en el
                            modal sin perder el avance.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <div className="space-y-1.5">
                            <Label htmlFor="reception_vehicle_search">
                                Buscar mototaxi (placa / VIN / motor)
                            </Label>
                            <div className="relative">
                                <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                                <Input
                                    id="reception_vehicle_search"
                                    type="search"
                                    autoCorrect="off"
                                    autoCapitalize="characters"
                                    spellCheck={false}
                                    value={vehicleSearch}
                                    onChange={(e) =>
                                        setVehicleSearch(e.target.value)
                                    }
                                    placeholder="Ej.: B1-4821, MD2A45..., AZZW..."
                                    className="min-h-12 pl-9 font-mono text-base sm:min-h-10 sm:text-sm"
                                />
                                {searchingVehicles && (
                                    <Loader2 className="absolute top-1/2 right-3 size-4 -translate-y-1/2 animate-spin text-muted-foreground" />
                                )}
                            </div>
                        </div>

                        {selectedVehicle && (
                            <div
                                role="status"
                                className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-primary/40 bg-primary/5 p-3.5"
                            >
                                <div className="space-y-0.5">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <CheckCircle2 className="size-4 text-primary" />
                                        <span className="font-mono text-sm font-bold">
                                            {selectedVehicle.plate ??
                                                'SIN PLACA'}
                                        </span>
                                        <span className="text-sm font-medium">
                                            {selectedVehicle.brand}{' '}
                                            {selectedVehicle.model}
                                        </span>
                                        <Badge variant="secondary">
                                            {
                                                FUEL_TYPE_LABELS[
                                                    selectedVehicle.fuel_type
                                                ]
                                            }
                                        </Badge>
                                    </div>
                                    <p className="font-mono text-xs text-muted-foreground">
                                        VIN: {selectedVehicle.vin ?? '—'} ·
                                        Motor:{' '}
                                        {selectedVehicle.engine_number ?? '—'} ·
                                        Último km:{' '}
                                        {selectedVehicle.current_odometer_km.toLocaleString(
                                            'es-PE',
                                        )}
                                    </p>
                                </div>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="ghost"
                                    onClick={() => setSelectedVehicle(null)}
                                >
                                    Cambiar unidad
                                </Button>
                            </div>
                        )}

                        {!selectedVehicle && (
                            <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                                {vehicleResults.map((vehicle) => (
                                    <button
                                        key={vehicle.id}
                                        type="button"
                                        onClick={() =>
                                            applySelectedVehicle(vehicle)
                                        }
                                        className="flex min-h-16 cursor-pointer flex-col items-start gap-1 rounded-lg border bg-card p-3 text-left transition-colors hover:border-primary hover:bg-primary/5 focus-visible:ring-2 focus-visible:ring-ring"
                                    >
                                        <div className="flex w-full items-center justify-between gap-2">
                                            <span className="flex items-center gap-1.5 font-mono text-sm font-bold">
                                                <Bike className="size-4 text-primary" />
                                                {vehicle.plate ?? 'SIN PLACA'}
                                            </span>
                                            <Badge
                                                variant="outline"
                                                className="text-[10px]"
                                            >
                                                {
                                                    FUEL_TYPE_LABELS[
                                                        vehicle.fuel_type
                                                    ]
                                                }
                                            </Badge>
                                        </div>
                                        <p className="text-xs font-medium text-foreground">
                                            {vehicle.brand} {vehicle.model}
                                            {vehicle.color
                                                ? ` · ${vehicle.color}`
                                                : ''}
                                        </p>
                                        <p className="truncate font-mono text-[11px] text-muted-foreground">
                                            {vehicle.current_owner_name ??
                                                'Sin propietario'}
                                        </p>
                                    </button>
                                ))}
                                {vehicleResults.length === 0 && (
                                    <div className="rounded-lg border border-dashed p-4 text-center text-xs text-muted-foreground sm:col-span-2 lg:col-span-3">
                                        No se encontraron mototaxis con ese
                                        criterio. Usa «Nueva mototaxi» para
                                        registrarla ahora.
                                    </div>
                                )}
                            </div>
                        )}
                        <InputError message={errors.vehicle_id} />

                        <div className="space-y-1.5 pt-2">
                            <Label htmlFor="reception_client_id">
                                Cliente responsable de la orden{' '}
                                <span
                                    aria-hidden="true"
                                    className="text-destructive"
                                >
                                    *
                                </span>
                            </Label>
                            <Select
                                value={clientId}
                                onValueChange={setClientId}
                            >
                                <SelectTrigger
                                    id="reception_client_id"
                                    className="min-h-12 text-base sm:min-h-10 sm:text-sm"
                                >
                                    <SelectValue placeholder="Seleccionar cliente..." />
                                </SelectTrigger>
                                <SelectContent>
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
                            <InputError message={errors.client_id} />
                        </div>
                    </CardContent>
                </Card>

                {/* STEP 2: RECEPTION DATA, DRIVER, MILEAGE, FUEL/GAS, ISSUE & CONTINGENCY */}
                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2 text-base">
                            <span className="inline-flex size-6 items-center justify-center rounded-full bg-primary text-xs font-bold text-primary-foreground">
                                2
                            </span>
                            Datos de ingreso, combustible y falla reportada
                        </CardTitle>
                        <CardDescription>
                            Define si ingresa directo a patio o como
                            presupuesto, registra chofer, odómetro, nivel de
                            combustible/gas y contingencia si hubo corte de
                            internet.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-5">
                        {/* Initial status radio group */}
                        <fieldset className="space-y-2">
                            <legend className="text-sm font-medium text-foreground">
                                Modalidad de registro
                            </legend>
                            <div className="grid grid-cols-2 gap-2.5">
                                {[
                                    {
                                        value: 'received' as const,
                                        title: 'Recibido en taller',
                                        desc: 'Ingresa inmediatamente al control de patio',
                                    },
                                    {
                                        value: 'quote' as const,
                                        title: 'Presupuesto / Cotización',
                                        desc: 'Luego se convierte a recibido en 1 clic',
                                    },
                                ].map((mode) => {
                                    const id = `initial_status_${mode.value}`;
                                    const active = initialStatus === mode.value;

                                    return (
                                        <div key={mode.value}>
                                            <input
                                                type="radio"
                                                id={id}
                                                name="initial_status"
                                                value={mode.value}
                                                checked={active}
                                                onChange={() =>
                                                    setInitialStatus(mode.value)
                                                }
                                                className="peer sr-only"
                                            />
                                            <label
                                                htmlFor={id}
                                                className={cn(
                                                    'flex min-h-14 cursor-pointer flex-col justify-center rounded-lg border p-3 transition-colors peer-focus-visible:ring-2 peer-focus-visible:ring-ring',
                                                    active
                                                        ? 'border-primary bg-primary/10 text-foreground'
                                                        : 'border-input bg-background text-muted-foreground hover:bg-muted',
                                                )}
                                            >
                                                <span className="text-sm font-semibold text-foreground">
                                                    {mode.title}
                                                </span>
                                                <span className="text-xs text-muted-foreground">
                                                    {mode.desc}
                                                </span>
                                            </label>
                                        </div>
                                    );
                                })}
                            </div>
                        </fieldset>

                        <div className="grid gap-4 sm:grid-cols-3">
                            <div className="space-y-1.5">
                                <Label htmlFor="reception_service_type">
                                    Tipo de servicio *
                                </Label>
                                <Select
                                    value={serviceType}
                                    onValueChange={(v) =>
                                        setServiceType(
                                            v as ServiceOrderServiceTypeCode,
                                        )
                                    }
                                >
                                    <SelectTrigger
                                        id="reception_service_type"
                                        className="min-h-12 sm:min-h-10"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {SERVICE_TYPES.map((item) => (
                                            <SelectItem key={item} value={item}>
                                                {
                                                    SERVICE_ORDER_SERVICE_TYPE_LABELS[
                                                        item
                                                    ]
                                                }
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.service_type} />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="reception_payer_type">
                                    Pagador *
                                </Label>
                                <Select
                                    value={payerType}
                                    onValueChange={(v) =>
                                        setPayerType(
                                            v as ServiceOrderPayerTypeCode,
                                        )
                                    }
                                >
                                    <SelectTrigger
                                        id="reception_payer_type"
                                        className="min-h-12 sm:min-h-10"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {PAYER_TYPES.map((item) => (
                                            <SelectItem key={item} value={item}>
                                                {
                                                    SERVICE_ORDER_PAYER_TYPE_LABELS[
                                                        item
                                                    ]
                                                }
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.payer_type} />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="reception_lead_employee">
                                    Mecánico líder (sucursal activa)
                                </Label>
                                <Select
                                    value={leadEmployeeId}
                                    onValueChange={setLeadEmployeeId}
                                >
                                    <SelectTrigger
                                        id="reception_lead_employee"
                                        className="min-h-12 sm:min-h-10"
                                    >
                                        <SelectValue placeholder="Por asignar..." />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="none">
                                            Por asignar después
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
                                <InputError message={errors.lead_employee_id} />
                            </div>
                        </div>

                        {/* Driver toggle */}
                        <div className="space-y-3 rounded-lg border bg-muted/20 p-3.5">
                            <div className="flex items-center justify-between gap-2">
                                <Label
                                    htmlFor="reception_client_is_driver"
                                    className="cursor-pointer text-sm font-medium"
                                >
                                    El propietario/cliente trae personalmente la
                                    unidad
                                </Label>
                                <Switch
                                    id="reception_client_is_driver"
                                    checked={clientIsDriver}
                                    onCheckedChange={setClientIsDriver}
                                />
                            </div>

                            {!clientIsDriver && (
                                <div className="grid gap-3 pt-1 sm:grid-cols-2">
                                    <div className="space-y-1.5">
                                        <Label htmlFor="reception_driver_name">
                                            Nombre del chofer
                                        </Label>
                                        <Input
                                            id="reception_driver_name"
                                            name="driver_name"
                                            autoComplete="name"
                                            value={driverName}
                                            onChange={(e) =>
                                                setDriverName(e.target.value)
                                            }
                                            placeholder="Ej.: Miguel Condori"
                                            className="min-h-12 text-base sm:min-h-10 sm:text-sm"
                                        />
                                        <InputError
                                            message={errors.driver_name}
                                        />
                                    </div>
                                    <div className="space-y-1.5">
                                        <Label htmlFor="reception_driver_phone">
                                            Teléfono del chofer
                                        </Label>
                                        <Input
                                            id="reception_driver_phone"
                                            name="driver_phone"
                                            type="tel"
                                            inputMode="tel"
                                            autoComplete="tel"
                                            value={driverPhone}
                                            onChange={(e) =>
                                                setDriverPhone(e.target.value)
                                            }
                                            placeholder="+51987654321"
                                            className="min-h-12 font-mono text-base sm:min-h-10 sm:text-sm"
                                        />
                                        <InputError
                                            message={errors.driver_phone}
                                        />
                                    </div>
                                </div>
                            )}
                        </div>

                        {/* Mileage & estimated delivery */}
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label htmlFor="reception_mileage">
                                    Kilometraje de ingreso (km){' '}
                                    <span
                                        aria-hidden="true"
                                        className="text-destructive"
                                    >
                                        *
                                    </span>
                                </Label>
                                <Input
                                    id="reception_mileage"
                                    name="mileage"
                                    inputMode="numeric"
                                    value={mileage}
                                    onChange={(e) =>
                                        setMileage(
                                            e.target.value.replace(
                                                /[^0-9]/g,
                                                '',
                                            ),
                                        )
                                    }
                                    placeholder="Ej.: 18650"
                                    className="min-h-12 font-mono text-base sm:min-h-10 sm:text-sm"
                                    aria-invalid={Boolean(errors.mileage)}
                                    required
                                />
                                <InputError message={errors.mileage} />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="reception_estimated_delivery">
                                    Entrega estimada (opcional)
                                </Label>
                                <Input
                                    id="reception_estimated_delivery"
                                    name="estimated_delivery_at"
                                    type="datetime-local"
                                    value={estimatedDeliveryAt}
                                    onChange={(e) =>
                                        setEstimatedDeliveryAt(e.target.value)
                                    }
                                    className="min-h-12 text-base sm:min-h-10 sm:text-sm"
                                />
                                <InputError
                                    message={errors.estimated_delivery_at}
                                />
                            </div>
                        </div>

                        {/* Fuel level radio strip */}
                        <div className="grid gap-4 md:grid-cols-2">
                            <fieldset className="space-y-2">
                                <legend className="text-sm font-medium text-foreground">
                                    Nivel de combustible (Gasolina) *
                                </legend>
                                <div className="grid grid-cols-5 gap-1.5">
                                    {FUEL_LEVELS.map((level) => {
                                        const id = `fuel_level_${level}`;
                                        const active = fuelLevel === level;

                                        return (
                                            <div key={level}>
                                                <input
                                                    type="radio"
                                                    id={id}
                                                    name="fuel_level"
                                                    value={level}
                                                    checked={active}
                                                    onChange={() =>
                                                        setFuelLevel(level)
                                                    }
                                                    className="peer sr-only"
                                                />
                                                <label
                                                    htmlFor={id}
                                                    className={cn(
                                                        'flex min-h-12 cursor-pointer items-center justify-center rounded-md border px-1.5 text-center text-xs font-semibold transition-colors peer-focus-visible:ring-2 peer-focus-visible:ring-ring sm:min-h-10',
                                                        active
                                                            ? 'border-primary bg-primary text-primary-foreground'
                                                            : 'border-input bg-background text-muted-foreground hover:bg-muted',
                                                    )}
                                                >
                                                    {FUEL_LEVEL_LABELS[level]}
                                                </label>
                                            </div>
                                        );
                                    })}
                                </div>
                                <InputError message={errors.fuel_level} />
                            </fieldset>

                            {vehicleUsesGas && (
                                <fieldset className="space-y-2">
                                    <legend className="text-sm font-medium text-foreground">
                                        Nivel de gas (GLP / GNV)
                                    </legend>
                                    <div className="grid grid-cols-5 gap-1.5">
                                        {FUEL_LEVELS.map((level) => {
                                            const id = `gas_level_${level}`;
                                            const active = gasLevel === level;

                                            return (
                                                <div key={level}>
                                                    <input
                                                        type="radio"
                                                        id={id}
                                                        name="gas_level"
                                                        value={level}
                                                        checked={active}
                                                        onChange={() =>
                                                            setGasLevel(level)
                                                        }
                                                        className="peer sr-only"
                                                    />
                                                    <label
                                                        htmlFor={id}
                                                        className={cn(
                                                            'flex min-h-12 cursor-pointer items-center justify-center rounded-md border px-1.5 text-center text-xs font-semibold transition-colors peer-focus-visible:ring-2 peer-focus-visible:ring-ring sm:min-h-10',
                                                            active
                                                                ? 'border-amber-600 bg-amber-600 text-white'
                                                                : 'border-input bg-background text-muted-foreground hover:bg-muted',
                                                        )}
                                                    >
                                                        {
                                                            FUEL_LEVEL_LABELS[
                                                                level
                                                            ]
                                                        }
                                                    </label>
                                                </div>
                                            );
                                        })}
                                    </div>
                                    <InputError message={errors.gas_level} />
                                </fieldset>
                            )}
                        </div>

                        {/* Reported issue + quick tap chips */}
                        <div className="space-y-2">
                            <Label htmlFor="reception_reported_issue">
                                Falla reportada / motivo de ingreso{' '}
                                <span
                                    aria-hidden="true"
                                    className="text-destructive"
                                >
                                    *
                                </span>
                            </Label>
                            <div className="flex flex-wrap gap-1.5">
                                {COMMON_BAJAJ_ISSUE_PRESETS.map((preset) => (
                                    <button
                                        key={preset}
                                        type="button"
                                        onClick={() =>
                                            setReportedIssue((prev) =>
                                                prev.trim() === ''
                                                    ? preset
                                                    : `${prev.trim()}. ${preset}`,
                                            )
                                        }
                                        className="min-h-9 cursor-pointer rounded-full border border-dashed border-border bg-muted/40 px-3 py-1 text-xs text-muted-foreground transition-colors hover:border-primary hover:text-foreground"
                                    >
                                        + {preset}
                                    </button>
                                ))}
                            </div>
                            <Textarea
                                id="reception_reported_issue"
                                name="reported_issue"
                                rows={3}
                                value={reportedIssue}
                                onChange={(e) =>
                                    setReportedIssue(e.target.value)
                                }
                                placeholder="Describe la falla que indica el cliente o chofer..."
                                className="text-base sm:text-sm"
                                aria-invalid={Boolean(errors.reported_issue)}
                                required
                            />
                            <InputError message={errors.reported_issue} />
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="reception_diagnosis_notes">
                                Observación técnica preliminar (opcional)
                            </Label>
                            <Textarea
                                id="reception_diagnosis_notes"
                                name="diagnosis_notes"
                                rows={2}
                                value={diagnosisNotes}
                                onChange={(e) =>
                                    setDiagnosisNotes(e.target.value)
                                }
                                placeholder="Notas iniciales del recepcionista o mecánico..."
                                className="text-base sm:text-sm"
                            />
                        </div>

                        {/* Offline contingency block (R-CONT-01 / CA-06-03) */}
                        <div className="space-y-3 rounded-lg border border-amber-300 bg-amber-50/60 p-4">
                            <div className="flex items-center justify-between gap-3">
                                <div className="flex items-start gap-2.5">
                                    <WifiOff className="mt-0.5 size-4 shrink-0 text-amber-800" />
                                    <div>
                                        <Label
                                            htmlFor="reception_contingency_toggle"
                                            className="cursor-pointer text-sm font-semibold text-amber-950"
                                        >
                                            Modo contingencia (carga posterior
                                            por caída de internet)
                                        </Label>
                                        <p className="text-xs text-amber-900/80">
                                            Registra el ticket físico manual y
                                            la fecha/hora real de ingreso. El
                                            sistema guardará y auditará también
                                            la hora exacta de digitación.
                                        </p>
                                    </div>
                                </div>
                                <Switch
                                    id="reception_contingency_toggle"
                                    checked={isContingency}
                                    onCheckedChange={setIsContingency}
                                />
                            </div>

                            {isContingency && (
                                <div className="grid gap-3 pt-1 sm:grid-cols-2">
                                    <div className="space-y-1.5">
                                        <Label htmlFor="reception_manual_ticket">
                                            N° de ticket / hoja manual *
                                        </Label>
                                        <Input
                                            id="reception_manual_ticket"
                                            name="manual_ticket_number"
                                            autoCorrect="off"
                                            autoCapitalize="characters"
                                            spellCheck={false}
                                            value={manualTicketNumber}
                                            onChange={(e) =>
                                                setManualTicketNumber(
                                                    e.target.value.toUpperCase(),
                                                )
                                            }
                                            placeholder="Ej.: MAN-SUC01-0021"
                                            className="min-h-12 bg-background font-mono text-base uppercase sm:min-h-10 sm:text-sm"
                                            aria-invalid={Boolean(
                                                errors.manual_ticket_number,
                                            )}
                                            required
                                        />
                                        <InputError
                                            message={
                                                errors.manual_ticket_number
                                            }
                                        />
                                    </div>

                                    <div className="space-y-1.5">
                                        <Label htmlFor="reception_received_at">
                                            Fecha y hora real de recepción *
                                        </Label>
                                        <Input
                                            id="reception_received_at"
                                            name="received_at"
                                            type="datetime-local"
                                            value={receivedAt}
                                            onChange={(e) =>
                                                setReceivedAt(e.target.value)
                                            }
                                            className="min-h-12 bg-background text-base sm:min-h-10 sm:text-sm"
                                            aria-invalid={Boolean(
                                                errors.received_at,
                                            )}
                                            required
                                        />
                                        <InputError
                                            message={errors.received_at}
                                        />
                                    </div>
                                </div>
                            )}
                        </div>
                    </CardContent>
                </Card>

                {/* STEP 3: BAJAJ 3-WHEEL INSPECTION & PRIVATE COMPRESSED PHOTOS */}
                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2 text-base">
                            <span className="inline-flex size-6 items-center justify-center rounded-full bg-primary text-xs font-bold text-primary-foreground">
                                3
                            </span>
                            Inspección Bajaj 3 ruedas y evidencia fotográfica
                        </CardTitle>
                        <CardDescription>
                            Verifica los 11 componentes clave del mototaxi y
                            adjunta hasta {photoLimits.max_count} fotos (se
                            comprimen automáticamente a &lt;{' '}
                            {photoLimits.max_kb} KB y se re-codifican en disco
                            privado).
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-6">
                        <InspectionChecklistFields
                            checklist={checklist}
                            exteriorTags={exteriorTags}
                            exteriorNotes={exteriorNotes}
                            valuablesNotes={valuablesNotes}
                            usesGas={vehicleUsesGas}
                            idPrefix="reception"
                            onChecklistChange={handleChecklistChange}
                            onMarkAllOk={handleMarkAllOk}
                            onToggleExteriorTag={handleToggleExteriorTag}
                            onExteriorNotesChange={setExteriorNotes}
                            onValuablesNotesChange={setValuablesNotes}
                            errors={{
                                exterior_notes:
                                    errors['inspection.exterior_notes'],
                                valuables_notes:
                                    errors['inspection.valuables_notes'],
                            }}
                        />

                        <div className="space-y-3 border-t pt-5">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <div>
                                    <p className="text-sm font-semibold text-foreground">
                                        Fotografías de recepción (
                                        {pendingPhotos.length}/
                                        {photoLimits.max_count})
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        Comprimidas en tu dispositivo (&lt;{' '}
                                        {photoLimits.max_kb} KB) antes de
                                        subirse y almacenadas en disco privado.
                                    </p>
                                </div>

                                <div>
                                    <input
                                        ref={fileInputRef}
                                        type="file"
                                        accept="image/jpeg,image/png,image/webp"
                                        capture="environment"
                                        multiple
                                        onChange={(e) => {
                                            void handlePhotosSelected(e);
                                        }}
                                        className="sr-only"
                                        aria-label="Seleccionar o tomar fotografías de inspección"
                                    />
                                    <Button
                                        type="button"
                                        variant="outline"
                                        className="min-h-11 sm:min-h-9"
                                        disabled={
                                            compressingPhotos ||
                                            pendingPhotos.length >=
                                                photoLimits.max_count
                                        }
                                        onClick={() =>
                                            fileInputRef.current?.click()
                                        }
                                    >
                                        {compressingPhotos ? (
                                            <Loader2 className="size-4 animate-spin" />
                                        ) : (
                                            <Camera className="size-4" />
                                        )}
                                        {compressingPhotos
                                            ? 'Comprimiendo...'
                                            : 'Tomar / adjuntar foto'}
                                    </Button>
                                </div>
                            </div>

                            {(photoError || firstPhotoServerError) && (
                                <Alert variant="destructive" role="alert">
                                    <AlertCircle />
                                    <AlertDescription>
                                        {photoError ?? firstPhotoServerError}
                                    </AlertDescription>
                                </Alert>
                            )}

                            {pendingPhotos.length > 0 && (
                                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                                    {pendingPhotos.map((photo, index) => (
                                        <div
                                            key={photo.id}
                                            className="space-y-2 rounded-lg border bg-muted/20 p-2.5"
                                        >
                                            <div className="relative aspect-4/3 overflow-hidden rounded-md bg-muted">
                                                <img
                                                    src={photo.previewUrl}
                                                    alt={
                                                        photo.caption ||
                                                        `Foto de inspección ${index + 1}`
                                                    }
                                                    className="size-full object-cover"
                                                />
                                                <Badge
                                                    variant="secondary"
                                                    className="absolute bottom-1.5 left-1.5 font-mono text-[10px]"
                                                >
                                                    {formatKilobytes(
                                                        photo.compressedBytes,
                                                    )}
                                                </Badge>
                                                <Button
                                                    type="button"
                                                    size="icon"
                                                    variant="destructive"
                                                    className="absolute top-1.5 right-1.5 size-8"
                                                    aria-label={`Quitar foto ${index + 1}`}
                                                    onClick={() =>
                                                        handleRemovePhoto(
                                                            photo.id,
                                                        )
                                                    }
                                                >
                                                    <Trash2 className="size-3.5" />
                                                </Button>
                                            </div>
                                            <Input
                                                value={photo.caption}
                                                onChange={(e) =>
                                                    setPendingPhotos((prev) =>
                                                        prev.map((item) =>
                                                            item.id === photo.id
                                                                ? {
                                                                      ...item,
                                                                      caption:
                                                                          e
                                                                              .target
                                                                              .value,
                                                                  }
                                                                : item,
                                                        ),
                                                    )
                                                }
                                                placeholder="Ej.: Frontal, lateral izq., daño..."
                                                aria-label={`Descripción de foto ${index + 1}`}
                                                className="min-h-10 text-sm sm:min-h-8 sm:text-xs"
                                            />
                                        </div>
                                    ))}
                                </div>
                            )}
                        </div>
                    </CardContent>
                </Card>

                {/* Sticky bottom action bar for mobile/tablet thumb reach */}
                <div className="sticky bottom-3 z-10 flex flex-wrap items-center justify-between gap-3 rounded-xl border bg-card/95 p-3 shadow-md backdrop-blur-xs">
                    <div className="text-xs text-muted-foreground">
                        {selectedVehicle ? (
                            <span>
                                Unidad:{' '}
                                <strong className="font-mono text-foreground">
                                    {selectedVehicle.plate ?? 'SIN PLACA'}
                                </strong>{' '}
                                · {pendingPhotos.length}/{photoLimits.max_count}{' '}
                                foto(s)
                            </span>
                        ) : (
                            <span>
                                Selecciona una mototaxi y cliente para completar
                                la recepción.
                            </span>
                        )}
                    </div>
                    <Button
                        type="submit"
                        size="lg"
                        className="min-h-12 w-full sm:w-auto"
                        disabled={!canSubmit || submitting || compressingPhotos}
                    >
                        {submitting ? (
                            <>
                                <Loader2 className="size-4 animate-spin" />
                                Guardando orden...
                            </>
                        ) : initialStatus === 'quote' ? (
                            'Registrar presupuesto y ver ticket'
                        ) : (
                            'Registrar ingreso y emitir Ticket 80 mm'
                        )}
                    </Button>
                </div>
            </form>

            {/* Sibling modals outside <form> (never nested) */}
            <QuickClientModal
                open={clientModalOpen}
                onOpenChange={setClientModalOpen}
                onCreated={(newClient) => {
                    setClients((prev) => [newClient, ...prev]);
                    setClientId(String(newClient.id));
                }}
            />

            <QuickVehicleModal
                open={vehicleModalOpen}
                onOpenChange={setVehicleModalOpen}
                clients={clients}
                defaultOwnerId={clientId}
                onCreated={(newVehicle) => {
                    setVehicleResults((prev) => [newVehicle, ...prev]);
                    applySelectedVehicle(newVehicle);
                }}
            />
        </AppLayout>
    );
}
