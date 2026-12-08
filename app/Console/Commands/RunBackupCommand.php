<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Backup\BackupService;
use Illuminate\Console\Command;

final class RunBackupCommand extends Command
{
    protected $signature = 'codexal:backup-run
        {--connection= : Conexión de base de datos a respaldar (por defecto la conexión activa)}
        {--clean : Ejecuta limpieza de retención al finalizar}';

    protected $description = 'Genera un respaldo completo verificable (BD MySQL/MariaDB + archivos privados/públicos).';

    public function handle(BackupService $backupService): int
    {
        $connection = $this->option('connection');
        $connectionName = is_string($connection) && trim($connection) !== '' ? trim($connection) : null;

        $result = $backupService->runFullBackup(null, $connectionName);

        $this->info(sprintf(
            'Respaldo generado: %s (%s KB, %d archivo(s) privado(s), SHA-256: %s)',
            $result['filename'],
            number_format($result['size_bytes'] / 1024, 2, '.', ''),
            $result['private_files_count'],
            $result['sha256'],
        ));

        if ((bool) $this->option('clean')) {
            $cleaned = $backupService->cleanOldBackups();
            $this->line(sprintf(
                'Retención aplicada: %d eliminado(s), %d conservado(s).',
                $cleaned['deleted_count'],
                $cleaned['kept_count'],
            ));
        }

        return self::SUCCESS;
    }
}
