<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\StockMovementType;
use App\Enums\StockReservationStatus;
use App\Exceptions\InventoryException;
use App\Models\BranchStock;
use App\Models\InventoryClosure;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\StockReservation;
use App\Models\User;
use App\Support\Math\DecimalCalculator;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Transactional, concurrency-safe, idempotent inventory engine (R-INV-01..04 / R-FIN-01).
 *
 * All calculations execute strictly via brick/math (HALF_UP, 4 decimals) with SELECT ... FOR UPDATE row locking.
 */
final readonly class InventoryService
{
    public function __construct(
        private DecimalCalculator $calculator,
        private AuditLogger $auditLogger,
    ) {}

    /**
     * Reserves available stock atomically with row locking and optional idempotency key (R-INV-01 / R-INV-02 / CA-05-01).
     */
    public function reserve(
        int $branchId,
        int $productId,
        string $quantity,
        string $referenceType,
        int $referenceId,
        ?User $actor = null,
        ?string $idempotencyKey = null,
        ?string $notes = null,
    ): StockReservation {
        $product = Product::query()->findOrFail($productId);
        $qty = $this->normalizePositiveQuantity($product, $quantity);
        $cleanKey = $idempotencyKey !== null && trim($idempotencyKey) !== '' ? trim($idempotencyKey) : null;

        return DB::transaction(function () use ($branchId, $product, $qty, $referenceType, $referenceId, $actor, $cleanKey, $notes): StockReservation {
            if ($cleanKey !== null) {
                $existing = StockReservation::query()
                    ->withoutBranchScope()
                    ->where('branch_id', $branchId)
                    ->where('idempotency_key', $cleanKey)
                    ->lockForUpdate()
                    ->first();

                if ($existing instanceof StockReservation) {
                    return $existing;
                }
            }

            $stock = $this->lockOrCreateBranchStock($branchId, $product);
            $available = $this->calculator->subtract($stock->physical_stock, $stock->reserved_stock, DecimalCalculator::SCALE_UNIT);

            if ($this->calculator->isLessThan($available, $qty)) {
                throw InventoryException::insufficientStock($product->sku, $available, $qty);
            }

            $stock->reserved_stock = $this->calculator->add($stock->reserved_stock, $qty, DecimalCalculator::SCALE_UNIT);
            $stock->save();

            return StockReservation::query()->create([
                'branch_id' => $branchId,
                'product_id' => $product->id,
                'quantity' => $qty,
                'status' => StockReservationStatus::Active,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'idempotency_key' => $cleanKey,
                'user_id' => $actor?->id,
                'notes' => $this->nullableTrim($notes),
            ]);
        }, attempts: 5);
    }

    /**
     * Idempotently releases an active reservation (CA-05-02). Calling twice never duplicates or alters stock.
     */
    public function releaseReservation(
        int $reservationId,
        ?User $actor = null,
        ?string $notes = null,
    ): StockReservation {
        return DB::transaction(function () use ($reservationId, $actor, $notes): StockReservation {
            $reservation = StockReservation::query()
                ->withoutBranchScope()
                ->whereKey($reservationId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($reservation->status === StockReservationStatus::Released) {
                return $reservation;
            }

            if ($reservation->status === StockReservationStatus::Committed) {
                throw InventoryException::invalidReservationTransition(
                    $reservation->id,
                    $reservation->status->value,
                    StockReservationStatus::Released->value,
                );
            }

            $product = Product::query()->findOrFail($reservation->product_id);
            $stock = $this->lockOrCreateBranchStock($reservation->branch_id, $product);

            $stock->reserved_stock = $this->calculator->subtract(
                $stock->reserved_stock,
                $reservation->quantity,
                DecimalCalculator::SCALE_UNIT,
            );
            $stock->save();

            $reservation->status = StockReservationStatus::Released;
            $reservation->released_at = now();
            if ($notes !== null && trim($notes) !== '') {
                $reservation->notes = trim($notes);
            }
            $reservation->save();

            $this->auditLogger->log(
                logName: 'inventory',
                event: 'reservation_released',
                description: "Reserva #{$reservation->id} liberada ({$reservation->quantity} de {$product->sku}).",
                subject: $reservation,
                causer: $actor,
                properties: [
                    'reservation_id' => $reservation->id,
                    'product_id' => $product->id,
                    'quantity' => $reservation->quantity,
                ],
                branchId: $reservation->branch_id,
            );

            return $reservation->refresh();
        });
    }

    /**
     * Idempotently commits an active reservation to a physical outbound Kardex movement (CA-05-02 / R-INV-04 Rule 2).
     * Calling twice returns the already-created StockMovement without duplicating or altering stock.
     */
    public function commitReservationOut(
        int $reservationId,
        string $referenceType,
        int $referenceId,
        ?User $actor = null,
        ?CarbonInterface $movementDate = null,
        ?CarbonInterface $documentDate = null,
        ?string $notes = null,
        StockMovementType $movementType = StockMovementType::ReservationCommitOut,
    ): StockMovement {
        if (! in_array($movementType, [StockMovementType::ReservationCommitOut, StockMovementType::WarrantyOut], true)) {
            throw ValidationException::withMessages([
                'movement_type' => 'El tipo de salida para liquidación de reserva debe ser venta/orden o garantía (warranty_out).',
            ]);
        }

        $effectiveMovementDate = $movementDate ?? now();
        $effectiveDocumentDate = $documentDate ?? $effectiveMovementDate;

        return DB::transaction(function () use (
            $reservationId,
            $referenceType,
            $referenceId,
            $actor,
            $effectiveMovementDate,
            $effectiveDocumentDate,
            $notes,
            $movementType,
        ): StockMovement {
            $reservation = StockReservation::query()
                ->withoutBranchScope()
                ->whereKey($reservationId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($reservation->status === StockReservationStatus::Committed) {
                return StockMovement::query()
                    ->withoutBranchScope()
                    ->where('stock_reservation_id', $reservation->id)
                    ->firstOrFail();
            }

            if ($reservation->status === StockReservationStatus::Released) {
                throw InventoryException::invalidReservationTransition(
                    $reservation->id,
                    $reservation->status->value,
                    StockReservationStatus::Committed->value,
                );
            }

            $this->assertPeriodOpen($reservation->branch_id, $effectiveDocumentDate);

            $product = Product::query()->findOrFail($reservation->product_id);
            $stock = $this->lockOrCreateBranchStock($reservation->branch_id, $product);

            $qty = $this->calculator->roundUnit($reservation->quantity);
            $stockBefore = $this->calculator->roundUnit($stock->physical_stock);
            $avgCostBefore = $this->calculator->roundUnit($stock->average_cost);

            if ($this->calculator->isLessThan($stockBefore, $qty)) {
                throw InventoryException::insufficientStock($product->sku, $stockBefore, $qty);
            }

            $stockAfter = $this->calculator->subtract($stockBefore, $qty, DecimalCalculator::SCALE_UNIT);
            $newReserved = $this->calculator->subtract($stock->reserved_stock, $qty, DecimalCalculator::SCALE_UNIT);
            $totalCost = $this->calculator->multiply($qty, $avgCostBefore, DecimalCalculator::SCALE_UNIT);

            $stock->physical_stock = $stockAfter;
            $stock->reserved_stock = $newReserved;
            // Rule 2: Normal outbound commit preserves CPP unchanged.
            $stock->save();

            $reservation->status = StockReservationStatus::Committed;
            $reservation->committed_at = now();
            $reservation->save();

            return StockMovement::query()->create([
                'branch_id' => $reservation->branch_id,
                'product_id' => $product->id,
                'stock_reservation_id' => $reservation->id,
                'movement_type' => $movementType,
                'quantity' => $qty,
                'unit_cost' => $avgCostBefore,
                'total_cost' => $totalCost,
                'stock_before' => $stockBefore,
                'stock_after' => $stockAfter,
                'avg_cost_before' => $avgCostBefore,
                'avg_cost_after' => $avgCostBefore,
                'movement_date' => $effectiveMovementDate,
                'document_date' => $effectiveDocumentDate->toDateString(),
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'user_id' => $actor?->id,
                'notes' => $this->nullableTrim($notes) ?? "Liquidación de reserva #{$reservation->id}.",
            ]);
        });
    }

    /**
     * Records an initial inventory opening balance movement recalculating branch CPP (CA-08B-02 / R-INV-04).
     */
    public function openingBalance(
        int $branchId,
        int $productId,
        string $quantity,
        string $unitCost,
        ?User $actor = null,
        ?string $referenceType = 'csv_import',
        ?int $referenceId = null,
        ?CarbonInterface $movementDate = null,
        ?CarbonInterface $documentDate = null,
        ?string $notes = null,
        ?string $minStock = null,
        ?string $binLocation = null,
    ): StockMovement {
        return DB::transaction(function () use (
            $branchId,
            $productId,
            $quantity,
            $unitCost,
            $actor,
            $referenceType,
            $referenceId,
            $movementDate,
            $documentDate,
            $notes,
            $minStock,
            $binLocation,
        ): StockMovement {
            $movement = $this->recordValuedInbound(
                branchId: $branchId,
                productId: $productId,
                movementType: StockMovementType::OpeningBalance,
                quantity: $quantity,
                unitCost: $unitCost,
                referenceType: $referenceType,
                referenceId: $referenceId,
                actor: $actor,
                movementDate: $movementDate,
                documentDate: $documentDate,
                notes: $notes ?? 'Saldo inicial de inventario (importación CSV).',
            );

            if ($minStock !== null || ($binLocation !== null && trim($binLocation) !== '')) {
                $stock = BranchStock::query()
                    ->withoutBranchScope()
                    ->where('branch_id', $branchId)
                    ->where('product_id', $productId)
                    ->lockForUpdate()
                    ->first();

                if ($stock instanceof BranchStock) {
                    if ($minStock !== null) {
                        $stock->min_stock = $this->normalizeNonNegativeCost($minStock);
                    }
                    if ($binLocation !== null && trim($binLocation) !== '') {
                        $stock->bin_location = trim($binLocation);
                    }
                    $stock->save();
                }
            }

            return $movement;
        });
    }

    /**
     * Records a purchase inbound movement recalculating weighted-average CPP (R-INV-04 Rule 1).
     */
    public function purchaseIn(
        int $branchId,
        int $productId,
        string $quantity,
        string $unitCostPen,
        string $referenceType,
        int $referenceId,
        ?User $actor = null,
        ?CarbonInterface $movementDate = null,
        ?CarbonInterface $documentDate = null,
        ?string $notes = null,
    ): StockMovement {
        return $this->recordValuedInbound(
            branchId: $branchId,
            productId: $productId,
            movementType: StockMovementType::PurchaseIn,
            quantity: $quantity,
            unitCost: $unitCostPen,
            referenceType: $referenceType,
            referenceId: $referenceId,
            actor: $actor,
            movementDate: $movementDate,
            documentDate: $documentDate,
            notes: $notes,
        );
    }

    /**
     * Records a direct inbound movement recalculating weighted-average CPP (R-INV-04 Rule 1).
     */
    public function directIn(
        int $branchId,
        int $productId,
        string $quantity,
        string $unitCost,
        ?User $actor = null,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?CarbonInterface $movementDate = null,
        ?CarbonInterface $documentDate = null,
        ?string $notes = null,
    ): StockMovement {
        return $this->recordValuedInbound(
            branchId: $branchId,
            productId: $productId,
            movementType: StockMovementType::DirectIn,
            quantity: $quantity,
            unitCost: $unitCost,
            referenceType: $referenceType,
            referenceId: $referenceId,
            actor: $actor,
            movementDate: $movementDate,
            documentDate: $documentDate,
            notes: $notes,
        );
    }

    /**
     * Records a direct outbound movement (POS / internal consumption) without modifying CPP (R-INV-04 Rule 2).
     */
    public function directOut(
        int $branchId,
        int $productId,
        string $quantity,
        ?User $actor = null,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?CarbonInterface $movementDate = null,
        ?CarbonInterface $documentDate = null,
        ?string $notes = null,
    ): StockMovement {
        return $this->recordStandardOutbound(
            branchId: $branchId,
            productId: $productId,
            movementType: StockMovementType::DirectOut,
            quantity: $quantity,
            referenceType: $referenceType,
            referenceId: $referenceId,
            actor: $actor,
            movementDate: $movementDate,
            documentDate: $documentDate,
            notes: $notes,
        );
    }

    /**
     * Customer return inbound at original cost_price_snapshot preserving value = stock * CPP (R-INV-04 Rule 3 / CA-05-03).
     */
    public function customerReturnIn(
        int $branchId,
        int $productId,
        string $quantity,
        string $originalCostSnapshot,
        ?User $actor = null,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?CarbonInterface $movementDate = null,
        ?CarbonInterface $documentDate = null,
        ?string $notes = null,
    ): StockMovement {
        return $this->recordValuedInbound(
            branchId: $branchId,
            productId: $productId,
            movementType: StockMovementType::CustomerReturnIn,
            quantity: $quantity,
            unitCost: $originalCostSnapshot,
            referenceType: $referenceType,
            referenceId: $referenceId,
            actor: $actor,
            movementDate: $movementDate,
            documentDate: $documentDate,
            notes: $notes ?? 'Devolución de cliente al costo histórico original.',
        );
    }

    /**
     * Supplier return outbound at originalPurchaseCost without division by zero when stock hits 0 (R-INV-04 Rule 4 / CA-05-03).
     */
    public function supplierReturnOut(
        int $branchId,
        int $productId,
        string $quantity,
        string $originalPurchaseCost,
        ?User $actor = null,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?CarbonInterface $movementDate = null,
        ?CarbonInterface $documentDate = null,
        ?string $notes = null,
    ): StockMovement {
        $product = Product::query()->findOrFail($productId);
        $qty = $this->normalizePositiveQuantity($product, $quantity);
        $origCost = $this->normalizeNonNegativeCost($originalPurchaseCost);
        $effectiveMovementDate = $movementDate ?? now();
        $effectiveDocumentDate = $documentDate ?? $effectiveMovementDate;

        return DB::transaction(function () use (
            $branchId,
            $product,
            $qty,
            $origCost,
            $actor,
            $referenceType,
            $referenceId,
            $effectiveMovementDate,
            $effectiveDocumentDate,
            $notes,
        ): StockMovement {
            $this->assertPeriodOpen($branchId, $effectiveDocumentDate);

            $stock = $this->lockOrCreateBranchStock($branchId, $product);
            $stockBefore = $this->calculator->roundUnit($stock->physical_stock);
            $avgCostBefore = $this->calculator->roundUnit($stock->average_cost);
            $available = $this->calculator->subtract($stockBefore, $stock->reserved_stock, DecimalCalculator::SCALE_UNIT);

            if ($this->calculator->isLessThan($available, $qty)) {
                throw InventoryException::insufficientStock($product->sku, $available, $qty);
            }

            $s0 = BigDecimal::of($stockBefore);
            $c0 = BigDecimal::of($avgCostBefore);
            $q = BigDecimal::of($qty);
            $cOrig = BigDecimal::of($origCost);

            $s1 = $s0->minus($q)->toScale(DecimalCalculator::SCALE_UNIT, RoundingMode::HalfUp);

            if ($s1->isZero()) {
                // Zero remaining stock: explicitly avoid division by zero and reset CPP to 0.0000.
                $avgCostAfter = '0.0000';
            } else {
                $remainingValue = $s0->multipliedBy($c0)->minus($q->multipliedBy($cOrig));
                $avgCostAfter = $remainingValue->isNegativeOrZero()
                    ? '0.0000'
                    : $remainingValue->dividedBy($s1, DecimalCalculator::SCALE_UNIT, RoundingMode::HalfUp)->__toString();
            }

            $stockAfter = $s1->__toString();
            $totalCost = $q->multipliedBy($cOrig)->toScale(DecimalCalculator::SCALE_UNIT, RoundingMode::HalfUp)->__toString();

            $stock->physical_stock = $stockAfter;
            $stock->average_cost = $avgCostAfter;
            $stock->save();

            $movement = StockMovement::query()->create([
                'branch_id' => $branchId,
                'product_id' => $product->id,
                'movement_type' => StockMovementType::SupplierReturnOut,
                'quantity' => $qty,
                'unit_cost' => $origCost,
                'total_cost' => $totalCost,
                'stock_before' => $stockBefore,
                'stock_after' => $stockAfter,
                'avg_cost_before' => $avgCostBefore,
                'avg_cost_after' => $avgCostAfter,
                'movement_date' => $effectiveMovementDate,
                'document_date' => $effectiveDocumentDate->toDateString(),
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'user_id' => $actor?->id,
                'notes' => $this->nullableTrim($notes) ?? 'Devolución a proveedor al costo original de compra.',
            ]);

            $this->auditLogger->log(
                logName: 'inventory',
                event: 'supplier_return_recorded',
                description: "Devolución a proveedor registrada para {$product->sku} ({$qty}).",
                subject: $movement,
                causer: $actor,
                properties: [
                    'product_id' => $product->id,
                    'sku' => $product->sku,
                    'quantity' => $qty,
                    'original_purchase_cost' => $origCost,
                    'avg_cost_before' => $avgCostBefore,
                    'avg_cost_after' => $avgCostAfter,
                ],
                branchId: $branchId,
            );

            return $movement;
        });
    }

    /**
     * Audited manual stock adjustment requiring an explicit reason (R-INV-04 Rule 5).
     */
    public function adjustStock(
        User $actor,
        int $branchId,
        int $productId,
        string $direction,
        string $quantity,
        string $reason,
        ?string $unitCost = null,
        ?CarbonInterface $documentDate = null,
    ): StockMovement {
        $cleanReason = trim($reason);
        if (mb_strlen($cleanReason) < 5) {
            throw ValidationException::withMessages([
                'reason' => 'El motivo del ajuste manual es obligatorio (mínimo 5 caracteres).',
            ]);
        }

        if ($direction === 'in') {
            $resolvedUnitCost = $unitCost;
            if ($resolvedUnitCost === null || trim($resolvedUnitCost) === '') {
                $existingStock = BranchStock::query()
                    ->withoutBranchScope()
                    ->where('branch_id', $branchId)
                    ->where('product_id', $productId)
                    ->first();

                if ($existingStock instanceof BranchStock && $this->calculator->isPositive($existingStock->average_cost)) {
                    $resolvedUnitCost = $existingStock->average_cost;
                } else {
                    $product = Product::query()->findOrFail($productId);
                    $resolvedUnitCost = $product->cost_price;
                }
            }

            $movement = $this->recordValuedInbound(
                branchId: $branchId,
                productId: $productId,
                movementType: StockMovementType::AdjustmentIn,
                quantity: $quantity,
                unitCost: $resolvedUnitCost,
                referenceType: 'manual_adjustment',
                referenceId: null,
                actor: $actor,
                movementDate: now(),
                documentDate: $documentDate ?? now(),
                notes: $cleanReason,
            );
        } elseif ($direction === 'out') {
            $movement = $this->recordStandardOutbound(
                branchId: $branchId,
                productId: $productId,
                movementType: StockMovementType::AdjustmentOut,
                quantity: $quantity,
                referenceType: 'manual_adjustment',
                referenceId: null,
                actor: $actor,
                movementDate: now(),
                documentDate: $documentDate ?? now(),
                notes: $cleanReason,
            );
        } else {
            throw ValidationException::withMessages([
                'direction' => 'La dirección del ajuste debe ser ingreso (in) o salida (out).',
            ]);
        }

        $this->auditLogger->log(
            logName: 'inventory',
            event: 'manual_stock_adjusted',
            description: "Ajuste manual de inventario ({$movement->movement_type->value}) registrado.",
            subject: $movement,
            causer: $actor,
            properties: [
                'movement_id' => $movement->id,
                'product_id' => $productId,
                'direction' => $direction,
                'quantity' => $movement->quantity,
                'reason' => $cleanReason,
                'stock_before' => $movement->stock_before,
                'stock_after' => $movement->stock_after,
            ],
            branchId: $branchId,
        );

        return $movement;
    }

    public function updateStockSettings(
        User $actor,
        BranchStock $stock,
        string $minStock,
        ?string $binLocation,
    ): BranchStock {
        $normalizedMin = $this->normalizeNonNegativeCost($minStock);

        return DB::transaction(function () use ($actor, $stock, $normalizedMin, $binLocation): BranchStock {
            $locked = BranchStock::query()
                ->withoutBranchScope()
                ->whereKey($stock->id)
                ->lockForUpdate()
                ->firstOrFail();

            $locked->min_stock = $normalizedMin;
            $locked->bin_location = $this->nullableTrim($binLocation);
            $locked->save();

            $this->auditLogger->log(
                logName: 'inventory',
                event: 'branch_stock_settings_updated',
                description: "Stock mínimo y ubicación actualizados para existencia #{$locked->id}.",
                subject: $locked,
                causer: $actor,
                properties: [
                    'product_id' => $locked->product_id,
                    'min_stock' => $locked->min_stock,
                    'bin_location' => $locked->bin_location,
                ],
                branchId: $locked->branch_id,
            );

            return $locked->refresh();
        });
    }

    public function closeMonth(
        User $actor,
        int $branchId,
        int $year,
        int $month,
        ?string $notes = null,
    ): InventoryClosure {
        $closedThroughDate = Carbon::createFromDate($year, $month, 1)->endOfMonth()->startOfDay();

        return DB::transaction(function () use ($actor, $branchId, $year, $month, $closedThroughDate, $notes): InventoryClosure {
            $exists = InventoryClosure::query()
                ->withoutBranchScope()
                ->where('branch_id', $branchId)
                ->where('year', $year)
                ->where('month', $month)
                ->lockForUpdate()
                ->exists();

            if ($exists) {
                throw ValidationException::withMessages([
                    'month' => "El periodo {$month}/{$year} ya se encuentra cerrado para esta sucursal.",
                ]);
            }

            $closure = InventoryClosure::query()->create([
                'branch_id' => $branchId,
                'year' => $year,
                'month' => $month,
                'closed_through_date' => $closedThroughDate->toDateString(),
                'closed_by' => $actor->id,
                'closed_at' => now(),
                'notes' => $this->nullableTrim($notes),
            ]);

            $this->auditLogger->log(
                logName: 'inventory',
                event: 'inventory_month_closed',
                description: "Cierre mensual de inventario ejecutado para {$month}/{$year} (bloqueado hasta {$closedThroughDate->toDateString()}).",
                subject: $closure,
                causer: $actor,
                properties: [
                    'year' => $year,
                    'month' => $month,
                    'closed_through_date' => $closedThroughDate->toDateString(),
                    'notes' => $this->nullableTrim($notes),
                ],
                branchId: $branchId,
            );

            return $closure;
        });
    }

    public function assertPeriodOpen(int $branchId, CarbonInterface $documentDate): void
    {
        $latestClosedDate = InventoryClosure::query()
            ->withoutBranchScope()
            ->where('branch_id', $branchId)
            ->max('closed_through_date');

        if (! is_string($latestClosedDate) || $latestClosedDate === '') {
            return;
        }

        $docDateString = $documentDate->toDateString();
        $closedString = substr($latestClosedDate, 0, 10);

        if ($docDateString <= $closedString) {
            throw InventoryException::periodClosed($docDateString, $closedString);
        }
    }

    private function recordValuedInbound(
        int $branchId,
        int $productId,
        StockMovementType $movementType,
        string $quantity,
        string $unitCost,
        ?string $referenceType,
        ?int $referenceId,
        ?User $actor,
        ?CarbonInterface $movementDate,
        ?CarbonInterface $documentDate,
        ?string $notes,
    ): StockMovement {
        $product = Product::query()->findOrFail($productId);
        $qty = $this->normalizePositiveQuantity($product, $quantity);
        $cost = $this->normalizeNonNegativeCost($unitCost);
        $effectiveMovementDate = $movementDate ?? now();
        $effectiveDocumentDate = $documentDate ?? $effectiveMovementDate;

        return DB::transaction(function () use (
            $branchId,
            $product,
            $movementType,
            $qty,
            $cost,
            $referenceType,
            $referenceId,
            $actor,
            $effectiveMovementDate,
            $effectiveDocumentDate,
            $notes,
        ): StockMovement {
            $this->assertPeriodOpen($branchId, $effectiveDocumentDate);

            $stock = $this->lockOrCreateBranchStock($branchId, $product);
            $stockBefore = $this->calculator->roundUnit($stock->physical_stock);
            $avgCostBefore = $this->calculator->roundUnit($stock->average_cost);

            $s0 = BigDecimal::of($stockBefore);
            $c0 = BigDecimal::of($avgCostBefore);
            $q = BigDecimal::of($qty);
            $c = BigDecimal::of($cost);

            $s1 = $s0->plus($q)->toScale(DecimalCalculator::SCALE_UNIT, RoundingMode::HalfUp);

            if ($s0->isZero()) {
                $avgCostAfter = $c->toScale(DecimalCalculator::SCALE_UNIT, RoundingMode::HalfUp)->__toString();
            } else {
                $totalValue = $s0->multipliedBy($c0)->plus($q->multipliedBy($c));
                $avgCostAfter = $totalValue->dividedBy($s1, DecimalCalculator::SCALE_UNIT, RoundingMode::HalfUp)->__toString();
            }

            $stockAfter = $s1->__toString();
            $totalCost = $q->multipliedBy($c)->toScale(DecimalCalculator::SCALE_UNIT, RoundingMode::HalfUp)->__toString();

            $stock->physical_stock = $stockAfter;
            $stock->average_cost = $avgCostAfter;
            $stock->save();

            return StockMovement::query()->create([
                'branch_id' => $branchId,
                'product_id' => $product->id,
                'movement_type' => $movementType,
                'quantity' => $qty,
                'unit_cost' => $cost,
                'total_cost' => $totalCost,
                'stock_before' => $stockBefore,
                'stock_after' => $stockAfter,
                'avg_cost_before' => $avgCostBefore,
                'avg_cost_after' => $avgCostAfter,
                'movement_date' => $effectiveMovementDate,
                'document_date' => $effectiveDocumentDate->toDateString(),
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'user_id' => $actor?->id,
                'notes' => $this->nullableTrim($notes),
            ]);
        });
    }

    private function recordStandardOutbound(
        int $branchId,
        int $productId,
        StockMovementType $movementType,
        string $quantity,
        ?string $referenceType,
        ?int $referenceId,
        ?User $actor,
        ?CarbonInterface $movementDate,
        ?CarbonInterface $documentDate,
        ?string $notes,
    ): StockMovement {
        $product = Product::query()->findOrFail($productId);
        $qty = $this->normalizePositiveQuantity($product, $quantity);
        $effectiveMovementDate = $movementDate ?? now();
        $effectiveDocumentDate = $documentDate ?? $effectiveMovementDate;

        return DB::transaction(function () use (
            $branchId,
            $product,
            $movementType,
            $qty,
            $referenceType,
            $referenceId,
            $actor,
            $effectiveMovementDate,
            $effectiveDocumentDate,
            $notes,
        ): StockMovement {
            $this->assertPeriodOpen($branchId, $effectiveDocumentDate);

            $stock = $this->lockOrCreateBranchStock($branchId, $product);
            $stockBefore = $this->calculator->roundUnit($stock->physical_stock);
            $avgCostBefore = $this->calculator->roundUnit($stock->average_cost);
            $available = $this->calculator->subtract($stockBefore, $stock->reserved_stock, DecimalCalculator::SCALE_UNIT);

            if ($this->calculator->isLessThan($available, $qty)) {
                throw InventoryException::insufficientStock($product->sku, $available, $qty);
            }

            $stockAfter = $this->calculator->subtract($stockBefore, $qty, DecimalCalculator::SCALE_UNIT);
            $totalCost = $this->calculator->multiply($qty, $avgCostBefore, DecimalCalculator::SCALE_UNIT);

            $stock->physical_stock = $stockAfter;
            // Rule 2: Outbound sales/adjustments keep average_cost unchanged.
            $stock->save();

            return StockMovement::query()->create([
                'branch_id' => $branchId,
                'product_id' => $product->id,
                'movement_type' => $movementType,
                'quantity' => $qty,
                'unit_cost' => $avgCostBefore,
                'total_cost' => $totalCost,
                'stock_before' => $stockBefore,
                'stock_after' => $stockAfter,
                'avg_cost_before' => $avgCostBefore,
                'avg_cost_after' => $avgCostBefore,
                'movement_date' => $effectiveMovementDate,
                'document_date' => $effectiveDocumentDate->toDateString(),
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'user_id' => $actor?->id,
                'notes' => $this->nullableTrim($notes),
            ]);
        });
    }

    private function lockOrCreateBranchStock(int $branchId, Product $product): BranchStock
    {
        $existing = BranchStock::query()
            ->withoutBranchScope()
            ->where('branch_id', $branchId)
            ->where('product_id', $product->id)
            ->lockForUpdate()
            ->first();

        if ($existing instanceof BranchStock) {
            return $existing;
        }

        $now = now();

        DB::table('branch_stocks')->insertOrIgnore([
            'branch_id' => $branchId,
            'product_id' => $product->id,
            'physical_stock' => '0.0000',
            'reserved_stock' => '0.0000',
            'average_cost' => '0.0000',
            'min_stock' => $this->calculator->roundUnit($product->minimum_stock),
            'bin_location' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return BranchStock::query()
            ->withoutBranchScope()
            ->where('branch_id', $branchId)
            ->where('product_id', $product->id)
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function normalizePositiveQuantity(Product $product, string $rawQuantity): string
    {
        $decimal = $this->calculator->of($rawQuantity)->toScale(DecimalCalculator::SCALE_UNIT, RoundingMode::HalfUp);

        if ($decimal->isNegativeOrZero()) {
            throw InventoryException::nonPositiveQuantity();
        }

        if (! $product->is_fractional && ! $decimal->toScale(0, RoundingMode::Down)->isEqualTo($decimal)) {
            throw InventoryException::nonFractionalQuantity($product->sku, $decimal->__toString());
        }

        return $decimal->__toString();
    }

    private function normalizeNonNegativeCost(string $rawCost): string
    {
        $decimal = $this->calculator->of($rawCost)->toScale(DecimalCalculator::SCALE_UNIT, RoundingMode::HalfUp);

        if ($decimal->isNegative()) {
            throw InventoryException::negativeCost();
        }

        return $decimal->__toString();
    }

    private function nullableTrim(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
