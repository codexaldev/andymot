import { Link, router, useForm } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeft,
    ArrowRightCircle,
    Bike,
    Camera,
    ClipboardCheck,
    Clock,
    FileCheck2,
    History,
    Layers,
    Loader2,
    Printer,
    RefreshCw,
    Save,
    Trash2,
    User,
    WifiOff,
    XCircle,
} from 'lucide-react';
import type { ChangeEvent, FormEvent } from 'react';
import { useEffect, useRef, useState } from 'react';
import { WhatsappPdfShareActions } from '@/components/billing/whatsapp-pdf-share-actions';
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
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Textarea } from '@/components/ui/textarea';
import {
    createDefaultInspectionChecklist,
    InspectionChecklistFields,
} from '@/components/workshop/inspection-checklist-fields';
import { ServiceOrderItemsPanel } from '@/components/workshop/service-order-items-panel';
import { AppLayout } from '@/layouts/app-layout';
import {
    compressInspectionPhoto,
    formatKilobytes,
} from '@/lib/image-compression';
import {
    DOCUMENT_TYPE_LABELS,
    FUEL_LEVEL_LABELS,
    FUEL_TYPE_LABELS,
    SERVICE_ORDER_PAYER_TYPE_LABELS,
    SERVICE_ORDER_SERVICE_TYPE_LABELS,
    SERVICE_ORDER_STATUS_LABELS,
    SERVICE_ORDER_TRANSITION_ACTION_LABELS,
} from '@/lib/labels';
import {
    index as serviceOrdersIndex,
    transition as serviceOrdersTransition,
    update as serviceOrdersUpdate,
} from '@/routes/service-orders';
import { update as serviceOrdersInspectionUpdate } from '@/routes/service-orders/inspection';
import {
    destroy as serviceOrdersPhotosDestroy,
    store as serviceOrdersPhotosStore,
} from '@/routes/service-orders/photos';
import { show as vehiclesShow } from '@/routes/vehicles';
import type {
    BankOption,
    ExteriorConditionTagCode,
    FuelLevelCode,
    InspectionChecklistKey,
    InspectionChecklistMap,
    InspectionItemStatusCode,
    MaintenanceKitItemRecord,
    MechanicOption,
    OrderCatalogProductOption,
    OrderCatalogServiceOption,
    PaymentTermOption,
    PdfShareLinkItem,
    ServiceOrderDetail,
    ServiceOrderPayerTypeCode,
    ServiceOrderServiceTypeCode,
    ServiceOrderStatusCode,
    TaxRegimeCode,
    WhatsappLinkData,
    YapeAccountOption,
} from '@/types';

