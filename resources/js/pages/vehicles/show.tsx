import { Link, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowLeftRight,
    Bike,
    ClipboardList,
    ClipboardPlus,
    Eye,
    History,
    UserCheck,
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
import { formatQuantity } from '@/lib/decimal';
import {
    ACTIVE_STATUS_LABELS,
    DOCUMENT_TYPE_LABELS,
    FUEL_TYPE_LABELS,
    SERVICE_ORDER_SERVICE_TYPE_LABELS,
    SERVICE_ORDER_STATUS_LABELS,
} from '@/lib/labels';
import {
    create as serviceOrdersCreate,
    show as serviceOrdersShow,
} from '@/routes/service-orders';
import {
    index as vehiclesIndex,
    transferOwner as vehiclesTransferOwner,
} from '@/routes/vehicles';
import type {
    ClientOption,
    VehicleItem,
    VehicleOwnershipItem,
    VehicleTechnicalHistoryItem,
} from '@/types';

type VehicleShowPageProps = {
    vehicle: VehicleItem;
    ownershipHistory: VehicleOwnershipItem[];
    eligibleClients: ClientOption[];
    canTransferOwner: boolean;
    canCreateServiceOrder: boolean;
    technicalHistory: VehicleTechnicalHistoryItem[];
};

export default function VehicleShow({
    vehicle,
    ownershipHistory,
    eligibleClients,
    canTransferOwner,
    canCreateServiceOrder,
    technicalHistory,
}: VehicleShowPageProps) {
    const [transferOpen, setTransferOpen] = useState(false);

    const transferForm = useForm({
        new_owner_id: '',
        notes: '',
    });

    const candidateOwners = useMemo(
        () =>
            eligibleClients.filter(
                (client) => client.id !== vehicle.current_owner_id,
            ),
        [eligibleClients, vehicle.current_owner_id],
    );

    function openTransfer(): void {
        transferForm.setData({
            new_owner_id: '',
            notes: '',
        });
        transferForm.clearErrors();
        setTransferOpen(true);
    }

    function handleTransferSubmit(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();

        transferForm.transform((data) => ({
            ...data,
            new_owner_id:
                data.new_owner_id === '' ? null : Number(data.new_owner_id),
        }));

        transferForm.post(vehiclesTransferOwner.url(vehicle.id), {
            preserveScroll: true,
            onSuccess: () => {
                transferForm.reset();
                setTransferOpen(false);
            },
        });
    }

    const headingIdentifier = vehicle.plate ?? 'Unidad sin placa';

    return (
        <AppLayout
            title={`${headingIdentifier} — ${vehicle.brand} ${vehicle.model}`}
            subtitle="Ficha técnica compartida entre sucursales e historial atómico de propietarios"
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <Button variant="outline" size="sm" asChild>
                    <Link href={vehiclesIndex.url()}>
                        <ArrowLeft className="size-4" />
                        Volver a mototaxis Bajaj
                    </Link>
                </Button>

                {canCreateServiceOrder && (
                    <Button size="sm" asChild>
                        <Link
                            href={serviceOrdersCreate.url({
                                query: { vehicle_id: vehicle.id },
                            })}
                        >
                            <ClipboardPlus className="size-4" />
                            Recibir esta mototaxi en taller
                        </Link>
                    </Button>
                )}
            </div>

            <div className="grid gap-6 lg:grid-cols-3">
                <Card className="lg:col-span-2">
                    <CardHeader>
                        <CardTitle className="flex flex-wrap items-center gap-2">
                            <Bike className="size-5 text-primary" />
                            <span>
                                {vehicle.brand} {vehicle.model}
                            </span>
                            {vehicle.plate ? (
                                <Badge variant="default" className="font-mono">
                                    {vehicle.plate}
                                </Badge>
                            ) : (
                                <Badge variant="warning">Sin placa</Badge>
                            )}
                            <Badge
                                variant={
                                    vehicle.is_active ? 'success' : 'secondary'
                                }
                            >
                                {vehicle.is_active
                                    ? ACTIVE_STATUS_LABELS.active
                                    : ACTIVE_STATUS_LABELS.inactive}
                            </Badge>
                        </CardTitle>
                        <CardDescription>
                            Identificadores técnicos y especificaciones de la
                            unidad Bajaj de 3 ruedas.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <dl className="grid gap-4 text-sm sm:grid-cols-2">
                            <div>
                                <dt className="text-xs text-muted-foreground">
                                    VIN / Serie de chasis
                                </dt>
                                <dd className="font-mono font-medium">
                                    {vehicle.vin ?? '—'}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-xs text-muted-foreground">
                                    Número de motor
                                </dt>
                                <dd className="font-mono font-medium">
                                    {vehicle.engine_number ?? '—'}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-xs text-muted-foreground">
                                    Código municipal
                                </dt>
                                <dd className="font-mono font-medium">
                                    {vehicle.municipal_code ?? '—'}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-xs text-muted-foreground">
                                    Combustible
                                </dt>
                                <dd className="font-medium">
                                    {FUEL_TYPE_LABELS[vehicle.fuel_type]}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-xs text-muted-foreground">
                                    Año / Color / Cilindrada
                                </dt>
                                <dd className="font-medium">
                                    {[
                                        vehicle.year
                                            ? String(vehicle.year)
                                            : null,
                                        vehicle.color,
                                        vehicle.engine_displacement_cc
                                            ? `${vehicle.engine_displacement_cc} cc`
                                            : null,
                                    ]
                                        .filter(Boolean)
                                        .join(' · ') || '—'}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-xs text-muted-foreground">
                                    Kilometraje actual
                                </dt>
                                <dd className="font-mono font-medium">
                                    {vehicle.current_odometer_km.toLocaleString(
                                        'es-PE',
                                    )}{' '}
                                    km
                                </dd>
                            </div>
                        </dl>

                        {vehicle.notes && (
                            <div className="mt-4 rounded-lg border bg-muted/30 p-3 text-xs">
                                <p className="font-medium text-foreground">
                                    Notas técnicas
                                </p>
                                <p className="mt-1 text-muted-foreground">
                                    {vehicle.notes}
                                </p>
                            </div>
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2 text-base">
                            <UserCheck className="size-5 text-primary" />
                            Propietario vigente
                        </CardTitle>
                        <CardDescription>
                            El cambio de propietario cierra el periodo anterior
                            y crea uno nuevo de forma atómica sin alterar
                            órdenes pasadas.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        {vehicle.current_owner_name ? (
                            <div className="space-y-1 rounded-lg border bg-muted/30 p-3 text-sm">
                                <p className="font-semibold">
                                    {vehicle.current_owner_name}
                                </p>
                                {vehicle.current_owner_document && (
                                    <p className="font-mono text-xs text-muted-foreground">
                                        Doc.: {vehicle.current_owner_document}
                                    </p>
                                )}
                                {vehicle.current_owner_whatsapp && (
                                    <p className="font-mono text-xs text-muted-foreground">
                                        WhatsApp:{' '}
                                        {vehicle.current_owner_whatsapp}
                                    </p>
                                )}
                            </div>
                        ) : (
                            <p className="text-sm text-muted-foreground">
                                Esta mototaxi aún no tiene propietario vigente
                                registrado.
                            </p>
                        )}

                        {canTransferOwner && (
                            <Button
                                type="button"
                                className="w-full"
                                onClick={openTransfer}
                                disabled={candidateOwners.length === 0}
                            >
                                <ArrowLeftRight className="size-4" />
                                {vehicle.current_owner_id !== null
                                    ? 'Cambiar propietario'
                                    : 'Asignar propietario'}
                            </Button>
                        )}
                    </CardContent>
                </Card>
            </div>

            <Card>
                <CardHeader>
                    <CardTitle className="flex items-center gap-2">
                        <History className="size-5 text-primary" />
                        Historial de propietarios ({ownershipHistory.length})
                    </CardTitle>
                    <CardDescription>
                        Trazabilidad completa de titulares con fechas de inicio,
                        cierre y vigencia auditada.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full text-left text-sm">
                            <thead className="border-b bg-muted/50 text-xs text-muted-foreground uppercase">
                                <tr>
                                    <th className="px-4 py-3">Propietario</th>
                                    <th className="px-4 py-3">Documento</th>
                                    <th className="px-4 py-3">Desde</th>
                                    <th className="px-4 py-3">Hasta</th>
                                    <th className="px-4 py-3">Estado</th>
                                    <th className="px-4 py-3">Notas</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {ownershipHistory.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={6}
                                            className="px-4 py-6 text-center text-muted-foreground"
                                        >
                                            Sin registros en el historial de
                                            propietarios.
                                        </td>
                                    </tr>
                                ) : (
                                    ownershipHistory.map((item) => (
                                        <tr key={item.id}>
                                            <td className="px-4 py-3">
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <span className="font-medium">
                                                        {item.client_name}
                                                    </span>
                                                    {item.client_anonymized && (
                                                        <Badge variant="warning">
                                                            PII anonimizado
                                                        </Badge>
                                                    )}
                                                </div>
                                            </td>
                                            <td className="px-4 py-3 font-mono text-xs">
                                                {item.client_document}
                                            </td>
                                            <td className="px-4 py-3 font-mono text-xs whitespace-nowrap">
                                                {item.started_at}
                                            </td>
                                            <td className="px-4 py-3 font-mono text-xs whitespace-nowrap text-muted-foreground">
                                                {item.ended_at ?? 'Actual'}
                                            </td>
                                            <td className="px-4 py-3">
                                                <Badge
                                                    variant={
                                                        item.is_current
                                                            ? 'success'
                                                            : 'secondary'
                                                    }
                                                >
                                                    {item.is_current
                                                        ? 'Vigente'
                                                        : 'Histórico'}
                                                </Badge>
                                            </td>
                                            <td className="px-4 py-3 text-xs text-muted-foreground">
                                                {item.notes || '—'}
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle className="flex items-center gap-2 text-base">
                        <ClipboardList className="size-5 text-primary" />
                        Historial técnico entre sucursales (
                        {technicalHistory.length})
                    </CardTitle>
                    <CardDescription>
                        Atenciones técnicas registradas en cualquier sucursal
                        (fecha, kilometraje, falla, diagnóstico, repuestos
                        instalados y mecánicos), ocultando costos internos y
                        montos comerciales.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <div
                        tabIndex={0}
                        role="region"
                        aria-label="Historial técnico entre sucursales"
                        className="overflow-x-auto rounded-lg border"
                    >
                        <table className="w-full text-left text-sm">
                            <thead className="border-b bg-muted/50 text-xs text-muted-foreground uppercase">
                                <tr>
                                    <th scope="col" className="px-4 py-3">
                                        Orden / Sede
                                    </th>
                                    <th scope="col" className="px-4 py-3">
                                        Fecha / Km
                                    </th>
                                    <th scope="col" className="px-4 py-3">
                                        Falla, diagnóstico y repuestos
                                    </th>
                                    <th scope="col" className="px-4 py-3">
                                        Mecánicos / Estado
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-4 py-3 text-right"
                                    >
                                        Acceso
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {technicalHistory.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={5}
                                            className="px-4 py-6 text-center text-muted-foreground"
                                        >
                                            Esta mototaxi aún no registra
                                            órdenes de servicio en ninguna
                                            sucursal.
                                        </td>
                                    </tr>
                                ) : (
                                    technicalHistory.map((item) => (
                                        <tr key={item.id}>
                                            <td className="px-4 py-3">
                                                <p className="font-mono text-xs font-bold">
                                                    {item.order_code}
                                                </p>
                                                <Badge
                                                    variant={
                                                        item.is_same_branch
                                                            ? 'secondary'
                                                            : 'outline'
                                                    }
                                                    className="mt-1"
                                                >
                                                    {item.branch_code} —{' '}
                                                    {item.branch_name}
                                                </Badge>
                                            </td>
                                            <td className="px-4 py-3 font-mono text-xs whitespace-nowrap">
                                                <p>{item.received_at}</p>
                                                <p className="text-muted-foreground">
                                                    {item.mileage.toLocaleString(
                                                        'es-PE',
                                                    )}{' '}
                                                    km
                                                </p>
                                            </td>
                                            <td className="px-4 py-3 text-xs">
                                                <p className="font-medium text-foreground">
                                                    {item.reported_issue}
                                                </p>
                                                {item.diagnosis_notes && (
                                                    <p className="mt-0.5 text-muted-foreground">
                                                        Diag.:{' '}
                                                        {item.diagnosis_notes}
                                                    </p>
                                                )}
                                                <p className="mt-0.5 text-[11px] text-muted-foreground">
                                                    {
                                                        SERVICE_ORDER_SERVICE_TYPE_LABELS[
                                                            item.service_type
                                                        ]
                                                    }
                                                </p>
                                                {item.parts_summary.length >
                                                    0 && (
                                                    <ul className="mt-1.5 space-y-0.5 border-t pt-1 text-[11px] text-muted-foreground">
                                                        {item.parts_summary.map(
                                                            (part, idx) => (
                                                                <li
                                                                    key={idx}
                                                                    className="flex flex-wrap items-center gap-1"
                                                                >
                                                                    <span className="font-mono">
                                                                        {formatQuantity(
                                                                            part.quantity,
                                                                        )}{' '}
                                                                        {
                                                                            part.unit_code
                                                                        }
                                                                    </span>
                                                                    <span>
                                                                        —{' '}
                                                                        {
                                                                            part.description
                                                                        }
                                                                    </span>
                                                                    {part.item_type ===
                                                                        'client_supplied' && (
                                                                        <Badge
                                                                            variant="outline"
                                                                            className="h-4 px-1 text-[10px]"
                                                                        >
                                                                            Traído
                                                                            por
                                                                            cliente
                                                                        </Badge>
                                                                    )}
                                                                </li>
                                                            ),
                                                        )}
                                                    </ul>
                                                )}
                                            </td>
                                            <td className="px-4 py-3 text-xs">
                                                <p className="font-medium">
                                                    {item.mechanic_name ??
                                                        'Por asignar'}
                                                </p>
                                                {item.labor_summary.length >
                                                    0 && (
                                                    <ul className="mt-1 space-y-0.5 text-[11px] text-muted-foreground">
                                                        {item.labor_summary.map(
                                                            (labor, idx) => (
                                                                <li key={idx}>
                                                                    {
                                                                        labor.description
                                                                    }
                                                                    {labor.mechanic_name
                                                                        ? ` (${labor.mechanic_name})`
                                                                        : ''}
                                                                </li>
                                                            ),
                                                        )}
                                                    </ul>
                                                )}
                                                <Badge
                                                    variant="outline"
                                                    className="mt-1"
                                                >
                                                    {
                                                        SERVICE_ORDER_STATUS_LABELS[
                                                            item.status
                                                        ]
                                                    }
                                                </Badge>
                                            </td>
                                            <td className="px-4 py-3 text-right">
                                                {item.can_open_order ? (
                                                    <Button
                                                        variant="outline"
                                                        size="sm"
                                                        asChild
                                                    >
                                                        <Link
                                                            href={serviceOrdersShow.url(
                                                                item.id,
                                                            )}
                                                        >
                                                            <Eye className="size-3.5" />
                                                            Ver orden
                                                        </Link>
                                                    </Button>
                                                ) : (
                                                    <span className="text-xs text-muted-foreground">
                                                        Solo historial técnico
                                                    </span>
                                                )}
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>
                </CardContent>
            </Card>

            <Dialog open={transferOpen} onOpenChange={setTransferOpen}>
                <DialogContent className="sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>
                            Cambiar propietario de la mototaxi
                        </DialogTitle>
                        <DialogDescription>
                            Se cerrará el registro vigente en el historial y se
                            registrará al nuevo titular en una sola transacción
                            atómica.
                        </DialogDescription>
                    </DialogHeader>

                    <form
                        onSubmit={handleTransferSubmit}
                        className="space-y-4"
                        noValidate
                    >
                        <div className="space-y-1.5">
                            <Label htmlFor="transfer_new_owner_id">
                                Nuevo propietario{' '}
                                <span
                                    aria-hidden="true"
                                    className="text-destructive"
                                >
                                    *
                                </span>
                            </Label>
                            <Select
                                value={transferForm.data.new_owner_id}
                                onValueChange={(value) =>
                                    transferForm.setData('new_owner_id', value)
                                }
                            >
                                <SelectTrigger id="transfer_new_owner_id">
                                    <SelectValue placeholder="Seleccionar cliente activo..." />
                                </SelectTrigger>
                                <SelectContent>
                                    {candidateOwners.map((client) => (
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
                                message={transferForm.errors.new_owner_id}
                            />
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="transfer_notes">
                                Motivo o constancia de transferencia
                            </Label>
                            <Textarea
                                id="transfer_notes"
                                name="notes"
                                rows={2}
                                value={transferForm.data.notes}
                                onChange={(e) =>
                                    transferForm.setData(
                                        'notes',
                                        e.target.value,
                                    )
                                }
                                placeholder="Compraventa notarial, cesión familiar, actualización SUNARP..."
                                aria-invalid={Boolean(
                                    transferForm.errors.notes,
                                )}
                            />
                            <InputError message={transferForm.errors.notes} />
                        </div>

                        <DialogFooter>
                            <DialogClose asChild>
                                <Button type="button" variant="outline">
                                    Cancelar
                                </Button>
                            </DialogClose>
                            <Button
                                type="submit"
                                disabled={
                                    transferForm.processing ||
                                    transferForm.data.new_owner_id === ''
                                }
                            >
                                {transferForm.processing
                                    ? 'Actualizando...'
                                    : 'Confirmar transferencia'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
