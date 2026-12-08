<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Backup\BackupRestoreVerifier;
use App\Services\Backup\BackupService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

final class VerifyBackupRestoreCommand extends Command
{
    protected $signature = 'codexal:backup-verify-restore
        {path? : Ruta absoluta o relativa al archivo ZIP de respaldo (si se omite, usa el más reciente)}
        {--connection= : Conexión de BD donde crear la base temporal de prueba}
        {--keep-temp : Conserva la BD y carpeta temporal para inspección manual}';

    protected $description = 'Restaura un respaldo ZIP sobre una BD temporal y carpeta temporal verificando integridad SHA-256 sin tocar producción.';

    public function handle(BackupService $backupService, BackupRestoreVerifier $verifier): int
    {
        $rawPath = $this->argument('path');
        $zipPath = null;

        if (is_string($rawPath) && trim($rawPath) !== '') {
            $candidate = trim($rawPath);
            if (is_file($candidate)) {
                $zipPath = $candidate;
            } else {
                $disk = Storage::disk((string) config('backups.disk', 'backups'));
                if ($disk->exists($candidate)) {
                    $zipPath = $disk->path($candidate);
                }
            }
        } else {
            $backups = $backupService->listBackups();
            if ($backups === []) {
                $this->error('No existen archivos de respaldo disponibles para verificar.');

                return self::FAILURE;
            }

            $disk = Storage::disk((string) config('backups.disk', 'backups'));
            $zipPath = $disk->path($backups[0]['relative_path']);
        }

        if ($zipPath === null || ! is_file($zipPath)) {
            $this->error('No se encontró el archivo ZIP de respaldo indicado.');

            return self::FAILURE;
        }

        $connection = $this->option('connection');
        $connectionName = is_string($connection) && trim($connection) !== '' ? trim($connection) : null;
        $keepTemp = (bool) $this->option('keep-temp');

        $result = $verifier->verify($zipPath, $connectionName, $keepTemp);

        $this->info('Restauración de prueba verificada SIN ERRORES:');
        $this->line(" - Archivo ZIP: {$result['zip_path']}");
        $this->line(" - Tablas restauradas en BD temporal ({$result['temp_database']}): {$result['restored_tables_count']}");
        $this->line(" - Migraciones verificadas: {$result['restored_migrations_count']}");
        $this->line(" - Archivos verificados por SHA-256: {$result['verified_files_count']} (privados: {$result['verified_private_files_count']})");
        $this->line(' - Limpieza automática ejecutada: '.($result['cleaned_up'] ? 'Sí' : 'No (--keep-temp)'));

        return self::SUCCESS;
    }
}