type ServiceOrderShowPageProps = {
    order: ServiceOrderDetail;
    allowedTransitions: ServiceOrderStatusCode[];
    mechanics: MechanicOption[];
    maintenanceKits: MaintenanceKitItemRecord[];
    catalogProducts: OrderCatalogProductOption[];
    catalogServices: OrderCatalogServiceOption[];
    paymentTerms: PaymentTermOption[];
    banks: BankOption[];
    yapeAccounts: YapeAccountOption[];
    canUpdate: boolean;
    canTransition: boolean;
    canCancel: boolean;
    canSettle: boolean;
    canRecordAdvance: boolean;
    canViewCosts: boolean;
    maxDiscountPercent: string;
    taxContext: {
        tax_regime: TaxRegimeCode;
        discriminates_igv: boolean;
        default_igv_rate: string;
        currency_symbol: string;
    };
    receiptPdfUrl: string;
    canManagePdfLinks: boolean;
    pdfShareLinks: PdfShareLinkItem[];
    whatsappLink: WhatsappLinkData;
    photoLimits: {
        max_count: number;
        max_kb: number;
    };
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

function requiresReasonModal(target: ServiceOrderStatusCode): boolean {
    return (
        target === 'cancelled' ||
        target === 'withdrawn_unfinished' ||
        target === 'rejected'
    );
}

export default function ServiceOrderShow({
    order,
    allowedTransitions,
    mechanics,
    maintenanceKits,
    catalogProducts,
    catalogServices,
    paymentTerms,
    banks,
    yapeAccounts,
    canUpdate,
    canSettle,
    canRecordAdvance,
    canViewCosts,
    maxDiscountPercent,
    taxContext,
    receiptPdfUrl,
    canManagePdfLinks,
    pdfShareLinks,
    whatsappLink,
    photoLimits,
}: ServiceOrderShowPageProps) {
    const vehicleUsesGas = order.vehicle.fuel_type !== 'gasoline';
    const [conflictMessage, setConflictMessage] = useState<string | null>(null);
    const [transitionBusy, setTransitionBusy] = useState<string | null>(null);

    // Reason modal for cancelled / withdrawn_unfinished / rejected
    const [reasonTarget, setReasonTarget] =
        useState<ServiceOrderStatusCode | null>(null);
    const [transitionReason, setTransitionReason] = useState('');
    const [reasonError, setReasonError] = useState<string | null>(null);

    // Editable order details form
    const detailForm = useForm({
        lock_version: order.lock_version,
        lead_employee_id: order.lead_employee_id
            ? String(order.lead_employee_id)
            : 'none',
        driver_name: order.driver_name,
        driver_phone: order.driver_phone,
        service_type: order.service_type,
        payer_type: order.payer_type,
        mileage: String(order.mileage),
        fuel_level: order.fuel_level,
        gas_level: order.gas_level ?? '',
        reported_issue: order.reported_issue,
        diagnosis_notes: order.diagnosis_notes,
        estimated_delivery_at: order.estimated_delivery_input,
    });

    // Inspection checklist state
    const [checklist, setChecklist] = useState<InspectionChecklistMap>(
        () =>
            order.inspection?.checklist ??
            createDefaultInspectionChecklist(vehicleUsesGas),
    );
    const [exteriorTags, setExteriorTags] = useState<
        ExteriorConditionTagCode[]
    >(() => order.inspection?.exterior_condition_tags ?? []);
    const [exteriorNotes, setExteriorNotes] = useState(
        order.inspection?.exterior_notes ?? '',
    );
    const [valuablesNotes, setValuablesNotes] = useState(
        order.inspection?.valuables_notes ?? '',
    );
    const [savingInspection, setSavingInspection] = useState(false);

    // Additional photo upload state
    const [uploadingPhoto, setUploadingPhoto] = useState(false);
    const [photoCaption, setPhotoCaption] = useState('');
    const [photoError, setPhotoError] = useState<string | null>(null);
    const photoInputRef = useRef<HTMLInputElement | null>(null);

    // Keep lock_version and editable fields in sync after Inertia reloads
    useEffect(() => {
        detailForm.setData({
            lock_version: order.lock_version,
            lead_employee_id: order.lead_employee_id
                ? String(order.lead_employee_id)
                : 'none',
            driver_name: order.driver_name,
            driver_phone: order.driver_phone,
            service_type: order.service_type,
            payer_type: order.payer_type,
            mileage: String(order.mileage),
            fuel_level: order.fuel_level,
            gas_level: order.gas_level ?? '',
            reported_issue: order.reported_issue,
            diagnosis_notes: order.diagnosis_notes,
            estimated_delivery_at: order.estimated_delivery_input,
        });
        setChecklist(
            order.inspection?.checklist ??
                createDefaultInspectionChecklist(vehicleUsesGas),
        );
        setExteriorTags(order.inspection?.exterior_condition_tags ?? []);
        setExteriorNotes(order.inspection?.exterior_notes ?? '');
        setValuablesNotes(order.inspection?.valuables_notes ?? '');
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [order.lock_version, order.status]);

    function handleConflictResponse(status: number): boolean | undefined {
        if (status === 409) {
            setConflictMessage(
                'Conflicto de concurrencia (409): otro usuario modificó esta orden mientras la editabas. Recarga los datos actuales antes de volver a guardar.',
            );

            return false;
        }

        return undefined;
    }

    function executeTransition(
        target: ServiceOrderStatusCode,
        reason?: string,
    ): void {
        setConflictMessage(null);
        setTransitionBusy(target);

        router.post(
            serviceOrdersTransition.url(order.id),
            {
                to_status: target,
                lock_version: order.lock_version,
                reason: reason ?? null,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setReasonTarget(null);
                    setTransitionReason('');
                    setReasonError(null);
                },
                onError: (errs) => {
                    if (errs.reason) {
                        setReasonError(errs.reason);
                    }
                },
                onHttpException: (response) =>
                    handleConflictResponse(response.status),
                onFinish: () => {
                    setTransitionBusy(null);
                },
            },
        );
    }

    function handleReasonModalSubmit(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        if (!reasonTarget) {
            return;
        }

        const mustHaveReason =
            reasonTarget === 'cancelled' ||
            reasonTarget === 'withdrawn_unfinished';

        if (mustHaveReason && transitionReason.trim() === '') {
            setReasonError('Debes indicar el motivo obligatorio.');

            return;
        }

        setReasonError(null);
        executeTransition(reasonTarget, transitionReason.trim());
    }

    function handleUpdateOrder(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        setConflictMessage(null);

        detailForm.transform((data) => ({
            ...data,
            lock_version: order.lock_version,
            lead_employee_id:
                data.lead_employee_id === 'none'
                    ? null
                    : Number(data.lead_employee_id),
            mileage: Number(data.mileage || 0),
            gas_level:
                vehicleUsesGas && data.gas_level !== '' ? data.gas_level : null,
            estimated_delivery_at:
                data.estimated_delivery_at === ''
                    ? null
                    : data.estimated_delivery_at,
        }));

        detailForm.put(serviceOrdersUpdate.url(order.id), {
            preserveScroll: true,
            onHttpException: (response) =>
                handleConflictResponse(response.status),
        });
    }

    function handleSaveInspection(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        setConflictMessage(null);
        setSavingInspection(true);

        router.put(
            serviceOrdersInspectionUpdate.url(order.id),
            {
                lock_version: order.lock_version,
                ...checklist,
                exterior_condition_tags: exteriorTags,
                exterior_notes: exteriorNotes,
                valuables_notes: valuablesNotes,
            },
            {
                preserveScroll: true,
                onHttpException: (response) =>
                    handleConflictResponse(response.status),
                onFinish: () => {
                    setSavingInspection(false);
                },
            },
        );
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

    async function handleAddPhoto(
        event: ChangeEvent<HTMLInputElement>,
    ): Promise<void> {
        const file = event.target.files?.[0];
        event.target.value = '';

        if (!file) {
            return;
        }

        setPhotoError(null);
        setConflictMessage(null);
        setUploadingPhoto(true);

        try {
            const compressed = await compressInspectionPhoto(
                file,
                photoLimits.max_kb,
            );
            URL.revokeObjectURL(compressed.previewUrl);

            const formData = new FormData();
            formData.append('lock_version', String(order.lock_version));
            formData.append('photo', compressed.file);
            if (photoCaption.trim() !== '') {
                formData.append('caption', photoCaption.trim());
            }

            router.post(serviceOrdersPhotosStore.url(order.id), formData, {
                forceFormData: true,
                preserveScroll: true,
                onSuccess: () => {
                    setPhotoCaption('');
                },
                onError: (errs) => {
                    setPhotoError(
                        errs.photo ??
                            'No se pudo validar o re-codificar la fotografía.',
                    );
                },
                onHttpException: (response) =>
                    handleConflictResponse(response.status),
                onFinish: () => {
                    setUploadingPhoto(false);
                },
            });
        } catch (err) {
            setPhotoError(
                err instanceof Error
                    ? err.message
                    : 'No se pudo comprimir la fotografía seleccionada.',
            );
            setUploadingPhoto(false);
        }
    }

    function handleDeletePhoto(photoId: number): void {
        setConflictMessage(null);

        router.delete(
            serviceOrdersPhotosDestroy.url({
                serviceOrder: order.id,
                photo: photoId,
            }),
            {
                data: { lock_version: order.lock_version },
                preserveScroll: true,
                onHttpException: (response) =>
                    handleConflictResponse(response.status),
            },
        );
    }

    return (
        <AppLayout
            title={`Orden ${order.order_code}`}
            subtitle={`${order.branch_code} — ${order.branch_name} · ${order.vehicle.plate ?? 'Unidad sin placa'} (${order.vehicle.brand} ${order.vehicle.model})`}
        >
            {/* Top actions bar */}
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="flex flex-wrap items-center gap-2">
                    <Button
                        variant="outline"
                        size="sm"
                        className="min-h-11 sm:min-h-9"
                        asChild
                    >
                        <Link href={serviceOrdersIndex.url()}>
                            <ArrowLeft className="size-4" />
                            Control de patio
                        </Link>
                    </Button>
                    <Badge
                        variant={statusBadgeVariant(order.status)}
                        className="py-1 text-xs"
                    >
                        {SERVICE_ORDER_STATUS_LABELS[order.status]}
                    </Badge>
                    <Badge variant="outline" className="font-mono text-xs">
                        v{order.lock_version}
                    </Badge>
                    {order.active_invoice && (
                        <Badge variant="success" className="gap-1 font-mono">
                            <FileCheck2 className="size-3" />
                            {order.active_invoice.full_number}
                        </Badge>
                    )}
                </div>

                <Button asChild className="min-h-11 sm:min-h-9">
                    <a
                        href={receiptPdfUrl}
                        target="_blank"
                        rel="noopener noreferrer"
                    >
                        <Printer className="size-4" />
                        Ticket de recepción 80 mm (PDF)
                    </a>
                </Button>
            </div>

            {/* 409 Conflict Banner */}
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
                            Recargar datos actuales
                        </Button>
                    </AlertDescription>
                </Alert>
            )}

            {/* Contingency banner */}
            {order.is_contingency && (
                <Alert variant="warning">
                    <WifiOff />
                    <AlertDescription className="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs">
                        <span className="font-semibold">
                            Orden registrada en modo contingencia offline
                        </span>
                        {order.manual_ticket_number && (
                            <span className="font-mono">
                                Ticket manual: {order.manual_ticket_number}
                            </span>
                        )}
                        <span className="font-mono">
                            Recepción real: {order.received_at}
                        </span>
                        <span className="font-mono">
                            Digitación en sistema: {order.recorded_at}
                        </span>
                    </AlertDescription>
                </Alert>
            )}

            {/* State Machine Transition Bar */}
            {allowedTransitions.length > 0 && (
                <Card>
                    <CardHeader className="pb-3">
                        <CardTitle className="flex items-center gap-2 text-sm">
                            <ArrowRightCircle className="size-4 text-primary" />
                            Transiciones de estado disponibles
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="flex flex-wrap gap-2">
                        {allowedTransitions.map((target) => {
                            const isDestructive =
                                target === 'cancelled' ||
                                target === 'withdrawn_unfinished' ||
                                target === 'rejected';
                            const isPrimary =
                                target === 'received' ||
                                target === 'in_progress' ||
                                target === 'ready' ||
                                target === 'delivered';

                            return (
                                <Button
                                    key={target}
                                    type="button"
                                    size="sm"
                                    variant={
                                        isDestructive
                                            ? 'destructive'
                                            : isPrimary
                                              ? 'default'
                                              : 'outline'
                                    }
                                    className="min-h-11 sm:min-h-9"
                                    disabled={transitionBusy !== null}
                                    onClick={() => {
                                        if (requiresReasonModal(target)) {
                                            setReasonTarget(target);
                                            setTransitionReason('');
                                            setReasonError(null);
                                        } else {
                                            executeTransition(target);
                                        }
                                    }}
                                >
                                    {transitionBusy === target ? (
                                        <Loader2 className="size-4 animate-spin" />
                                    ) : isDestructive ? (
                                        <XCircle className="size-4" />
                                    ) : (
                                        <ArrowRightCircle className="size-4" />
                                    )}
                                    {
                                        SERVICE_ORDER_TRANSITION_ACTION_LABELS[
                                            target
                                        ]
                                    }
                                </Button>
                            );
                        })}
                    </CardContent>
                </Card>
            )}

            {/* Summary cards: Vehicle & Client */}
            <div className="grid gap-4 md:grid-cols-2">
                <Card>
                    <CardHeader className="pb-2">
                        <CardTitle className="flex items-center justify-between text-sm">
                            <span className="flex items-center gap-2">
                                <Bike className="size-4 text-primary" />
                                Mototaxi Bajaj
                            </span>
                            <Button variant="link" size="sm" asChild>
                                <Link href={vehiclesShow.url(order.vehicle.id)}>
                                    Ver ficha técnica
                                </Link>
                            </Button>
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="grid grid-cols-2 gap-2 text-xs">
                        <div>
                            <p className="text-muted-foreground">Placa</p>
                            <p className="font-mono font-bold">
                                {order.vehicle.plate ?? 'SIN PLACA'}
                            </p>
                        </div>
                        <div>
                            <p className="text-muted-foreground">Modelo</p>
                            <p className="font-medium">
                                {order.vehicle.brand} {order.vehicle.model}
                            </p>
                        </div>
                        <div>
                            <p className="text-muted-foreground">
                                VIN / Chasis
                            </p>
                            <p className="font-mono">
                                {order.vehicle.vin ?? '—'}
                            </p>
                        </div>
                        <div>
                            <p className="text-muted-foreground">Combustible</p>
                            <p className="font-medium">
                                {FUEL_TYPE_LABELS[order.vehicle.fuel_type]}
                            </p>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader className="pb-2">
                        <CardTitle className="flex items-center gap-2 text-sm">
                            <User className="size-4 text-primary" />
                            Cliente y recepción
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="grid grid-cols-2 gap-2 text-xs">
                        <div>
                            <p className="text-muted-foreground">Cliente</p>
                            <p className="font-medium">
                                {order.client.full_name}
                            </p>
                        </div>
                        <div>
                            <p className="text-muted-foreground">Documento</p>
                            <p className="font-mono">
                                {
                                    DOCUMENT_TYPE_LABELS[
                                        order.client.document_type
                                    ]
                                }{' '}
                                {order.client.document_number}
                            </p>
                        </div>
                        <div>
                            <p className="text-muted-foreground">WhatsApp</p>
                            <p className="font-mono">
                                {order.client.phone_whatsapp || '—'}
                            </p>
                        </div>
                        <div>
                            <p className="text-muted-foreground">
                                Recibido por
                            </p>
                            <p className="font-medium">
                                {order.creator_name} ({order.received_at})
                            </p>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <WhatsappPdfShareActions
                targetType="service_order"
                targetId={order.id}
                defaultFormat="80mm"
                whatsappLink={whatsappLink}
                pdfShareLinks={pdfShareLinks}
                canManagePdfLinks={canManagePdfLinks}
            />

            {/* Main tabbed workspace */}
            <Tabs defaultValue="items">
                <TabsList className="w-full justify-start overflow-x-auto">
                    <TabsTrigger value="items">
                        <Layers className="size-4" />
                        Ítems, kits y liquidación ({order.items.length})
                    </TabsTrigger>
                    <TabsTrigger value="details">
                        <Clock className="size-4" />
                        Detalles y diagnóstico
                    </TabsTrigger>
                    <TabsTrigger value="inspection">
                        <ClipboardCheck className="size-4" />
                        Inspección 3 ruedas y fotos ({order.photos.length}/
                        {photoLimits.max_count})
                    </TabsTrigger>
                    <TabsTrigger value="history">
                        <History className="size-4" />
                        Bitácora de estados ({order.status_logs.length})
                    </TabsTrigger>
                </TabsList>

                <TabsContent value="items">
                    <ServiceOrderItemsPanel
                        order={order}
                        mechanics={mechanics}
                        maintenanceKits={maintenanceKits}
                        catalogProducts={catalogProducts}
                        catalogServices={catalogServices}
                        paymentTerms={paymentTerms}
                        banks={banks}
                        yapeAccounts={yapeAccounts}
                        canUpdate={canUpdate}
                        canSettle={canSettle}
                        canRecordAdvance={canRecordAdvance}
                        canViewCosts={canViewCosts}
                        maxDiscountPercent={maxDiscountPercent}
                        taxContext={taxContext}
                        onConflict={handleConflictResponse}
                    />
                </TabsContent>

                <TabsContent value="details">
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">
                                Ficha operativa y diagnóstico
                            </CardTitle>
                            <CardDescription>
                                Cada guardado valida la versión{' '}
                                <span className="font-mono">
                                    lock_version = {order.lock_version}
                                </span>{' '}
                                para evitar sobrescrituras concurrentes.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form
                                onSubmit={handleUpdateOrder}
                                className="space-y-4"
                                noValidate
                            >
                                <div className="grid gap-4 sm:grid-cols-3">
                                    <div className="space-y-1.5">
                                        <Label htmlFor="detail_service_type">
                                            Tipo de servicio
                                        </Label>
                                        <Select
                                            disabled={!canUpdate}
                                            value={detailForm.data.service_type}
                                            onValueChange={(v) =>
                                                detailForm.setData(
                                                    'service_type',
                                                    v as ServiceOrderServiceTypeCode,
                                                )
                                            }
                                        >
                                            <SelectTrigger
                                                id="detail_service_type"
                                                className="min-h-11 sm:min-h-9"
                                            >
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {SERVICE_TYPES.map((item) => (
                                                    <SelectItem
                                                        key={item}
                                                        value={item}
                                                    >
                                                        {
                                                            SERVICE_ORDER_SERVICE_TYPE_LABELS[
                                                                item
                                                            ]
                                                        }
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    </div>

                                    <div className="space-y-1.5">
                                        <Label htmlFor="detail_payer_type">
                                            Pagador
                                        </Label>
                                        <Select
                                            disabled={!canUpdate}
                                            value={detailForm.data.payer_type}
                                            onValueChange={(v) =>
                                                detailForm.setData(
                                                    'payer_type',
                                                    v as ServiceOrderPayerTypeCode,
                                                )
                                            }
                                        >
                                            <SelectTrigger
                                                id="detail_payer_type"
                                                className="min-h-11 sm:min-h-9"
                                            >
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {PAYER_TYPES.map((item) => (
                                                    <SelectItem
                                                        key={item}
                                                        value={item}
                                                    >
                                                        {
                                                            SERVICE_ORDER_PAYER_TYPE_LABELS[
                                                                item
                                                            ]
                                                        }
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    </div>

                                    <div className="space-y-1.5">
                                        <Label htmlFor="detail_mechanic">
                                            Mecánico líder
                                        </Label>
                                        <Select
                                            disabled={!canUpdate}
                                            value={
                                                detailForm.data.lead_employee_id
                                            }
                                            onValueChange={(v) =>
                                                detailForm.setData(
                                                    'lead_employee_id',
                                                    v,
                                                )
                                            }
                                        >
                                            <SelectTrigger
                                                id="detail_mechanic"
                                                className="min-h-11 sm:min-h-9"
                                            >
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="none">
                                                    Sin asignar
                                                </SelectItem>
                                                {mechanics.map((mechanic) => (
                                                    <SelectItem
                                                        key={mechanic.id}
                                                        value={String(
                                                            mechanic.id,
                                                        )}
                                                    >
                                                        {mechanic.full_name}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                        <InputError
                                            message={
                                                detailForm.errors
                                                    .lead_employee_id
                                            }
                                        />
                                    </div>
                                </div>

                                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                                    <div className="space-y-1.5">
                                        <Label htmlFor="detail_mileage">
                                            Kilometraje (km)
                                        </Label>
                                        <Input
                                            id="detail_mileage"
                                            disabled={!canUpdate}
                                            inputMode="numeric"
                                            value={detailForm.data.mileage}
                                            onChange={(e) =>
                                                detailForm.setData(
                                                    'mileage',
                                                    e.target.value.replace(
                                                        /[^0-9]/g,
                                                        '',
                                                    ),
                                                )
                                            }
                                            className="min-h-11 font-mono sm:min-h-9"
                                        />
                                        <InputError
                                            message={detailForm.errors.mileage}
                                        />
                                    </div>

                                    <div className="space-y-1.5">
                                        <Label htmlFor="detail_fuel_level">
                                            Combustible
                                        </Label>
                                        <Select
                                            disabled={!canUpdate}
                                            value={detailForm.data.fuel_level}
                                            onValueChange={(v) =>
                                                detailForm.setData(
                                                    'fuel_level',
                                                    v as FuelLevelCode,
                                                )
                                            }
                                        >
                                            <SelectTrigger
                                                id="detail_fuel_level"
                                                className="min-h-11 sm:min-h-9"
                                            >
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {FUEL_LEVELS.map((level) => (
                                                    <SelectItem
                                                        key={level}
                                                        value={level}
                                                    >
                                                        {
                                                            FUEL_LEVEL_LABELS[
                                                                level
                                                            ]
                                                        }
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    </div>

                                    {vehicleUsesGas && (
                                        <div className="space-y-1.5">
                                            <Label htmlFor="detail_gas_level">
                                                Gas (GLP/GNV)
                                            </Label>
                                            <Select
                                                disabled={!canUpdate}
                                                value={
                                                    detailForm.data.gas_level ||
                                                    'none'
                                                }
                                                onValueChange={(v) =>
                                                    detailForm.setData(
                                                        'gas_level',
                                                        v === 'none'
                                                            ? ''
                                                            : (v as FuelLevelCode),
                                                    )
                                                }
                                            >
                                                <SelectTrigger
                                                    id="detail_gas_level"
                                                    className="min-h-11 sm:min-h-9"
                                                >
                                                    <SelectValue />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    <SelectItem value="none">
                                                        No registrado
                                                    </SelectItem>
                                                    {FUEL_LEVELS.map(
                                                        (level) => (
                                                            <SelectItem
                                                                key={level}
                                                                value={level}
                                                            >
                                                                {
                                                                    FUEL_LEVEL_LABELS[
                                                                        level
                                                                    ]
                                                                }
                                                            </SelectItem>
                                                        ),
                                                    )}
                                                </SelectContent>
                                            </Select>
                                        </div>
                                    )}

                                    <div className="space-y-1.5">
                                        <Label htmlFor="detail_estimated_delivery">
                                            Entrega estimada
                                        </Label>
                                        <Input
                                            id="detail_estimated_delivery"
                                            disabled={!canUpdate}
                                            type="datetime-local"
                                            value={
                                                detailForm.data
                                                    .estimated_delivery_at
                                            }
                                            onChange={(e) =>
                                                detailForm.setData(
                                                    'estimated_delivery_at',
                                                    e.target.value,
                                                )
                                            }
                                            className="min-h-11 sm:min-h-9"
                                        />
                                    </div>
                                </div>

                                <div className="grid gap-4 sm:grid-cols-2">
                                    <div className="space-y-1.5">
                                        <Label htmlFor="detail_driver_name">
                                            Chofer
                                        </Label>
                                        <Input
                                            id="detail_driver_name"
                                            disabled={!canUpdate}
                                            value={detailForm.data.driver_name}
                                            onChange={(e) =>
                                                detailForm.setData(
                                                    'driver_name',
                                                    e.target.value,
                                                )
                                            }
                                            placeholder="Si es distinto al propietario"
                                            className="min-h-11 sm:min-h-9"
                                        />
                                    </div>
                                    <div className="space-y-1.5">
                                        <Label htmlFor="detail_driver_phone">
                                            Teléfono del chofer
                                        </Label>
                                        <Input
                                            id="detail_driver_phone"
                                            disabled={!canUpdate}
                                            type="tel"
                                            value={detailForm.data.driver_phone}
                                            onChange={(e) =>
                                                detailForm.setData(
                                                    'driver_phone',
                                                    e.target.value,
                                                )
                                            }
                                            className="min-h-11 font-mono sm:min-h-9"
                                        />
                                    </div>
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="detail_reported_issue">
                                        Falla reportada *
                                    </Label>
                                    <Textarea
                                        id="detail_reported_issue"
                                        disabled={!canUpdate}
                                        rows={3}
                                        value={detailForm.data.reported_issue}
                                        onChange={(e) =>
                                            detailForm.setData(
                                                'reported_issue',
                                                e.target.value,
                                            )
                                        }
                                    />
                                    <InputError
                                        message={
                                            detailForm.errors.reported_issue
                                        }
                                    />
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="detail_diagnosis_notes">
                                        Diagnóstico técnico del taller
                                    </Label>
                                    <Textarea
                                        id="detail_diagnosis_notes"
                                        disabled={!canUpdate}
                                        rows={3}
                                        value={detailForm.data.diagnosis_notes}
                                        onChange={(e) =>
                                            detailForm.setData(
                                                'diagnosis_notes',
                                                e.target.value,
                                            )
                                        }
                                        placeholder="Hallazgos mecánicos/eléctricos, repuestos requeridos y recomendaciones..."
                                    />
                                </div>

                                {order.cancellation_reason && (
                                    <Alert variant="destructive">
                                        <XCircle />
                                        <AlertDescription>
                                            <strong>Motivo de cierre:</strong>{' '}
                                            {order.cancellation_reason}
                                        </AlertDescription>
                                    </Alert>
                                )}

                                {canUpdate && (
                                    <div className="flex justify-end">
                                        <Button
                                            type="submit"
                                            className="min-h-11 sm:min-h-9"
                                            disabled={detailForm.processing}
                                        >
                                            <Save className="size-4" />
                                            {detailForm.processing
                                                ? 'Guardando...'
                                                : 'Guardar cambios'}
                                        </Button>
                                    </div>
                                )}
                            </form>
                        </CardContent>
                    </Card>
                </TabsContent>

                <TabsContent value="inspection" className="space-y-6">
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">
                                Inspección Bajaj 3 ruedas
                            </CardTitle>
                            <CardDescription>
                                {order.inspection
                                    ? `Inspeccionado por ${order.inspection.inspector_name} el ${order.inspection.inspected_at}.`
                                    : 'Checklist de inspección de recepción.'}
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form
                                onSubmit={handleSaveInspection}
                                className="space-y-5"
                            >
                                <InspectionChecklistFields
                                    checklist={checklist}
                                    exteriorTags={exteriorTags}
                                    exteriorNotes={exteriorNotes}
                                    valuablesNotes={valuablesNotes}
                                    disabled={!canUpdate}
                                    usesGas={vehicleUsesGas}
                                    idPrefix="detail"
                                    onChecklistChange={handleChecklistChange}
                                    onMarkAllOk={handleMarkAllOk}
                                    onToggleExteriorTag={
                                        handleToggleExteriorTag
                                    }
                                    onExteriorNotesChange={setExteriorNotes}
                                    onValuablesNotesChange={setValuablesNotes}
                                />

                                {canUpdate && (
                                    <div className="flex justify-end">
                                        <Button
                                            type="submit"
                                            className="min-h-11 sm:min-h-9"
                                            disabled={savingInspection}
                                        >
                                            <Save className="size-4" />
                                            {savingInspection
                                                ? 'Guardando...'
                                                : 'Guardar inspección'}
                                        </Button>
                                    </div>
                                )}
                            </form>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <Camera className="size-5 text-primary" />
                                Fotografías privadas de inspección (
                                {order.photos.length}/{photoLimits.max_count})
                            </CardTitle>
                            <CardDescription>
                                Re-codificadas en servidor y almacenadas en
                                disco privado; accesibles únicamente para
                                usuarios autorizados de {order.branch_code}.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            {canUpdate &&
                                order.photos.length < photoLimits.max_count && (
                                    <div className="flex flex-wrap items-end gap-3 rounded-lg border bg-muted/20 p-3">
                                        <div className="min-w-48 flex-1 space-y-1">
                                            <Label
                                                htmlFor="new_photo_caption"
                                                className="text-xs"
                                            >
                                                Descripción opcional para la
                                                nueva foto
                                            </Label>
                                            <Input
                                                id="new_photo_caption"
                                                value={photoCaption}
                                                onChange={(e) =>
                                                    setPhotoCaption(
                                                        e.target.value,
                                                    )
                                                }
                                                placeholder="Ej.: Lateral derecho, tablero, daño previo..."
                                                className="min-h-11 sm:min-h-9"
                                            />
                                        </div>
                                        <div>
                                            <input
                                                ref={photoInputRef}
                                                type="file"
                                                accept="image/jpeg,image/png,image/webp"
                                                capture="environment"
                                                onChange={(e) => {
                                                    void handleAddPhoto(e);
                                                }}
                                                className="sr-only"
                                                aria-label="Subir fotografía de inspección"
                                            />
                                            <Button
                                                type="button"
                                                className="min-h-11 sm:min-h-9"
                                                disabled={uploadingPhoto}
                                                onClick={() =>
                                                    photoInputRef.current?.click()
                                                }
                                            >
                                                {uploadingPhoto ? (
                                                    <Loader2 className="size-4 animate-spin" />
                                                ) : (
                                                    <Camera className="size-4" />
                                                )}
                                                {uploadingPhoto
                                                    ? 'Subiendo...'
                                                    : 'Agregar fotografía'}
                                            </Button>
                                        </div>
                                    </div>
                                )}

                            {photoError && (
                                <Alert variant="destructive" role="alert">
                                    <AlertTriangle />
                                    <AlertDescription>
                                        {photoError}
                                    </AlertDescription>
                                </Alert>
                            )}

                            {order.photos.length === 0 ? (
                                <div className="rounded-lg border border-dashed p-6 text-center text-xs text-muted-foreground">
                                    No hay fotografías adjuntas en esta orden.
                                </div>
                            ) : (
                                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                                    {order.photos.map((photo) => (
                                        <figure
                                            key={photo.id}
                                            className="space-y-2 rounded-lg border bg-card p-2.5"
                                        >
                                            <div className="relative aspect-4/3 overflow-hidden rounded-md bg-muted">
                                                <a
                                                    href={photo.url}
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                >
                                                    <img
                                                        src={photo.url}
                                                        alt={
                                                            photo.caption ||
                                                            `Foto ${photo.sort_order} de orden ${order.order_code}`
                                                        }
                                                        className="size-full object-cover transition-transform hover:scale-105"
                                                    />
                                                </a>
                                                {canUpdate && (
                                                    <Button
                                                        type="button"
                                                        size="icon"
                                                        variant="destructive"
                                                        className="absolute top-1.5 right-1.5 size-8"
                                                        aria-label={`Eliminar foto ${photo.sort_order}`}
                                                        onClick={() =>
                                                            handleDeletePhoto(
                                                                photo.id,
                                                            )
                                                        }
                                                    >
                                                        <Trash2 className="size-3.5" />
                                                    </Button>
                                                )}
                                            </div>
                                            <figcaption className="flex items-center justify-between gap-2 text-xs">
                                                <span className="truncate font-medium text-foreground">
                                                    {photo.caption ||
                                                        `Foto #${photo.sort_order}`}
                                                </span>
                                                <span className="shrink-0 font-mono text-[11px] text-muted-foreground">
                                                    {formatKilobytes(
                                                        photo.size_bytes,
                                                    )}
                                                </span>
                                            </figcaption>
                                        </figure>
                                    ))}
                                </div>
                            )}
                        </CardContent>
                    </Card>
                </TabsContent>

                <TabsContent value="history">
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">
                                Bitácora inmutable de estados
                            </CardTitle>
                            <CardDescription>
                                Cada cambio de estado queda registrado de forma
                                permanente con fecha/hora, usuario y motivo.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <ol className="space-y-3">
                                {order.status_logs.map((log) => (
                                    <li
                                        key={log.id}
                                        className="rounded-lg border bg-muted/20 p-3 text-xs"
                                    >
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <div className="flex flex-wrap items-center gap-2">
                                                {log.from_status && (
                                                    <>
                                                        <Badge variant="outline">
                                                            {
                                                                SERVICE_ORDER_STATUS_LABELS[
                                                                    log
                                                                        .from_status
                                                                ]
                                                            }
                                                        </Badge>
                                                        <span className="text-muted-foreground">
                                                            →
                                                        </span>
                                                    </>
                                                )}
                                                <Badge
                                                    variant={statusBadgeVariant(
                                                        log.to_status,
                                                    )}
                                                >
                                                    {
                                                        SERVICE_ORDER_STATUS_LABELS[
                                                            log.to_status
                                                        ]
                                                    }
                                                </Badge>
                                            </div>
                                            <span className="font-mono text-muted-foreground">
                                                {log.changed_at} ·{' '}
                                                {log.changed_by_name}
                                            </span>
                                        </div>
                                        {log.reason && (
                                            <p className="mt-1.5 text-muted-foreground">
                                                {log.reason}
                                            </p>
                                        )}
                                    </li>
                                ))}
                            </ol>
                        </CardContent>
                    </Card>
                </TabsContent>
            </Tabs>

            {/* Reason dialog for cancelled / withdrawn_unfinished / rejected */}
            <Dialog
                open={reasonTarget !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setReasonTarget(null);
                    }
                }}
            >
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>
                            {reasonTarget
                                ? SERVICE_ORDER_TRANSITION_ACTION_LABELS[
                                      reasonTarget
                                  ]
                                : 'Confirmar cambio de estado'}
                        </DialogTitle>
                        <DialogDescription>
                            {reasonTarget === 'cancelled' ||
                            reasonTarget === 'withdrawn_unfinished'
                                ? 'Esta acción cierra la orden de forma definitiva y requiere un motivo obligatorio auditado.'
                                : 'Indica opcionalmente el motivo por el cual el cliente rechazó el presupuesto.'}
                        </DialogDescription>
                    </DialogHeader>

                    <form
                        onSubmit={handleReasonModalSubmit}
                        className="space-y-4"
                        noValidate
                    >
                        <div className="space-y-1.5">
                            <Label htmlFor="transition_reason">
                                Motivo{' '}
                                {(reasonTarget === 'cancelled' ||
                                    reasonTarget ===
                                        'withdrawn_unfinished') && (
                                    <span
                                        aria-hidden="true"
                                        className="text-destructive"
                                    >
                                        *
                                    </span>
                                )}
                            </Label>
                            <Textarea
                                id="transition_reason"
                                rows={3}
                                value={transitionReason}
                                onChange={(e) => {
                                    setTransitionReason(e.target.value);
                                    setReasonError(null);
                                }}
                                placeholder="Describe claramente el motivo del cierre..."
                                aria-invalid={Boolean(reasonError)}
                            />
                            <InputError message={reasonError ?? undefined} />
                        </div>

                        <DialogFooter className="gap-2">
                            <DialogClose asChild>
                                <Button type="button" variant="outline">
                                    Cancelar
                                </Button>
                            </DialogClose>
                            <Button
                                type="submit"
                                variant="destructive"
                                disabled={transitionBusy !== null}
                            >
                                {transitionBusy !== null
                                    ? 'Aplicando...'
                                    : 'Confirmar estado'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
