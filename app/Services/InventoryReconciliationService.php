<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\StockReservationStatus;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\StockMovement;
use App\Models\StockReservation;
use App\Support\Math\DecimalCalculator;

/**
 * Reconciles branch_stocks against immutable stock_movements (Kardex) and active stock_reservations (CA-05-04).
 */
final readonly class InventoryReconciliationService
{
    public function __construct(
        private DecimalCalculator $calculator,
    ) {}

    /**
     * @return array{
     *     branches_checked: int,
     *     stocks_checked: int,
     *     movements_checked: int,
     *     discrepancies: list<array{branch_id: int, branch_code: string, product_id: int, check: string, expected: string, actual: string}>
     * }
     */
    public function reconcile(?int $branchId = null): array
    {
        $branches = Branch::query()
            ->when($branchId !== null, static fn ($q) => $q->whereKey($branchId))
            ->orderBy('id')
            ->get();

        $stocksChecked = 0;
        $movementsChecked = 0;
        $discrepancies = [];

        foreach ($branches as $branch) {
            $branchResult = $this->reconcileBranch($branch);
            $stocksChecked += $branchResult['stocks_checked'];
            $movementsChecked += $branchResult['movements_checked'];

            foreach ($branchResult['discrepancies'] as $discrepancy) {
                $discrepancies[] = $discrepancy;
            }
        }

        return [
            'branches_checked' => $branches->count(),
            'stocks_checked' => $stocksChecked,
            'movements_checked' => $movementsChecked,
            'discrepancies' => $discrepancies,
        ];
    }

    /**
     * @return array{
     *     stocks_checked: int,
     *     movements_checked: int,
     *     discrepancies: list<array{branch_id: int, branch_code: string, product_id: int, check: string, expected: string, actual: string}>
     * }
     */
    public function reconcileBranch(Branch $branch): array
    {
        $stocks = BranchStock::query()
            ->withoutBranchScope()
            ->where('branch_id', $branch->id)
            ->get()
            ->keyBy('product_id');

        $movementsByProduct = StockMovement::query()
            ->withoutBranchScope()
            ->where('branch_id', $branch->id)
            ->orderBy('id')
            ->get()
            ->groupBy('product_id');

        $activeReservationsByProduct = StockReservation::query()
            ->withoutBranchScope()
            ->where('branch_id', $branch->id)
            ->where('status', StockReservationStatus::Active->value)
            ->get()
            ->groupBy('product_id');

        /** @var list<int> $allProductIds */
        $allProductIds = array_values(array_unique(array_merge(
            $stocks->keys()->map(static fn (mixed $k): int => (int) $k)->all(),
            $movementsByProduct->keys()->map(static fn (mixed $k): int => (int) $k)->all(),
            $activeReservationsByProduct->keys()->map(static fn (mixed $k): int => (int) $k)->all(),
        )));
        sort($allProductIds);

        $discrepancies = [];
        $movementsChecked = 0;

        foreach ($allProductIds as $productId) {
            $stock = $stocks->get($productId);
            $movements = $movementsByProduct->get($productId) ?? collect();
            $reservations = $activeReservationsByProduct->get($productId) ?? collect();

            $replayedPhysical = '0.0000';
            $lastAvgCost = '0.0000';

            foreach ($movements as $movement) {
                $movementsChecked++;

                if ($this->calculator->compare($movement->stock_before, $replayedPhysical) !== 0) {
                    $discrepancies[] = [
                        'branch_id' => $branch->id,
                        'branch_code' => $branch->code,
                        'product_id' => $productId,
                        'check' => "kardex_chain_before#{$movement->id}",
                        'expected' => $replayedPhysical,
                        'actual' => $this->calculator->roundUnit($movement->stock_before),
                    ];
                }

                $expectedAfter = $movement->movement_type->isInbound()
                    ? $this->calculator->add($replayedPhysical, $movement->quantity, DecimalCalculator::SCALE_UNIT)
                    : $this->calculator->subtract($replayedPhysical, $movement->quantity, DecimalCalculator::SCALE_UNIT);

                if ($this->calculator->compare($movement->stock_after, $expectedAfter) !== 0) {
                    $discrepancies[] = [
                        'branch_id' => $branch->id,
                        'branch_code' => $branch->code,
                        'product_id' => $productId,
                        'check' => "kardex_chain_after#{$movement->id}",
                        'expected' => $expectedAfter,
                        'actual' => $this->calculator->roundUnit($movement->stock_after),
                    ];
                }

                $replayedPhysical = $expectedAfter;
                $lastAvgCost = $this->calculator->roundUnit($movement->avg_cost_after);
            }

            $expectedReserved = $this->calculator->sum(
                $reservations->map(static fn (StockReservation $res): string => $res->quantity)->all(),
                DecimalCalculator::SCALE_UNIT,
            );

            $actualPhysical = $stock instanceof BranchStock ? $this->calculator->roundUnit($stock->physical_stock) : '0.0000';
            $actualReserved = $stock instanceof BranchStock ? $this->calculator->roundUnit($stock->reserved_stock) : '0.0000';
            $actualAvailable = $stock instanceof BranchStock ? $this->calculator->roundUnit($stock->available_stock) : '0.0000';
            $actualAvgCost = $stock instanceof BranchStock ? $this->calculator->roundUnit($stock->average_cost) : '0.0000';

            if ($this->calculator->compare($actualPhysical, $replayedPhysical) !== 0) {
                $discrepancies[] = [
                    'branch_id' => $branch->id,
                    'branch_code' => $branch->code,
                    'product_id' => $productId,
                    'check' => 'physical_stock_vs_kardex',
                    'expected' => $replayedPhysical,
                    'actual' => $actualPhysical,
                ];
            }

            if ($this->calculator->compare($actualReserved, $expectedReserved) !== 0) {
                $discrepancies[] = [
                    'branch_id' => $branch->id,
                    'branch_code' => $branch->code,
                    'product_id' => $productId,
                    'check' => 'reserved_stock_vs_active_reservations',
                    'expected' => $expectedReserved,
                    'actual' => $actualReserved,
                ];
            }

            $expectedAvailable = $this->calculator->subtract($actualPhysical, $actualReserved, DecimalCalculator::SCALE_UNIT);
            if ($this->calculator->compare($actualAvailable, $expectedAvailable) !== 0 || $this->calculator->isNegative($actualAvailable)) {
                $discrepancies[] = [
                    'branch_id' => $branch->id,
                    'branch_code' => $branch->code,
                    'product_id' => $productId,
                    'check' => 'available_stock_invariant',
                    'expected' => $expectedAvailable,
                    'actual' => $actualAvailable,
                ];
            }

            if ($movements->isNotEmpty() && $this->calculator->compare($actualAvgCost, $lastAvgCost) !== 0) {
                $discrepancies[] = [
                    'branch_id' => $branch->id,
                    'branch_code' => $branch->code,
                    'product_id' => $productId,
                    'check' => 'average_cost_vs_kardex',
                    'expected' => $lastAvgCost,
                    'actual' => $actualAvgCost,
                ];
            }
        }

        return [
            'stocks_checked' => count($allProductIds),
            'movements_checked' => $movementsChecked,
            'discrepancies' => $discrepancies,
        ];
    }
}
