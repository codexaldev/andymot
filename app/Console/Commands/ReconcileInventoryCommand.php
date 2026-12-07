<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\InventoryReconciliationService;
use Illuminate\Console\Command;

/**
 * Reconciles branch_stocks against immutable Kardex (stock_movements) and active stock_reservations (CA-05-04 / R-BR-03).
 */
final class ReconcileInventoryCommand extends Command
{
    protected $signature = 'inventory:reconcile
        {--branch= : ID de una sucursal específica para conciliar (opcional)}';

    protected $description = 'Concilia existencias (branch_stocks) contra Kardex inmutable (stock_movements) y reservas activas.';

    public function handle(InventoryReconciliationService $reconciliationService): int
    {
        $branchOption = $this->option('branch');
        $branchId = is_numeric($branchOption) ? (int) $branchOption : null;

        $report = $reconciliationService->reconcile($branchId);

        $this->info(sprintf(
            'Conciliación completada: %d sucursal(es), %d producto(s) evaluados, %d movimiento(s) Kardex verificados.',
            $report['branches_checked'],
            $report['stocks_checked'],
            $report['movements_checked'],
        ));

        if ($report['discrepancies'] === []) {
            $this->info('Resultado: 0 discrepancias detectadas. Inventario 100% conciliado.');

            return self::SUCCESS;
        }

        $this->error(sprintf('Se detectaron %d discrepancia(s) de inventario:', count($report['discrepancies'])));
        $this->table(
            ['Sucursal', 'Producto ID', 'Verificación', 'Esperado', 'Actual'],
            array_map(
                static fn (array $row): array => [
                    "{$row['branch_code']} (#{$row['branch_id']})",
                    (string) $row['product_id'],
                    $row['check'],
                    $row['expected'],
                    $row['actual'],
                ],
                $report['discrepancies'],
            ),
        );

        return self::FAILURE;
    }
}
