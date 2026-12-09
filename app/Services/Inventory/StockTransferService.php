<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Enums\StockMovementType;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\StockTransfer;
use App\Models\StockTransferItem;
use App\Models\User;
use App\Services\Audit\OperationalAuditService;
use App\Support\Math\DecimalCalculator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Atomic inter-branch stock transfer engine with automatic transfer receipt ("Boleta de traslado")
 * and operational audit trail.
 */
final readonly class StockTransferService
{
    public function __construct(
        private DecimalCalculator $calculator,
        private OperationalAuditService $operationalAuditService,
    ) {}

    /**
     * @param  list<array{product_id: int, quantity: string|int|float}>  $items
     */
    public function transfer(
        User $actor,
        int $sourceBranchId,
        int $destinationBranchId,
        array $items,
        ?string $notes = null,
    ): StockTransfer {
        if ($sourceBranchId === $destinationBranchId) {
            throw ValidationException::withMessages([
                'destination_branch_id' => 'La sede destino debe ser diferente a la sede origen.',
            ]);
        }

        if ($items === []) {
            throw ValidationException::withMessages([
                'items' => 'Debes seleccionar al menos un producto para trasladar.',
            ]);
        }

        // Aggregate duplicate product lines defensively
        /** @var array<int, string> $aggregated */
        $aggregated = [];
        foreach ($items as $row) {
            $productId = (int) $row['product_id'];
            $qty = $this->calculator->roundUnit((string) $row['quantity']);

            if (! $this->calculator->isPositive($qty)) {
                throw ValidationException::withMessages([
                    'items' => 'Todas las cantidades del traslado deben ser mayores a cero.',
                ]);
            }

            $aggregated[$productId] = isset($aggregated[$productId])
                ? $this->calculator->add($aggregated[$productId], $qty, DecimalCalculator::SCALE_UNIT)
                : $qty;
        }

        ksort($aggregated);

        return DB::transaction(function () use ($actor, $sourceBranchId, $destinationBranchId, $aggregated, $notes): StockTransfer {
            $sourceBranch = Branch::query()->whereKey($sourceBranchId)->where('is_active', true)->first();
            $destinationBranch = Branch::query()->whereKey($destinationBranchId)->where('is_active', true)->first();

            if (! $sourceBranch instanceof Branch || ! $destinationBranch instanceof Branch) {
                throw ValidationException::withMessages([
                    'source_branch_id' => 'Tanto la sede origen como la sede destino deben existir y estar activas.',
                ]);
            }

            $transferNumber = $this->nextTransferNumber();
            $transferredAt = now();

            $transfer = StockTransfer::query()->create([
                'transfer_number' => $transferNumber,
                'source_branch_id' => $sourceBranch->id,
                'destination_branch_id' => $destinationBranch->id,
                'created_by' => $actor->id,
                'transferred_at' => $transferredAt,
                'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
            ]);

            $products = Product::query()
                ->whereIn('id', array_keys($aggregated))
                ->get()
                ->keyBy('id');

            foreach ($aggregated as $productId => $qty) {
                $product = $products->get($productId);
                if (! $product instanceof Product) {
                    throw ValidationException::withMessages([
                        'items' => 'Uno de los productos seleccionados no existe en el catálogo.',
                    ]);
                }

                // Lock source and destination stock rows in deterministic branch order to avoid deadlocks
                $branchOrder = [$sourceBranch->id, $destinationBranch->id];
                sort($branchOrder);

                /** @var array<int, BranchStock|null> $lockedStocks */
                $lockedStocks = [];
                foreach ($branchOrder as $bid) {
                    $lockedStocks[$bid] = BranchStock::query()
                        ->withoutBranchScope()
                        ->where('branch_id', $bid)
                        ->where('product_id', $product->id)
                        ->lockForUpdate()
                        ->first();
                }

                $sourceStock = $lockedStocks[$sourceBranch->id];
                $availableSource = $sourceStock instanceof BranchStock
                    ? $this->calculator->roundUnit($sourceStock->available_stock)
                    : '0.0000';

                if (! $sourceStock instanceof BranchStock || $this->calculator->isGreaterThan($qty, $availableSource)) {
                    throw ValidationException::withMessages([
                        'items' => "Stock insuficiente en {$sourceBranch->name} para {$product->name} (disponible: {$availableSource}, solicitado: {$qty}).",
                    ]);
                }

                $unitCost = $this->calculator->roundUnit($sourceStock->average_cost);
                if (! $this->calculator->isPositive($unitCost) && $this->calculator->isPositive($product->cost_price)) {
                    $unitCost = $this->calculator->roundUnit($product->cost_price);
                }

                // 1. Deduct from source branch
                $sourceBeforePhysical = $this->calculator->roundUnit($sourceStock->physical_stock);
                $sourceBeforeCost = $this->calculator->roundUnit($sourceStock->average_cost);
                $newSourcePhysical = $this->calculator->subtract(
                    $sourceBeforePhysical,
                    $qty,
                    DecimalCalculator::SCALE_UNIT,
                );
                $sourceStock->update([
                    'physical_stock' => $newSourcePhysical,
                ]);

                $lineTotalCost = $this->calculator->multiply($qty, $unitCost, DecimalCalculator::SCALE_TOTAL);

                StockMovement::query()->create([
                    'branch_id' => $sourceBranch->id,
                    'product_id' => $product->id,
                    'user_id' => $actor->id,
                    'movement_type' => StockMovementType::TransferOut,
                    'quantity' => $qty,
                    'unit_cost' => $unitCost,
                    'total_cost' => $lineTotalCost,
                    'stock_before' => $sourceBeforePhysical,
                    'stock_after' => $newSourcePhysical,
                    'avg_cost_before' => $sourceBeforeCost,
                    'avg_cost_after' => $sourceBeforeCost,
                    'movement_date' => $transferredAt,
                    'document_date' => $transferredAt->toDateString(),
                    'reference_type' => 'stock_transfer',
                    'reference_id' => $transfer->id,
                    'notes' => "Traslado {$transferNumber} hacia {$destinationBranch->code} ({$destinationBranch->name})",
                ]);

                // 2. Add to destination branch (creating BranchStock row if needed)
                $destStock = $lockedStocks[$destinationBranch->id];
                if (! $destStock instanceof BranchStock) {
                    $destBeforePhysical = '0.0000';
                    $destBeforeCost = '0.0000';
                    $destStock = BranchStock::query()->create([
                        'branch_id' => $destinationBranch->id,
                        'product_id' => $product->id,
                        'physical_stock' => $qty,
                        'reserved_stock' => '0.0000',
                        'min_stock' => $this->calculator->roundUnit($product->minimum_stock),
                        'average_cost' => $unitCost,
                    ]);
                    $newDestPhysical = $qty;
                    $newDestAvgCost = $unitCost;
                } else {
                    $destBeforePhysical = $this->calculator->roundUnit($destStock->physical_stock);
                    $destBeforeCost = $this->calculator->roundUnit($destStock->average_cost);
                    $newDestPhysical = $this->calculator->add($destBeforePhysical, $qty, DecimalCalculator::SCALE_UNIT);

                    if ($this->calculator->isPositive($newDestPhysical)) {
                        $oldValue = $this->calculator->multiply($destBeforePhysical, $destBeforeCost, DecimalCalculator::SCALE_UNIT);
                        $inValue = $this->calculator->multiply($qty, $unitCost, DecimalCalculator::SCALE_UNIT);
                        $totalValue = $this->calculator->add($oldValue, $inValue, DecimalCalculator::SCALE_UNIT);
                        $newDestAvgCost = $this->calculator->divide($totalValue, $newDestPhysical, DecimalCalculator::SCALE_UNIT);
                    } else {
                        $newDestAvgCost = $unitCost;
                    }

                    $destStock->update([
                        'physical_stock' => $newDestPhysical,
                        'average_cost' => $newDestAvgCost,
                    ]);
                }

                StockMovement::query()->create([
                    'branch_id' => $destinationBranch->id,
                    'product_id' => $product->id,
                    'user_id' => $actor->id,
                    'movement_type' => StockMovementType::TransferIn,
                    'quantity' => $qty,
                    'unit_cost' => $unitCost,
                    'total_cost' => $lineTotalCost,
                    'stock_before' => $destBeforePhysical,
                    'stock_after' => $newDestPhysical,
                    'avg_cost_before' => $destBeforeCost,
                    'avg_cost_after' => $newDestAvgCost,
                    'movement_date' => $transferredAt,
                    'document_date' => $transferredAt->toDateString(),
                    'reference_type' => 'stock_transfer',
                    'reference_id' => $transfer->id,
                    'notes' => "Traslado {$transferNumber} desde {$sourceBranch->code} ({$sourceBranch->name})",
                ]);

                StockTransferItem::query()->create([
                    'stock_transfer_id' => $transfer->id,
                    'product_id' => $product->id,
                    'quantity' => $qty,
                    'unit_cost_snapshot' => $unitCost,
                ]);
            }

            $this->operationalAuditService->record(
                actor: $actor,
                action: 'transfer_receipt_issued',
                documentNumber: $transferNumber,
                description: "Emitió Boleta de Traslado #{$transferNumber}",
                branchId: $sourceBranch->id,
                occurredAt: $transferredAt,
            );

            return $transfer->load(['sourceBranch', 'destinationBranch', 'creator', 'items.product']);
        });
    }

    private function nextTransferNumber(): string
    {
        $last = StockTransfer::query()
            ->orderByDesc('id')
            ->lockForUpdate()
            ->first(['id', 'transfer_number']);

        $nextSeq = 1;
        if ($last instanceof StockTransfer) {
            if (preg_match('/(\d+)$/', $last->transfer_number, $matches) === 1) {
                $nextSeq = ((int) $matches[1]) + 1;
            } else {
                $nextSeq = $last->id + 1;
            }
        }

        return 'T-'.str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
    }
}
