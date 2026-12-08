<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Backup\BackupService;
use Illuminate\Console\Command;

final class CleanBackupsCommand extends Command
{
    protected $signature = 'codexal:backup-clean';

    protected $description = 'Elimina respaldos antiguos según la política de retención conservando siempre el más reciente.';

    public function handle(BackupService $backupService): int
    {
        $result = $backupService->cleanOldBackups();

        $this->info(sprintf(
            'Limpieza de respaldos finalizada: %d eliminado(s), %d conservado(s).',
            $result['deleted_count'],
            $result['kept_count'],
        ));

        return self::SUCCESS;
    }
}
