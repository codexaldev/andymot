<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Alerts\SystemAlertService;
use Illuminate\Console\Command;

final class SyncSystemAlertsCommand extends Command
{
    protected $signature = 'codexal:alerts-sync {--branch= : ID de sucursal específica (opcional)}';

    protected $description = 'Evalúa y actualiza las alertas operativas, fiscales y de caja por sucursal.';

    public function handle(SystemAlertService $alertService): int
    {
        $branchOption = $this->option('branch');
        if (is_numeric($branchOption) && (int) $branchOption > 0) {
            $count = $alertService->syncBranchAlerts((int) $branchOption);
            $this->info("Alertas sincronizadas para sucursal #{$branchOption}: {$count} activas.");

            return self::SUCCESS;
        }

        $total = $alertService->syncAllBranches();
        $this->info("Alertas sincronizadas en todas las sucursales activas: {$total} activas.");

        return self::SUCCESS;
    }
}
