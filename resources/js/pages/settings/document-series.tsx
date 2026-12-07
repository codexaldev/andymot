import { useForm, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    FileDigit,
    Lock,
    Pencil,
    Plus,
    ShieldBan,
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
import { AppLayout } from '@/layouts/app-layout';
import {
    ACTIVE_STATUS_LABELS,
    DOCUMENT_SERIES_HINTS,
    DOCUMENT_SERIES_TYPE_LABELS,
    TAX_REGIME_LABELS,
} from '@/lib/labels';
import {
    store as documentSeriesStore,
    update as documentSeriesUpdate,
} from '@/routes/settings/document-series';
import type {
    DocumentSeriesItem,
    DocumentSeriesTypeCode,
    SharedPageProps,
    TaxRegimeCode,
} from '@/types';

type DocumentSeriesPageProps = {
    seriesList: DocumentSeriesItem[];
    canManage: boolean;
    taxRegime: TaxRegimeCode;
    allowsFacturas: boolean;
};

type SeriesFormState = {
    document_type: DocumentSeriesTypeCode;
    series: string;
    current_number: string;
    padding_length: string;
    is_default: boolean;
    is_active: boolean;
};

const SERIES_TYPES: DocumentSeriesTypeCode[] = [
    'internal_sale_note',
    'service_order',
    'quote',
    'boleta',
    'factura',
    'credit_note_boleta',
    'credit_note_factura',
    'debit_note_boleta',
    'debit_note_factura',
];

export default function DocumentSeriesSettings({
    seriesList,
    canManage,
    taxRegime,
    allowsFacturas,
}: DocumentSeriesPageProps) {
    const { auth, branchContext } = usePage<SharedPageProps>().props;
    const [dialogOpen, setDialogOpen] = useState(false);
    const [editingSeries, setEditingSeries] =
        useState<DocumentSeriesItem | null>(null);

    const form = useForm<SeriesFormState>({
        document_type: 'boleta',
        series: '',
        current_number: '0',
        padding_length: '8',
        is_default: false,
        is_active: true,
    });

    function openCreate(): void {
        setEditingSeries(null);
        form.setData({
            document_type: 'boleta',
            series: '',
            current_number: '0',
            padding_length: '8',
            is_default: false,
            is_active: true,
        });
        form.clearErrors();
        setDialogOpen(true);
    }

    function openEdit(item: DocumentSeriesItem): void {
        setEditingSeries(item);
        form.setData({
            document_type: item.document_type,
            series: item.series,
            current_number: String(item.current_number),
            padding_length: String(item.padding_length),
            is_default: item.is_default,
            is_active: item.is_active,
        });
        form.clearErrors();
        setDialogOpen(true);
    }

    function handleSubmit(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();

        form.transform((data) => ({
            ...data,
            current_number:
                data.current_number === '' ? 0 : Number(data.current_number),
            padding_length:
                data.padding_length === '' ? 8 : Number(data.padding_length),
        }));

        if (editingSeries) {
            form.put(documentSeriesUpdate.url(editingSeries.id), {
                preserveScroll: true,
                onSuccess: () => setDialogOpen(false),
            });

            return;
        }

        form.post(documentSeriesStore.url(), {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                setDialogOpen(false);
            },
        });
    }

    const isLockedIssuedSeries =
        editingSeries !== null && editingSeries.current_number > 0;

    return (
        <AppLayout
            title="Series documentales"
            subtitle="Numeración aislada por sucursal con separación estricta entre series internas y series electrónicas SUNAT"
        >
            {!allowsFacturas && (
                <Alert variant="warning">
                    <AlertTriangle />
                    <AlertDescription>
                        El régimen tributario activo es{' '}
                        <strong>{TAX_REGIME_LABELS[taxRegime]}</strong>. El
                        generador documental bloquea automáticamente la emisión
                        de Facturas (F) y Notas de Crédito/Débito de Factura
                        (FC/FD).
                    </AlertDescription>
                </Alert>
            )}

            <Card>
                <CardHeader className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div className="space-y-1">
                        <CardTitle className="flex items-center gap-2">
                            <FileDigit className="size-5 text-primary" />
                            Series configuradas ({seriesList.length})
                        </CardTitle>
                        <CardDescription>
                            Los correlativos son estrictamente monótonos,
                            transaccionales con bloqueo de fila y auditados en
                            cada emisión; nunca se duplican ni reutilizan.
                        </CardDescription>
                    </div>
                    {auth.can.manage_document_series && (
                        <Button
                            type="button"
                            onClick={openCreate}
                            disabled={!canManage}
                            title={
                                !canManage
                                    ? 'Selecciona una sucursal activa para crear series.'
                                    : undefined
                            }
                        >
                            <Plus className="size-4" />
                            Nueva serie
                        </Button>
                    )}
                </CardHeader>

                <CardContent>
                    <div
                        tabIndex={0}
                        role="region"
                        aria-labelledby="series-table-caption"
                        className="overflow-x-auto rounded-lg border"
                    >
                        <table className="w-full text-left text-sm">
                            <caption
                                id="series-table-caption"
                                className="sr-only"
                            >
                                Series documentales internas y SUNAT por
                                sucursal
                            </caption>
                            <thead className="border-b bg-muted/50 text-xs text-muted-foreground uppercase">
                                <tr>
                                    <th scope="col" className="px-4 py-3">
                                        Serie
                                    </th>
                                    <th scope="col" className="px-4 py-3">
                                        Tipo documental
                                    </th>
                                    <th scope="col" className="px-4 py-3">
                                        Ámbito
                                    </th>
                                    {branchContext?.is_global && (
                                        <th scope="col" className="px-4 py-3">
                                            Sucursal
                                        </th>
                                    )}
                                    <th
                                        scope="col"
                                        className="px-4 py-3 text-right"
                                    >
                                        Correlativo actual
                                    </th>
                                    <th scope="col" className="px-4 py-3">
                                        Próximo número
                                    </th>
                                    <th scope="col" className="px-4 py-3">
                                        Estado
                                    </th>
                                    {canManage && (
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
                                {seriesList.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={
                                                6 +
                                                (branchContext?.is_global
                                                    ? 1
                                                    : 0) +
                                                (canManage ? 1 : 0)
                                            }
                                            className="px-4 py-8 text-center text-muted-foreground"
                                        >
                                            No hay series documentales
                                            registradas para esta sucursal.
                                        </td>
                                    </tr>
                                ) : (
                                    seriesList.map((item) => (
                                        <tr key={item.id}>
                                            <td className="px-4 py-3 font-mono text-xs font-semibold whitespace-nowrap">
                                                <div className="flex items-center gap-1.5">
                                                    <span>{item.series}</span>
                                                    {item.is_default && (
                                                        <Badge variant="default">
                                                            Por defecto
                                                        </Badge>
                                                    )}
                                                </div>
                                            </td>
                                            <td className="px-4 py-3 text-xs font-medium">
                                                {
                                                    DOCUMENT_SERIES_TYPE_LABELS[
                                                        item.document_type
                                                    ]
                                                }
                                            </td>
                                            <td className="px-4 py-3 text-xs whitespace-nowrap">
                                                <Badge
                                                    variant={
                                                        item.is_internal
                                                            ? 'secondary'
                                                            : 'outline'
                                                    }
                                                >
                                                    {item.is_internal
                                                        ? 'Interna'
                                                        : 'SUNAT Electrónica'}
                                                </Badge>
                                            </td>
                                            {branchContext?.is_global && (
                                                <td className="px-4 py-3 text-xs text-muted-foreground">
                                                    {item.branch_code} —{' '}
                                                    {item.branch_name}
                                                </td>
                                            )}
                                            <td className="px-4 py-3 text-right font-mono text-xs tabular-nums">
                                                {item.current_number}
                                            </td>
                                            <td className="px-4 py-3 font-mono text-xs whitespace-nowrap text-muted-foreground tabular-nums">
                                                {item.next_number_preview}
                                            </td>
                                            <td className="px-4 py-3">
                                                <div className="flex flex-wrap items-center gap-1">
                                                    <Badge
                                                        variant={
                                                            item.is_active
                                                                ? 'success'
                                                                : 'secondary'
                                                        }
                                                    >
                                                        {item.is_active
                                                            ? ACTIVE_STATUS_LABELS.active
                                                            : ACTIVE_STATUS_LABELS.inactive}
                                                    </Badge>
                                                    {item.blocked_by_nrus && (
                                                        <Badge
                                                            variant="destructive"
                                                            className="gap-1"
                                                        >
                                                            <ShieldBan className="size-3" />
                                                            Bloqueada (NRUS)
                                                        </Badge>
                                                    )}
                                                </div>
                                            </td>
                                            {canManage && (
                                                <td className="px-4 py-3 text-right">
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        size="sm"
                                                        onClick={() =>
                                                            openEdit(item)
                                                        }
                                                    >
                                                        <Pencil className="size-3.5" />
                                                        Editar
                                                    </Button>
                                                </td>
                                            )}
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>
                </CardContent>
            </Card>

            <Dialog open={dialogOpen} onOpenChange={setDialogOpen}>
                <DialogContent className="sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>
                            {editingSeries
                                ? `Editar serie ${editingSeries.series}`
                                : 'Nueva serie documental'}
                        </DialogTitle>
                        <DialogDescription>
                            Cada serie pertenece únicamente a la sucursal activa
                            y respeta el prefijo oficial de su tipo documental.
                        </DialogDescription>
                    </DialogHeader>

                    <form
                        onSubmit={handleSubmit}
                        className="space-y-4"
                        noValidate
                    >
                        {isLockedIssuedSeries && (
                            <Alert>
                                <Lock />
                                <AlertDescription>
                                    Esta serie ya tiene correlativos emitidos.
                                    El tipo, el código de serie y la reducción
                                    del correlativo están bloqueados para
                                    preservar la integridad SUNAT.
                                </AlertDescription>
                            </Alert>
                        )}

                        <div className="space-y-1.5">
                            <Label htmlFor="series_document_type">
                                Tipo documental{' '}
                                <span
                                    aria-hidden="true"
                                    className="text-destructive"
                                >
                                    *
                                </span>
                            </Label>
                            <Select
                                value={form.data.document_type}
                                disabled={isLockedIssuedSeries}
                                onValueChange={(value) =>
                                    form.setData(
                                        'document_type',
                                        value as DocumentSeriesTypeCode,
                                    )
                                }
                            >
                                <SelectTrigger id="series_document_type">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {SERIES_TYPES.map((type) => (
                                        <SelectItem key={type} value={type}>
                                            {DOCUMENT_SERIES_TYPE_LABELS[type]}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={form.errors.document_type} />
                        </div>

                        <div className="grid gap-4 sm:grid-cols-3">
                            <div className="space-y-1.5">
                                <Label htmlFor="series_code">
                                    Serie{' '}
                                    <span
                                        aria-hidden="true"
                                        className="text-destructive"
                                    >
                                        *
                                    </span>
                                </Label>
                                <Input
                                    id="series_code"
                                    name="series"
                                    disabled={isLockedIssuedSeries}
                                    value={form.data.series}
                                    onChange={(e) =>
                                        form.setData(
                                            'series',
                                            e.target.value.toUpperCase(),
                                        )
                                    }
                                    autoCorrect="off"
                                    spellCheck={false}
                                    placeholder="B003"
                                    required
                                    aria-invalid={Boolean(form.errors.series)}
                                />
                                <p className="text-[11px] text-muted-foreground">
                                    {
                                        DOCUMENT_SERIES_HINTS[
                                            form.data.document_type
                                        ]
                                    }
                                </p>
                                <InputError message={form.errors.series} />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="series_current_number">
                                    Correlativo actual
                                </Label>
                                <Input
                                    id="series_current_number"
                                    name="current_number"
                                    type="text"
                                    inputMode="numeric"
                                    value={form.data.current_number}
                                    onChange={(e) =>
                                        form.setData(
                                            'current_number',
                                            e.target.value.replace(/\D/g, ''),
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        form.errors.current_number,
                                    )}
                                />
                                <InputError
                                    message={form.errors.current_number}
                                />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="series_padding">Dígitos</Label>
                                <Input
                                    id="series_padding"
                                    name="padding_length"
                                    type="text"
                                    inputMode="numeric"
                                    value={form.data.padding_length}
                                    onChange={(e) =>
                                        form.setData(
                                            'padding_length',
                                            e.target.value.replace(/\D/g, ''),
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        form.errors.padding_length,
                                    )}
                                />
                                <InputError
                                    message={form.errors.padding_length}
                                />
                            </div>
                        </div>

                        <div className="space-y-3 rounded-lg border p-3">
                            <div className="flex items-center justify-between gap-2">
                                <Label htmlFor="series_is_default">
                                    Serie predeterminada para este tipo
                                </Label>
                                <Switch
                                    id="series_is_default"
                                    checked={form.data.is_default}
                                    onCheckedChange={(checked) =>
                                        form.setData('is_default', checked)
                                    }
                                />
                            </div>
                            <div className="flex items-center justify-between gap-2">
                                <Label htmlFor="series_is_active">
                                    Serie activa
                                </Label>
                                <Switch
                                    id="series_is_active"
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
                                    : 'Guardar serie'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
