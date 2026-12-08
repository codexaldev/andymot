import { useForm } from '@inertiajs/react';
import {
    AlertCircle,
    CheckCircle2,
    Download,
    FileSpreadsheet,
    Upload,
} from 'lucide-react';
import type { FormEvent } from 'react';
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
import { AppLayout } from '@/layouts/app-layout';
import { CSV_IMPORT_ENTITY_LABELS } from '@/lib/labels';
import {
    confirm as importsConfirm,
    preview as importsPreview,
    template as importsTemplate,
} from '@/routes/imports';
import type { CsvImportEntityCode, CsvImportPreviewPayload } from '@/types';

type CsvImportPageProps = {
    isGlobalReadOnly: boolean;
    preview: CsvImportPreviewPayload | null;
};

const ENTITIES: readonly CsvImportEntityCode[] = [
    'clients',
    'vehicles',
    'products',
];

export default function CsvImportsPage({
    isGlobalReadOnly,
    preview,
}: CsvImportPageProps) {
    const previewForm = useForm<{
        entity: CsvImportEntityCode;
        file: File | null;
    }>({
        entity: preview?.entity ?? 'clients',
        file: null,
    });

    const confirmForm = useForm({
        batch_token: preview?.batch_token ?? '',
    });

    function handlePreviewSubmit(event: FormEvent): void {
        event.preventDefault();
        previewForm.post(importsPreview.url(), {
            forceFormData: true,
            preserveScroll: true,
        });
    }

    function handleConfirmSubmit(event: FormEvent): void {
        event.preventDefault();
        if (!preview) {
            return;
        }

        confirmForm.transform(() => ({
            batch_token: preview.batch_token,
        }));
        confirmForm.post(importsConfirm.url(), {
            preserveScroll: true,
        });
    }

    return (
        <AppLayout
            title="Importador CSV"
            subtitle="Carga masiva en 2 pasos (vista previa con errores por fila y confirmación transaccional todo-o-nada)"
        >
            {/* Step 1: Upload and Validate */}
            <Card>
                <CardHeader>
                    <CardTitle className="flex items-center gap-2 text-base">
                        <FileSpreadsheet className="size-5 text-primary" />
                        Paso 1: Seleccionar catálogo, plantilla y archivo CSV
                    </CardTitle>
                    <CardDescription>
                        El sistema validará cada fila antes de guardar. En
                        repuestos con stock inicial, se crearán movimientos{' '}
                        <code className="text-xs">opening_balance</code> en el
                        Kardex de la sucursal activa.
                    </CardDescription>
                </CardHeader>
                <CardContent className="space-y-4">
                    <form onSubmit={handlePreviewSubmit} className="space-y-4">
                        <div className="grid gap-4 md:grid-cols-2">
                            <div className="space-y-2">
                                <Label>Entidad a importar</Label>
                                <Select
                                    value={previewForm.data.entity}
                                    onValueChange={(val) =>
                                        previewForm.setData(
                                            'entity',
                                            val as CsvImportEntityCode,
                                        )
                                    }
                                >
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {ENTITIES.map((entity) => (
                                            <SelectItem
                                                key={entity}
                                                value={entity}
                                            >
                                                {
                                                    CSV_IMPORT_ENTITY_LABELS[
                                                        entity
                                                    ]
                                                }
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError
                                    message={previewForm.errors.entity}
                                />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="csv_file">
                                    Archivo CSV (UTF-8, máx. 2 MB)
                                </Label>
                                <Input
                                    id="csv_file"
                                    type="file"
                                    accept=".csv,text/csv,text/plain"
                                    disabled={isGlobalReadOnly}
                                    onChange={(e) =>
                                        previewForm.setData(
                                            'file',
                                            e.target.files?.[0] ?? null,
                                        )
                                    }
                                />
                                <InputError message={previewForm.errors.file} />
                            </div>
                        </div>

                        <div className="flex flex-wrap items-center gap-3">
                            <Button
                                type="submit"
                                disabled={
                                    isGlobalReadOnly ||
                                    previewForm.processing ||
                                    previewForm.data.file === null
                                }
                            >
                                <Upload className="size-4" />
                                Validar y ver vista previa
                            </Button>

                            <Button variant="outline" asChild>
                                <a
                                    href={importsTemplate.url(
                                        previewForm.data.entity,
                                    )}
                                >
                                    <Download className="size-4" />
                                    Descargar plantilla de{' '}
                                    {
                                        CSV_IMPORT_ENTITY_LABELS[
                                            previewForm.data.entity
                                        ]
                                    }
                                </a>
                            </Button>
                        </div>
                    </form>
                </CardContent>
            </Card>

            {/* Step 2: Preview Results & Transactional Confirm */}
            {preview && (
                <Card>
                    <CardHeader className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div className="space-y-1">
                            <CardTitle className="text-base">
                                Paso 2: Vista previa —{' '}
                                {CSV_IMPORT_ENTITY_LABELS[preview.entity]} (
                                {preview.filename})
                            </CardTitle>
                            <CardDescription>
                                Lote temporal vigente hasta {preview.expires_at}
                                . Total: {preview.summary.total_rows} fila(s) ·
                                Válidas: {preview.summary.valid_rows} · Con
                                error: {preview.summary.error_rows}
                                {preview.summary.opening_stock_rows > 0
                                    ? ` · Con saldo inicial Kardex: ${preview.summary.opening_stock_rows}`
                                    : ''}
                                .
                            </CardDescription>
                        </div>

                        <form onSubmit={handleConfirmSubmit}>
                            <Button
                                type="submit"
                                disabled={
                                    isGlobalReadOnly ||
                                    !preview.summary.can_commit ||
                                    confirmForm.processing
                                }
                            >
                                <CheckCircle2 className="size-4" />
                                Confirmar importación (
                                {preview.summary.valid_rows} registros)
                            </Button>
                        </form>
                    </CardHeader>

                    <CardContent className="space-y-4">
                        <InputError message={confirmForm.errors.batch_token} />

                        {preview.summary.error_rows > 0 ? (
                            <Alert variant="destructive">
                                <AlertCircle />
                                <AlertDescription>
                                    Se detectaron {preview.summary.error_rows}{' '}
                                    fila(s) con errores. La importación es
                                    estrictamente todo-o-nada: corrige el CSV y
                                    vuelve a cargarlo para habilitar la
                                    confirmación.
                                </AlertDescription>
                            </Alert>
                        ) : (
                            <Alert variant="success">
                                <CheckCircle2 />
                                <AlertDescription>
                                    Todas las filas (
                                    {preview.summary.valid_rows}) pasaron la
                                    validación. Puedes confirmar la importación
                                    transaccional.
                                </AlertDescription>
                            </Alert>
                        )}

                        <div className="overflow-x-auto">
                            <table className="w-full text-xs">
                                <thead>
                                    <tr className="border-b text-left text-muted-foreground">
                                        <th className="py-2 pr-3">Fila</th>
                                        <th className="py-2 pr-3">Estado</th>
                                        {preview.headers
                                            .slice(0, 6)
                                            .map((header) => (
                                                <th
                                                    key={header}
                                                    className="py-2 pr-3 font-mono"
                                                >
                                                    {header}
                                                </th>
                                            ))}
                                        <th className="py-2">Detalle</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {preview.rows.map((row) => (
                                        <tr
                                            key={row.row_number}
                                            className={
                                                row.status === 'error'
                                                    ? 'bg-destructive/5'
                                                    : ''
                                            }
                                        >
                                            <td className="py-2 pr-3 font-mono font-semibold">
                                                #{row.row_number}
                                            </td>
                                            <td className="py-2 pr-3">
                                                <Badge
                                                    variant={
                                                        row.status === 'valid'
                                                            ? 'success'
                                                            : 'destructive'
                                                    }
                                                >
                                                    {row.status === 'valid'
                                                        ? 'Válida'
                                                        : 'Error'}
                                                </Badge>
                                            </td>
                                            {preview.headers
                                                .slice(0, 6)
                                                .map((header) => (
                                                    <td
                                                        key={header}
                                                        className="max-w-36 truncate py-2 pr-3"
                                                    >
                                                        {row.raw[header] || '—'}
                                                    </td>
                                                ))}
                                            <td className="py-2">
                                                {row.errors.length === 0 ? (
                                                    <span className="text-emerald-700 dark:text-emerald-400">
                                                        Listo para importar
                                                    </span>
                                                ) : (
                                                    <ul className="list-disc space-y-0.5 pl-4 text-destructive">
                                                        {row.errors.map(
                                                            (err, idx) => (
                                                                <li key={idx}>
                                                                    {err}
                                                                </li>
                                                            ),
                                                        )}
                                                    </ul>
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </CardContent>
                </Card>
            )}
        </AppLayout>
    );
}
