import { useForm } from '@inertiajs/react';
import { DatabaseBackup, HardDrive, ShieldAlert } from 'lucide-react';
import type { FormEvent } from 'react';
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
import { AppLayout } from '@/layouts/app-layout';
import { run as backupsRun } from '@/routes/settings/backups';
import type { BackupFileItem, BackupPolicyInfo } from '@/types';

type BackupsPageProps = {
    backups: BackupFileItem[];
    policy: BackupPolicyInfo;
};

function formatFileSize(bytes: number): string {
    if (bytes < 1024) {
        return `${bytes} B`;
    }
    if (bytes < 1024 * 1024) {
        return `${(bytes / 1024).toFixed(1)} KB`;
    }

    return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
}

export default function BackupsSettingsPage({
    backups,
    policy,
}: BackupsPageProps) {
    const runForm = useForm({});

    function handleRunBackup(event: FormEvent): void {
        event.preventDefault();
        runForm.post(backupsRun.url(), {
            preserveScroll: true,
        });
    }

    return (
        <AppLayout
            title="Respaldos y continuidad"
            subtitle="Copias diarias completas (BD MySQL/MariaDB + archivos privados) con manifiesto SHA-256 y verificación de restauración"
        >
            <Alert variant="warning">
                <ShieldAlert />
                <AlertDescription>
                    <strong>Custodia obligatoria de .env y APP_KEY:</strong> por
                    seguridad, el archivo <code>.env</code> nunca se incluye
                    dentro del ZIP de respaldo. Conserva una copia cifrada
                    offline de <code>.env</code> y <code>APP_KEY</code> en la
                    bóveda de contraseñas corporativa (ver{' '}
                    <code>docs/BACKUP_AND_RECOVERY_GUIDE.md</code>).
                </AlertDescription>
            </Alert>

            <Card>
                <CardHeader className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div className="space-y-1">
                        <CardTitle className="flex items-center gap-2 text-base">
                            <DatabaseBackup className="size-5 text-primary" />
                            Política de respaldos automáticos
                        </CardTitle>
                        <CardDescription>
                            Programación diaria a las {policy.schedule_time} ·
                            Motor: {policy.database_driver} · Retención:{' '}
                            {policy.retention_days} días (máx.{' '}
                            {policy.max_backups} archivos).
                        </CardDescription>
                    </div>

                    <form onSubmit={handleRunBackup}>
                        <Button type="submit" disabled={runForm.processing}>
                            <HardDrive className="size-4" />
                            {runForm.processing
                                ? 'Generando respaldo...'
                                : 'Ejecutar respaldo ahora'}
                        </Button>
                    </form>
                </CardHeader>

                <CardContent className="space-y-4">
                    <div className="rounded-lg border bg-muted/40 p-3 text-xs text-muted-foreground">
                        Para verificar periódicamente una restauración completa
                        sin afectar producción, ejecuta en el servidor:{' '}
                        <code className="font-semibold text-foreground">
                            php artisan codexal:backup-verify-restore
                        </code>
                    </div>

                    {backups.length === 0 ? (
                        <p className="py-6 text-center text-sm text-muted-foreground">
                            Aún no existen respaldos generados en el disco{' '}
                            <code>{policy.disk}</code>.
                        </p>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead>
                                    <tr className="border-b text-left text-xs text-muted-foreground">
                                        <th className="py-2 pr-3">Archivo</th>
                                        <th className="py-2 pr-3">Fecha</th>
                                        <th className="py-2 pr-3 text-right">
                                            Tamaño
                                        </th>
                                        <th className="py-2 text-right">
                                            Estado
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {backups.map((item, idx) => (
                                        <tr key={item.relative_path}>
                                            <td className="py-2.5 pr-3 font-mono text-xs font-semibold">
                                                {item.filename}
                                            </td>
                                            <td className="py-2.5 pr-3 text-xs text-muted-foreground">
                                                {item.last_modified}
                                            </td>
                                            <td className="py-2.5 pr-3 text-right font-mono text-xs">
                                                {formatFileSize(
                                                    item.size_bytes,
                                                )}
                                            </td>
                                            <td className="py-2.5 text-right">
                                                <Badge
                                                    variant={
                                                        idx === 0
                                                            ? 'success'
                                                            : 'secondary'
                                                    }
                                                >
                                                    {idx === 0
                                                        ? 'Más reciente'
                                                        : 'Archivado'}
                                                </Badge>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </CardContent>
            </Card>
        </AppLayout>
    );
}
