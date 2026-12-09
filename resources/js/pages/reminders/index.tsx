import { router, useForm } from '@inertiajs/react';
import {
    BellRing,
    CheckCircle2,
    ExternalLink,
    MessageCircle,
    Plus,
    XCircle,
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
import { Textarea } from '@/components/ui/textarea';
import { AppLayout } from '@/layouts/app-layout';
import { REMINDER_STATUS_LABELS, REMINDER_TYPE_LABELS } from '@/lib/labels';
import {
    dismiss as remindersDismiss,
    index as remindersIndex,
    sent as remindersSent,
    store as remindersStore,
} from '@/routes/reminders';
import type {
    PaginatedData,
    ReminderStatusCode,
    ReminderTypeCode,
    WhatsappLinkData,
} from '@/types';

type ReminderRow = {
    id: number;
    branch_name: string;
    vehicle_id: number;
    vehicle_label: string;
    current_odometer_km: number;
    client_name: string;
    client_whatsapp: string | null;
    source_order_code: string | null;
    returned_order_code: string | null;
    reminder_type: ReminderTypeCode;
    title: string;
    due_at: string | null;
    due_mileage_km: number | null;
    status: ReminderStatusCode;
    is_overdue: boolean;
    sent_at: string | null;
    returned_at: string | null;
    notes: string | null;
    whatsapp: WhatsappLinkData;
};

type VehicleOption = {
    id: number;
    label: string;
    current_odometer_km: number;
    client_id: number | null;
    client_name: string | null;
};

type RemindersPageProps = {
    reminders: PaginatedData<ReminderRow>;
    vehicles: VehicleOption[];
    canManage: boolean;
    filters: {
        status: string;
        overdue_only: boolean;
    };
};

export default function RemindersIndex({
    reminders,
    vehicles,
    canManage,
    filters,
}: RemindersPageProps) {
    const [createOpen, setCreateOpen] = useState(false);
    const [statusFilter, setStatusFilter] = useState(filters.status || 'all');

    const form = useForm({
        vehicle_id: vehicles[0] ? String(vehicles[0].id) : '',
        reminder_type: '3_months' as ReminderTypeCode,
        title: '',
        due_at: '',
        due_mileage_km: '',
        notes: '',
    });

    function handleCreate(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        form.transform((data) => ({
            vehicle_id: Number(data.vehicle_id),
            reminder_type: data.reminder_type,
            title: data.title.trim() === '' ? null : data.title.trim(),
            due_at: data.due_at === '' ? null : data.due_at,
            due_mileage_km:
                data.due_mileage_km === '' ? null : Number(data.due_mileage_km),
            notes: data.notes.trim() === '' ? null : data.notes.trim(),
        }));
        form.post(remindersStore.url(), {
            preserveScroll: true,
            onSuccess: () => {
                setCreateOpen(false);
                form.reset('title', 'due_at', 'due_mileage_km', 'notes');
            },
        });
    }

    function applyFilter(nextStatus: string, overdueOnly: boolean): void {
        setStatusFilter(nextStatus);
        router.get(
            remindersIndex.url(),
            {
                status: nextStatus === 'all' ? '' : nextStatus,
                overdue_only: overdueOnly ? '1' : '',
            },
            { preserveState: true },
        );
    }

    function handleSendWhatsapp(row: ReminderRow): void {
        if (row.whatsapp.allowed && row.whatsapp.url) {
            window.open(row.whatsapp.url, '_blank', 'noopener,noreferrer');
            if (canManage && row.status === 'pending') {
                router.post(
                    remindersSent.url({ serviceReminder: row.id }),
                    {},
                    { preserveScroll: true },
                );
            }
        }
    }

    function handleDismiss(id: number): void {
        router.post(
            remindersDismiss.url({ serviceReminder: id }),
            {},
            { preserveScroll: true },
        );
    }

    return (
        <AppLayout
            title="Recordatorios de mantenimiento"
            subtitle="Seguimiento preventivo (+1/+3/+6 meses o kilometraje) con retorno automático al ingresar nueva orden"
        >
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="flex flex-wrap items-center gap-2">
                    <Select
                        value={statusFilter}
                        onValueChange={(v) =>
                            applyFilter(v, filters.overdue_only)
                        }
                    >
                        <SelectTrigger className="w-48">
                            <SelectValue placeholder="Estado" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">
                                Todos los estados
                            </SelectItem>
                            <SelectItem value="pending">Pendientes</SelectItem>
                            <SelectItem value="sent">Enviados</SelectItem>
                            <SelectItem value="returned">
                                Retornó al taller
                            </SelectItem>
                            <SelectItem value="dismissed">
                                Descartados
                            </SelectItem>
                        </SelectContent>
                    </Select>

                    <Button
                        type="button"
                        variant={filters.overdue_only ? 'default' : 'outline'}
                        size="sm"
                        onClick={() =>
                            applyFilter(statusFilter, !filters.overdue_only)
                        }
                    >
                        Solo vencidos
                    </Button>
                </div>

                {canManage && (
                    <Button type="button" onClick={() => setCreateOpen(true)}>
                        <Plus className="size-4" />
                        Programar recordatorio
                    </Button>
                )}
            </div>

            <Card>
                <CardHeader>
                    <CardTitle className="flex items-center gap-2 text-base">
                        <BellRing className="size-4 text-primary" />
                        Bandeja de recordatorios
                    </CardTitle>
                    <CardDescription>
                        Al registrar una nueva orden de servicio para la
                        mototaxi, el recordatorio cambia automáticamente a
                        «Retornó al taller».
                    </CardDescription>
                </CardHeader>
                <CardContent className="overflow-x-auto">
                    {reminders.data.length === 0 ? (
                        <p className="py-8 text-center text-sm text-muted-foreground">
                            No hay recordatorios registrados en esta vista.
                        </p>
                    ) : (
                        <table className="w-full text-left text-xs">
                            <thead>
                                <tr className="border-b text-muted-foreground">
                                    <th className="py-2 pr-3">Mototaxi</th>
                                    <th className="py-2 pr-3">Cliente</th>
                                    <th className="py-2 pr-3">Recordatorio</th>
                                    <th className="py-2 pr-3">Objetivo</th>
                                    <th className="py-2 pr-3">Estado</th>
                                    <th className="py-2 text-right">
                                        Acciones
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {reminders.data.map((row) => (
                                    <tr
                                        key={row.id}
                                        className="border-b last:border-0"
                                    >
                                        <td className="py-2.5 pr-3">
                                            <p className="font-medium">
                                                {row.vehicle_label}
                                            </p>
                                            <p className="text-[11px] text-muted-foreground">
                                                Odómetro actual:{' '}
                                                {row.current_odometer_km.toLocaleString(
                                                    'es-PE',
                                                )}{' '}
                                                km
                                            </p>
                                        </td>
                                        <td className="py-2.5 pr-3">
                                            <p>{row.client_name}</p>
                                            <p className="text-[11px] text-muted-foreground">
                                                {row.client_whatsapp ?? '—'}
                                            </p>
                                        </td>
                                        <td className="py-2.5 pr-3">
                                            <p className="font-medium">
                                                {row.title}
                                            </p>
                                            <Badge
                                                variant="outline"
                                                className="mt-0.5 text-[10px]"
                                            >
                                                {
                                                    REMINDER_TYPE_LABELS[
                                                        row.reminder_type
                                                    ]
                                                }
                                            </Badge>
                                        </td>
                                        <td className="py-2.5 pr-3">
                                            {row.due_at && (
                                                <p>Fecha: {row.due_at}</p>
                                            )}
                                            {row.due_mileage_km && (
                                                <p>
                                                    Km:{' '}
                                                    {row.due_mileage_km.toLocaleString(
                                                        'es-PE',
                                                    )}{' '}
                                                    km
                                                </p>
                                            )}
                                            {row.is_overdue && (
                                                <Badge
                                                    variant="destructive"
                                                    className="mt-0.5 text-[10px]"
                                                >
                                                    Vencido
                                                </Badge>
                                            )}
                                        </td>
                                        <td className="py-2.5 pr-3">
                                            <Badge
                                                variant={
                                                    row.status === 'returned'
                                                        ? 'success'
                                                        : row.status === 'sent'
                                                          ? 'secondary'
                                                          : row.status ===
                                                              'dismissed'
                                                            ? 'outline'
                                                            : 'warning'
                                                }
                                            >
                                                {
                                                    REMINDER_STATUS_LABELS[
                                                        row.status
                                                    ]
                                                }
                                            </Badge>
                                            {row.returned_order_code && (
                                                <p className="mt-0.5 text-[11px] text-emerald-700">
                                                    Orden:{' '}
                                                    {row.returned_order_code}
                                                </p>
                                            )}
                                        </td>
                                        <td className="py-2.5 text-right">
                                            <div className="flex justify-end gap-1.5">
                                                {(row.status === 'pending' ||
                                                    row.status === 'sent') && (
                                                    <>
                                                        {row.whatsapp
                                                            .allowed ? (
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                className="h-7 bg-emerald-600 text-white hover:bg-emerald-700"
                                                                onClick={() =>
                                                                    handleSendWhatsapp(
                                                                        row,
                                                                    )
                                                                }
                                                            >
                                                                <MessageCircle className="size-3.5" />
                                                                WhatsApp
                                                                <ExternalLink className="size-3" />
                                                            </Button>
                                                        ) : (
                                                            <span
                                                                className="text-[11px] text-muted-foreground"
                                                                title={
                                                                    row.whatsapp
                                                                        .reason ??
                                                                    ''
                                                                }
                                                            >
                                                                Sin permiso WA
                                                            </span>
                                                        )}

                                                        {canManage && (
                                                            <Button
                                                                type="button"
                                                                variant="ghost"
                                                                size="sm"
                                                                className="h-7"
                                                                onClick={() =>
                                                                    handleDismiss(
                                                                        row.id,
                                                                    )
                                                                }
                                                            >
                                                                <XCircle className="size-3.5" />
                                                                Descartar
                                                            </Button>
                                                        )}
                                                    </>
                                                )}
                                                {row.status === 'returned' && (
                                                    <span className="inline-flex items-center gap-1 text-emerald-700">
                                                        <CheckCircle2 className="size-3.5" />
                                                        Cumplido
                                                    </span>
                                                )}
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    )}
                </CardContent>
            </Card>

            <Dialog open={createOpen} onOpenChange={setCreateOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>
                            Programar recordatorio de mantenimiento
                        </DialogTitle>
                        <DialogDescription>
                            Agenda el próximo control preventivo de la mototaxi
                            Bajaj por fecha o kilometraje.
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={handleCreate} className="space-y-3">
                        <div className="space-y-1">
                            <Label>Mototaxi</Label>
                            <Select
                                value={form.data.vehicle_id}
                                onValueChange={(v) =>
                                    form.setData('vehicle_id', v)
                                }
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Selecciona mototaxi" />
                                </SelectTrigger>
                                <SelectContent>
                                    {vehicles.map((v) => (
                                        <SelectItem
                                            key={v.id}
                                            value={String(v.id)}
                                        >
                                            {v.label}{' '}
                                            {v.client_name
                                                ? `(${v.client_name})`
                                                : ''}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={form.errors.vehicle_id} />
                        </div>

                        <div className="space-y-1">
                            <Label>Tipo de recordatorio</Label>
                            <Select
                                value={form.data.reminder_type}
                                onValueChange={(v) =>
                                    form.setData(
                                        'reminder_type',
                                        v as ReminderTypeCode,
                                    )
                                }
                            >
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="1_month">
                                        +1 mes
                                    </SelectItem>
                                    <SelectItem value="3_months">
                                        +3 meses
                                    </SelectItem>
                                    <SelectItem value="6_months">
                                        +6 meses
                                    </SelectItem>
                                    <SelectItem value="mileage">
                                        Por kilometraje
                                    </SelectItem>
                                    <SelectItem value="custom">
                                        Personalizado
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <InputError message={form.errors.reminder_type} />
                        </div>

                        <div className="grid gap-3 sm:grid-cols-2">
                            <div className="space-y-1">
                                <Label htmlFor="rem_due_at">
                                    Fecha objetivo (opcional)
                                </Label>
                                <Input
                                    id="rem_due_at"
                                    type="date"
                                    value={form.data.due_at}
                                    onChange={(e) =>
                                        form.setData('due_at', e.target.value)
                                    }
                                />
                                <InputError message={form.errors.due_at} />
                            </div>
                            <div className="space-y-1">
                                <Label htmlFor="rem_due_km">
                                    Kilometraje objetivo (km)
                                </Label>
                                <Input
                                    id="rem_due_km"
                                    type="number"
                                    min={1}
                                    value={form.data.due_mileage_km}
                                    onChange={(e) =>
                                        form.setData(
                                            'due_mileage_km',
                                            e.target.value,
                                        )
                                    }
                                />
                                <InputError
                                    message={form.errors.due_mileage_km}
                                />
                            </div>
                        </div>

                        <div className="space-y-1">
                            <Label htmlFor="rem_title">Título (opcional)</Label>
                            <Input
                                id="rem_title"
                                value={form.data.title}
                                onChange={(e) =>
                                    form.setData('title', e.target.value)
                                }
                                placeholder="Ej.: Cambio de aceite 4T y regulación de frenos"
                            />
                        </div>

                        <div className="space-y-1">
                            <Label htmlFor="rem_notes">Notas</Label>
                            <Textarea
                                id="rem_notes"
                                rows={2}
                                value={form.data.notes}
                                onChange={(e) =>
                                    form.setData('notes', e.target.value)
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
                                Guardar recordatorio
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
