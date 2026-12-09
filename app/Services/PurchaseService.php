<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\CurrencyCode;
use App\Enums\PaymentCondition;
use App\Enums\PurchaseDocumentType;
use App\Enums\TaxAffectation;
use App\Models\CompanySetting;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PurchaseReturn;
use App\Models\StockMovement;
use App\Models\TaxRate;
use App\Models\User;
use App\Support\Branch\BranchContext;
use App\Support\Math\DecimalCalculator;
use Carbon\CarbonInterface;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class PurchaseService
{
    public function __construct(
        private BranchContext $branchContext,
        private DecimalCalculator $calculator,
        private InventoryService $inventoryService,
        private AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Purchase>
     */
    public function paginate(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = Purchase::query()
            ->with(['branch', 'supplier', 'user', 'items.product'])
            ->orderByDesc('issued_at')
            ->orderByDesc('id');

        $supplierId = $filters['supplier_id'] ?? null;
        if (is_numeric($supplierId) && (int) $supplierId > 0) {
            $query->where('supplier_id', (int) $supplierId);
        }

        $documentType = $filters['document_type'] ?? null;
        if (is_string($documentType) && in_array($documentType, PurchaseDocumentType::values(), true)) {
            $query->where('document_type', $documentType);
        }

        $paymentCondition = $filters['payment_condition'] ?? null;
        if (is_string($paymentCondition) && in_array($paymentCondition, PaymentCondition::values(), true)) {
            $query->where('payment_condition', $paymentCondition);
        }

        $dateFrom = $filters['date_from'] ?? null;
        if (is_string($dateFrom) && trim($dateFrom) !== '') {
            $query->whereDate('issued_at', '>=', trim($dateFrom));
        }

        $dateTo = $filters['date_to'] ?? null;
        if (is_string($dateTo) && trim($dateTo) !== '') {
            $query->whereDate('issued_at', '<=', trim($dateTo));
        }

        $search = $filters['search'] ?? null;
        if (is_string($search) && trim($search) !== '') {
            $term = '%'.trim($search).'%';
            $query->where(static function ($searchQuery) use ($term): void {
                $searchQuery->where('document_series', 'like', $term)
                    ->orWhere('document_number', 'like', $term)
                    ->orWhereHas('supplier', static function ($supplierQuery) use ($term): void {
                        $supplierQuery->where('business_name', 'like', $term)
                            ->orWhere('ruc', 'like', $term);
                    });
            });
        }

        return $query->paginate($perPage)->withQueryString();
    }

    /**
     * Registers a supplier purchase atomically, converts USD -> PEN via exchange_rate,
     * respects NRUS tax-credit blocking (R-TAX-01 / R-TAX-02), and feeds Kardex + CPP.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(User $actor, array $data, ?int $explicitBranchId = null): Purchase
    {
        $branchId = $explicitBranchId ?? $this->branchContext->requireBranchId();
        $documentType = PurchaseDocumentType::from((string) $data['document_type']);
        $currency = CurrencyCode::from((string) ($data['currency_code'] ?? CurrencyCode::Pen->value));
        $paymentCondition = PaymentCondition::from((string) ($data['payment_condition'] ?? PaymentCondition::Cash->value));
        $issuedAt = Carbon::parse((string) $data['issued_at'])->startOfDay();
        $receivedAt = isset($data['received_at']) && is_string($data['received_at']) && trim($data['received_at']) !== ''
            ? Carbon::parse($data['received_at'])
            : now();
        $dueDate = $paymentCondition === PaymentCondition::Credit && isset($data['due_date']) && is_string($data['due_date']) && trim($data['due_date']) !== ''
            ? Carbon::parse($data['due_date'])->toDateString()
            : null;

        $exchangeRate = $currency === CurrencyCode::Pen
            ? '1.0000'
            : $this->calculator->roundUnit((string) ($data['exchange_rate'] ?? '0'));

        if (! $this->calculator->isPositive($exchangeRate)) {
            throw ValidationException::withMessages([
                'exchange_rate' => 'El tipo de cambio debe ser mayor a cero para compras en moneda extranjera.',
            ]);
        }

        $company = CompanySetting::query()->first();
        $regimeDiscriminatesIgv = ! $company instanceof CompanySetting || $company->tax_regime->discriminatesIgv();
        $requestedTaxCredit = (bool) ($data['is_tax_credit_eligible'] ?? false);

        // Under NRUS or non-Factura receipts, IGV tax credit is strictly disallowed (R-TAX-01 / R-TAX-02).
        $isTaxCreditEligible = $requestedTaxCredit && $regimeDiscriminatesIgv && $documentType->supportsTaxCredit();

        $igvRate = TaxRate::query()->where('code', 'IGV')->where('is_active', true)->value('rate');
        $igvPercent = is_scalar($igvRate) ? (string) $igvRate : '18.0000';

        /** @var list<array<string, mixed>> $rawItems */
        $rawItems = is_array($data['items'] ?? null) ? array_values($data['items']) : [];
        if ($rawItems === []) {
            throw ValidationException::withMessages([
                'items' => 'Debes agregar al menos un repuesto a la compra.',
            ]);
        }

        // Sort deterministically by product_id to prevent row-lock deadlocks across concurrent purchases.
        usort($rawItems, static fn (array $a, array $b): int => ((int) ($a['product_id'] ?? 0)) <=> ((int) ($b['product_id'] ?? 0)));

        return DB::transaction(function () use (
            $actor,
            $branchId,
            $data,
            $documentType,
            $currency,
            $exchangeRate,
            $issuedAt,
            $receivedAt,
            $paymentCondition,
            $dueDate,
            $isTaxCreditEligible,
            $igvPercent,
            $rawItems,
        ): Purchase {
            $this->inventoryService->assertPeriodOpen($branchId, $issuedAt);

            $preparedItems = [];
            $subtotalParts = [];
            $taxParts = [];
            $totalParts = [];

            foreach ($rawItems as $rawItem) {
                $productId = (int) $rawItem['product_id'];
                $product = Product::query()->findOrFail($productId);
                $qty = $this->calculator->roundUnit((string) $rawItem['quantity']);
                $unitCost = $this->calculator->roundUnit((string) $rawItem['unit_cost']);
                $taxAffectation = isset($rawItem['tax_affectation']) && is_string($rawItem['tax_affectation'])
                    ? TaxAffectation::from($rawItem['tax_affectation'])
                    : $product->tax_affectation;

                $unitCostPen = $currency === CurrencyCode::Pen
                    ? $unitCost
                    : $this->calculator->multiply($unitCost, $exchangeRate, DecimalCalculator::SCALE_UNIT);

                $lineSubtotal = $this->calculator->multiply($qty, $unitCost, DecimalCalculator::SCALE_TOTAL);
                $lineTax = ($isTaxCreditEligible && $taxAffectation === TaxAffectation::Taxed)
                    ? $this->calculator->percentage($lineSubtotal, $igvPercent, DecimalCalculator::SCALE_TOTAL)
                    : '0.00';
                $lineTotal = $this->calculator->add($lineSubtotal, $lineTax, DecimalCalculator::SCALE_TOTAL);

                $subtotalParts[] = $lineSubtotal;
                $taxParts[] = $lineTax;
                $totalParts[] = $lineTotal;

                $preparedItems[] = [
                    'product_id' => $productId,
                    'quantity' => $qty,
                    'unit_cost' => $unitCost,
                    'unit_cost_pen' => $unitCostPen,
                    'tax_affectation' => $taxAffectation,
                    'line_subtotal' => $lineSubtotal,
                    'line_tax' => $lineTax,
                    'line_total' => $lineTotal,
                ];
            }

            $subtotal = $this->calculator->sum($subtotalParts, DecimalCalculator::SCALE_TOTAL);
            $taxAmount = $this->calculator->sum($taxParts, DecimalCalculator::SCALE_TOTAL);
            $total = $this->calculator->sum($totalParts, DecimalCalculator::SCALE_TOTAL);
            $totalPen = $currency === CurrencyCode::Pen
                ? $total
                : $this->calculator->multiply($total, $exchangeRate, DecimalCalculator::SCALE_TOTAL);

            $purchase = Purchase::query()->create([
                'branch_id' => $branchId,
                'supplier_id' => (int) $data['supplier_id'],
                'document_type' => $documentType,
                'document_series' => strtoupper(trim((string) $data['document_series'])),
                'document_number' => strtoupper(trim((string) $data['document_number'])),
                'currency_code' => $currency,
                'exchange_rate' => $exchangeRate,
                'issued_at' => $issuedAt->toDateString(),
                'received_at' => $receivedAt,
                'payment_condition' => $paymentCondition,
                'due_date' => $dueDate,
                'is_tax_credit_eligible' => $isTaxCreditEligible,
                'subtotal' => $subtotal,
                'tax_amount' => $taxAmount,
                'total' => $total,
                'total_pen' => $totalPen,
                'status' => 'posted',
                'user_id' => $actor->id,
                'notes' => isset($data['notes']) && is_string($data['notes']) && trim($data['notes']) !== ''
                    ? trim($data['notes'])
                    : null,
            ]);

            foreach ($preparedItems as $itemData) {
                $item = PurchaseItem::query()->create([
                    'branch_id' => $branchId,
                    'purchase_id' => $purchase->id,
                    'product_id' => $itemData['product_id'],
                    'quantity' => $itemData['quantity'],
                    'unit_cost' => $itemData['unit_cost'],
                    'unit_cost_pen' => $itemData['unit_cost_pen'],
                    'tax_affectation' => $itemData['tax_affectation'],
                    'line_subtotal' => $itemData['line_subtotal'],
                    'line_tax' => $itemData['line_tax'],
                    'line_total' => $itemData['line_total'],
                ]);

                // Automatically enter purchased stock into Kardex and recalculate branch CPP (R-INV-04 Rule 1).
                $this->inventoryService->purchaseIn(
                    branchId: $branchId,
                    productId: $item->product_id,
                    quantity: $item->quantity,
                    unitCostPen: $item->unit_cost_pen,
                    referenceType: Purchase::class,
                    referenceId: $purchase->id,
                    actor: $actor,
                    movementDate: $receivedAt,
                    documentDate: $issuedAt,
                    notes: "Compra {$purchase->fullDocumentNumber()} ({$purchase->currency_code->value})",
                );
            }

            $this->auditLogger->log(
                logName: 'purchases',
                event: 'purchase_posted',
                description: "Compra {$purchase->fullDocumentNumber()} registrada con ingreso automático a Kardex.",
                subject: $purchase,
                causer: $actor,
                properties: [
                    'purchase_id' => $purchase->id,
                    'supplier_id' => $purchase->supplier_id,
                    'document' => $purchase->fullDocumentNumber(),
                    'currency_code' => $purchase->currency_code->value,
                    'exchange_rate' => $purchase->exchange_rate,
                    'total' => $purchase->total,
                    'total_pen' => $purchase->total_pen,
                    'is_tax_credit_eligible' => $purchase->is_tax_credit_eligible,
                    'items_count' => count($preparedItems),
                ],
                branchId: $branchId,
            );

            return $purchase->load(['branch', 'supplier', 'user', 'items.product']);
        });
    }

    /**
     * Records a supplier return against a posted purchase item at its original PEN unit cost (R-INV-04 Rule 4)
     * and persists PurchaseReturn to automatically adjust derived AP balance.
     */
    public function returnPurchaseItem(
        User $actor,
        Purchase $purchase,
        int $purchaseItemId,
        string $quantity,
        string $reason,
        ?CarbonInterface $returnDate = null,
    ): StockMovement {
        $branchId = $this->branchContext->isGlobal()
            ? $purchase->branch_id
            : $this->branchContext->requireBranchId();

        if ($purchase->branch_id !== $branchId) {
            abort(403, 'No puedes registrar devoluciones sobre compras de otra sucursal.');
        }

        $effectiveDate = $returnDate ?? now();
        $cleanReason = trim($reason);

        return DB::transaction(function () use ($actor, $purchase, $branchId, $purchaseItemId, $quantity, $cleanReason, $effectiveDate): StockMovement {
            $lockedPurchase = Purchase::query()
                ->withoutBranchScope()
                ->whereKey($purchase->id)
                ->lockForUpdate()
                ->firstOrFail();

            $item = PurchaseItem::query()
                ->withoutBranchScope()
                ->where('purchase_id', $lockedPurchase->id)
                ->where('branch_id', $branchId)
                ->whereKey($purchaseItemId)
                ->lockForUpdate()
                ->firstOrFail();

            $normalizedQty = $this->calculator->roundUnit($quantity);

            $rawAlreadyReturned = PurchaseReturn::query()
                ->withoutBranchScope()
                ->where('purchase_item_id', $item->id)
                ->sum('quantity');

            $alreadyReturned = $this->calculator->roundUnit((string) $rawAlreadyReturned);
            $remainingReturnable = $this->calculator->subtract($item->quantity, $alreadyReturned, DecimalCalculator::SCALE_UNIT);

            if ($this->calculator->isGreaterThan($normalizedQty, $remainingReturnable)) {
                throw ValidationException::withMessages([
                    'quantity' => "La cantidad a devolver ({$normalizedQty}) excede la cantidad disponible para devolución ({$remainingReturnable}).",
                ]);
            }

            $movement = $this->inventoryService->supplierReturnOut(
                branchId: $branchId,
                productId: $item->product_id,
                quantity: $normalizedQty,
                originalPurchaseCost: $item->unit_cost_pen,
                actor: $actor,
                referenceType: Purchase::class,
                referenceId: $lockedPurchase->id,
                movementDate: $effectiveDate,
                documentDate: $effectiveDate,
                notes: "Devolución a proveedor ({$lockedPurchase->fullDocumentNumber()}): {$cleanReason}",
            );

            $lineTotalPen = $lockedPurchase->currency_code === CurrencyCode::Pen
                ? $this->calculator->roundTotal($item->line_total)
                : $this->calculator->multiply($item->line_total, $lockedPurchase->exchange_rate, DecimalCalculator::SCALE_TOTAL);

            $rawAlreadyReturnedPen = PurchaseReturn::query()
                ->withoutBranchScope()
                ->where('purchase_item_id', $item->id)
                ->sum('return_total_pen');
            $alreadyReturnedPen = $this->calculator->roundTotal((string) $rawAlreadyReturnedPen);
            $remainingReturnablePen = $this->calculator->subtract($lineTotalPen, $alreadyReturnedPen, DecimalCalculator::SCALE_TOTAL);

            if ($this->calculator->compare($normalizedQty, $remainingReturnable) === 0) {
                $returnTotalPen = $this->calculator->isNegative($remainingReturnablePen) ? '0.00' : $remainingReturnablePen;
            } else {
                $unitGrossPen = $this->calculator->divide($lineTotalPen, $item->quantity, DecimalCalculator::SCALE_UNIT);
                $computedReturnPen = $this->calculator->multiply($normalizedQty, $unitGrossPen, DecimalCalculator::SCALE_TOTAL);
                $returnTotalPen = $this->calculator->isGreaterThan($computedReturnPen, $remainingReturnablePen)
                    ? $remainingReturnablePen
                    : $computedReturnPen;
            }

            PurchaseReturn::query()->create([
                'branch_id' => $branchId,
                'purchase_id' => $lockedPurchase->id,
                'purchase_item_id' => $item->id,
                'product_id' => $item->product_id,
                'stock_movement_id' => $movement->id,
                'quantity' => $normalizedQty,
                'unit_cost_pen' => $item->unit_cost_pen,
                'return_total_pen' => $returnTotalPen,
                'reason' => $cleanReason,
                'returned_by' => $actor->id,
                'returned_at' => $effectiveDate,
            ]);

            return $movement;
        });
    }

    /**
     * Returns historical supplier purchase unit prices for a product within the active branch.
     *
     * @return Collection<int, PurchaseItem>
     */
    public function priceHistoryForProduct(?int $branchId, int $productId, int $limit = 20): Collection
    {
        return PurchaseItem::query()
            ->withoutBranchScope()
            ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
            ->where('product_id', $productId)
            ->with(['purchase.supplier', 'branch'])
            ->orderByDesc('id')
            ->limit(max(1, min(50, $limit)))
            ->get();
    }
}
