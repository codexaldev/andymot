<?php

declare(strict_types=1);

namespace App\Services\Workshop;

use App\Enums\InvoiceStatus;
use App\Enums\ServiceOrderItemApprovalStatus;
use App\Enums\ServiceOrderItemType;
use App\Enums\ServiceOrderPayerType;
use App\Enums\ServiceOrderStatus;
use App\Enums\SunatUnitCode;
use App\Enums\TaxAffectation;
use App\Exceptions\InventoryException;
use App\Exceptions\ServiceOrderConflictException;
use App\Exceptions\ServiceOrderException;
use App\Models\BranchStock;
use App\Models\Employee;
use App\Models\Invoice;
use App\Models\MaintenanceKit;
use App\Models\Product;
use App\Models\Service;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderItem;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\CatalogPriceResolver;
use App\Services\InventoryService;
use App\Support\Math\DecimalCalculator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Manages service order lines (part_stock, labor, part_external, client_supplied),
 * atomic stock reservations, approval workflows, 1-click maintenance kits,
 * role discount caps, and warranty/insurance separation (CA-07-01..04 / R-INV-01..02 / R-RBAC-01).
 */
final readonly class ServiceOrderItemService
{
    public function __construct(
        private InventoryService $inventoryService,
        private CatalogPriceResolver $priceResolver,
        private DecimalCalculator $calculator,
        private AuditLogger $auditLogger,
    ) {}

    public function shouldReserveStock(
        ServiceOrder $order,
        ServiceOrderItemType $itemType,
        ServiceOrderItemApprovalStatus $approvalStatus,
    ): bool {
        if ($itemType !== ServiceOrderItemType::PartStock) {
            return false;
        }

        if ($approvalStatus !== ServiceOrderItemApprovalStatus::Approved) {
            return false;
        }

        if ($order->status === ServiceOrderStatus::Quote || $order->status->isTerminal()) {
            return false;
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function addItem(User $actor, ServiceOrder $serviceOrder, array $data): ServiceOrder
    {
        $expectedLockVersion = (int) $data['lock_version'];
        $itemType = ServiceOrderItemType::from((string) $data['item_type']);

        if ($itemType !== ServiceOrderItemType::ClientSupplied) {
            $this->assertDiscountWithinRoleCap($actor, $serviceOrder, $data);
        }

        return DB::transaction(function () use ($actor, $serviceOrder, $data, $expectedLockVersion, $itemType): ServiceOrder {
            $locked = $this->lockEditableOrder($serviceOrder, $expectedLockVersion);

            $approvalStatus = ServiceOrderItemApprovalStatus::from(
                (string) ($data['approval_status'] ?? ServiceOrderItemApprovalStatus::Approved->value),
            );

            $resolved = $this->resolveAndValidateItemPayload($actor, $locked, $itemType, $data);

            $nextSort = (int) ServiceOrderItem::query()
                ->withoutBranchScope()
                ->where('service_order_id', $locked->id)
                ->max('sort_order') + 1;

            $item = ServiceOrderItem::query()->create([
                'branch_id' => $locked->branch_id,
                'service_order_id' => $locked->id,
                'maintenance_kit_id' => isset($data['maintenance_kit_id']) && is_numeric($data['maintenance_kit_id'])
                    ? (int) $data['maintenance_kit_id']
                    : null,
                'item_type' => $itemType,
                'approval_status' => $approvalStatus,
                'product_id' => $resolved['product_id'],
                'service_id' => $resolved['service_id'],
                'employee_id' => $resolved['employee_id'],
                'stock_reservation_id' => null,
                'description' => $resolved['description'],
                'sunat_unit_code' => $resolved['sunat_unit_code'],
                'tax_affectation' => $resolved['tax_affectation'],
                'quantity' => $resolved['quantity'],
                'unit_price' => $resolved['unit_price'],
                'discount_percent' => $resolved['discount_percent'],
                'discount_amount' => $resolved['discount_amount'],
                'line_total' => $resolved['line_total'],
                'client_amount' => $resolved['client_amount'],
                'internal_cost' => $resolved['internal_cost'],
                'cost_price_snapshot' => $resolved['cost_price_snapshot'],
                'is_warranty_covered' => $resolved['is_warranty_covered'],
                'approved_by' => $approvalStatus === ServiceOrderItemApprovalStatus::Approved ? $actor->id : null,
                'approved_at' => $approvalStatus === ServiceOrderItemApprovalStatus::Approved ? now() : null,
                'notes' => $resolved['notes'],
                'sort_order' => $nextSort,
            ]);

            if ($this->shouldReserveStock($locked, $itemType, $approvalStatus) && $item->product_id !== null) {
                $this->reserveItemStock($actor, $locked, $item);
            }

            $locked->lock_version = $locked->lock_version + 1;
            $locked->save();

            $this->auditLogger->log(
                logName: 'service_orders',
                event: 'service_order_item_added',
                description: "Ítem '{$item->description}' agregado a la orden {$locked->order_code}.",
                subject: $locked,
                causer: $actor,
                properties: [
                    'order_code' => $locked->order_code,
                    'item_id' => $item->id,
                    'item_type' => $item->item_type->value,
                    'approval_status' => $item->approval_status->value,
                    'quantity' => $item->quantity,
                    'client_amount' => $item->client_amount,
                    'is_warranty_covered' => $item->is_warranty_covered,
                    'stock_reservation_id' => $item->stock_reservation_id,
                ],
                branchId: $locked->branch_id,
            );

            return $locked->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateItem(
        User $actor,
        ServiceOrder $serviceOrder,
        ServiceOrderItem $item,
        array $data,
    ): ServiceOrder {
        $expectedLockVersion = (int) $data['lock_version'];

        if ($item->item_type !== ServiceOrderItemType::ClientSupplied) {
            $this->assertDiscountWithinRoleCap($actor, $serviceOrder, $data, $item->description);
        }

        return DB::transaction(function () use ($actor, $serviceOrder, $item, $data, $expectedLockVersion): ServiceOrder {
            $locked = $this->lockEditableOrder($serviceOrder, $expectedLockVersion);

            $lockedItem = ServiceOrderItem::query()
                ->withoutBranchScope()
                ->whereKey($item->id)
                ->where('service_order_id', $locked->id)
                ->where('branch_id', $locked->branch_id)
                ->lockForUpdate()
                ->firstOrFail();

            $previousQty = $lockedItem->quantity;
            $previousReservationId = $lockedItem->stock_reservation_id;

            $resolved = $this->resolveAndValidateItemPayload($actor, $locked, $lockedItem->item_type, [
                ...$data,
                'product_id' => $lockedItem->product_id,
                'service_id' => $lockedItem->service_id,
            ]);

            $qtyChanged = $this->calculator->compare($previousQty, $resolved['quantity']) !== 0;

            if ($previousReservationId !== null && $qtyChanged) {
                $this->inventoryService->releaseReservation(
                    reservationId: $previousReservationId,
                    actor: $actor,
                    notes: "Reemplazo por ajuste de cantidad en orden {$locked->order_code}.",
                );
                $lockedItem->stock_reservation_id = null;
            }

            $lockedItem->fill([
                'employee_id' => $resolved['employee_id'],
                'description' => $resolved['description'],
                'sunat_unit_code' => $resolved['sunat_unit_code'],
                'tax_affectation' => $resolved['tax_affectation'],
                'quantity' => $resolved['quantity'],
                'unit_price' => $resolved['unit_price'],
                'discount_percent' => $resolved['discount_percent'],
                'discount_amount' => $resolved['discount_amount'],
                'line_total' => $resolved['line_total'],
                'client_amount' => $resolved['client_amount'],
                'internal_cost' => $resolved['internal_cost'],
                'cost_price_snapshot' => $resolved['cost_price_snapshot'],
                'is_warranty_covered' => $resolved['is_warranty_covered'],
                'notes' => $resolved['notes'],
            ]);
            $lockedItem->save();

            if (
                $lockedItem->stock_reservation_id === null
                && $this->shouldReserveStock($locked, $lockedItem->item_type, $lockedItem->approval_status)
                && $lockedItem->product_id !== null
            ) {
                $this->reserveItemStock($actor, $locked, $lockedItem);
            }

            $locked->lock_version = $locked->lock_version + 1;
            $locked->save();

            $this->auditLogger->log(
                logName: 'service_orders',
                event: 'service_order_item_updated',
                description: "Ítem #{$lockedItem->id} actualizado en orden {$locked->order_code}.",
                subject: $locked,
                causer: $actor,
                properties: [
                    'order_code' => $locked->order_code,
                    'item_id' => $lockedItem->id,
                    'quantity' => $lockedItem->quantity,
                    'discount_percent' => $lockedItem->discount_percent,
                    'client_amount' => $lockedItem->client_amount,
                    'stock_reservation_id' => $lockedItem->stock_reservation_id,
                ],
                branchId: $locked->branch_id,
            );

            return $locked->refresh();
        });
    }

    public function setApprovalStatus(
        User $actor,
        ServiceOrder $serviceOrder,
        ServiceOrderItem $item,
        ServiceOrderItemApprovalStatus $nextApproval,
        int $expectedLockVersion,
    ): ServiceOrder {
        return DB::transaction(function () use ($actor, $serviceOrder, $item, $nextApproval, $expectedLockVersion): ServiceOrder {
            $locked = $this->lockEditableOrder($serviceOrder, $expectedLockVersion);

            $lockedItem = ServiceOrderItem::query()
                ->withoutBranchScope()
                ->whereKey($item->id)
                ->where('service_order_id', $locked->id)
                ->where('branch_id', $locked->branch_id)
                ->lockForUpdate()
                ->firstOrFail();

            $previousApproval = $lockedItem->approval_status;

            if ($previousApproval === $nextApproval) {
                return $locked;
            }

            $lockedItem->approval_status = $nextApproval;
            $lockedItem->approved_by = $nextApproval === ServiceOrderItemApprovalStatus::Approved ? $actor->id : null;
            $lockedItem->approved_at = $nextApproval === ServiceOrderItemApprovalStatus::Approved ? now() : null;

            if ($nextApproval !== ServiceOrderItemApprovalStatus::Approved && $lockedItem->stock_reservation_id !== null) {
                $this->inventoryService->releaseReservation(
                    reservationId: $lockedItem->stock_reservation_id,
                    actor: $actor,
                    notes: "Ítem {$nextApproval->value} en orden {$locked->order_code}.",
                );
                $lockedItem->stock_reservation_id = null;
            }

            $lockedItem->save();

            if (
                $nextApproval === ServiceOrderItemApprovalStatus::Approved
                && $lockedItem->stock_reservation_id === null
                && $this->shouldReserveStock($locked, $lockedItem->item_type, $nextApproval)
                && $lockedItem->product_id !== null
            ) {
                $this->reserveItemStock($actor, $locked, $lockedItem);
            }

            $locked->lock_version = $locked->lock_version + 1;
            $locked->save();

            $this->auditLogger->log(
                logName: 'service_orders',
                event: 'service_order_item_approval_changed',
                description: "Ítem '{$lockedItem->description}' en {$locked->order_code}: {$previousApproval->value} -> {$nextApproval->value}.",
                subject: $locked,
                causer: $actor,
                properties: [
                    'order_code' => $locked->order_code,
                    'item_id' => $lockedItem->id,
                    'from_approval' => $previousApproval->value,
                    'to_approval' => $nextApproval->value,
                    'stock_reservation_id' => $lockedItem->stock_reservation_id,
                ],
                branchId: $locked->branch_id,
            );

            return $locked->refresh();
        });
    }

    public function removeItem(
        User $actor,
        ServiceOrder $serviceOrder,
        ServiceOrderItem $item,
        int $expectedLockVersion,
    ): ServiceOrder {
        return DB::transaction(function () use ($actor, $serviceOrder, $item, $expectedLockVersion): ServiceOrder {
            $locked = $this->lockEditableOrder($serviceOrder, $expectedLockVersion);

            $lockedItem = ServiceOrderItem::query()
                ->withoutBranchScope()
                ->whereKey($item->id)
                ->where('service_order_id', $locked->id)
                ->where('branch_id', $locked->branch_id)
                ->lockForUpdate()
                ->firstOrFail();

            $releasedReservationId = $lockedItem->stock_reservation_id;
            if ($releasedReservationId !== null) {
                $this->inventoryService->releaseReservation(
                    reservationId: $releasedReservationId,
                    actor: $actor,
                    notes: "Ítem eliminado de la orden {$locked->order_code}.",
                );
                $lockedItem->stock_reservation_id = null;
                $lockedItem->save();
            }

            $removedDescription = $lockedItem->description;
            $removedId = $lockedItem->id;
            $lockedItem->delete();

            $locked->lock_version = $locked->lock_version + 1;
            $locked->save();

            $this->auditLogger->log(
                logName: 'service_orders',
                event: 'service_order_item_removed',
                description: "Ítem '{$removedDescription}' eliminado de la orden {$locked->order_code}.",
                subject: $locked,
                causer: $actor,
                properties: [
                    'order_code' => $locked->order_code,
                    'item_id' => $removedId,
                    'released_reservation_id' => $releasedReservationId,
                ],
                branchId: $locked->branch_id,
            );

            return $locked->refresh();
        });
    }

    /**
     * Loads a shared MaintenanceKit into an order/quote in 1 click, resolving effective branch prices
     * and reserving approved part_stock lines only if the order is active (CA-07-01).
     */
    public function applyMaintenanceKit(
        User $actor,
        ServiceOrder $serviceOrder,
        MaintenanceKit $kit,
        int $expectedLockVersion,
        ServiceOrderItemApprovalStatus $approvalStatus = ServiceOrderItemApprovalStatus::Approved,
        ?int $defaultMechanicId = null,
    ): ServiceOrder {
        if (! $kit->is_active) {
            throw ValidationException::withMessages([
                'maintenance_kit_id' => 'El kit de mantenimiento seleccionado está inactivo.',
            ]);
        }

        $kit->load(['items.product', 'items.service']);

        if ($kit->items->isEmpty()) {
            throw ValidationException::withMessages([
                'maintenance_kit_id' => 'El kit de mantenimiento seleccionado no contiene ítems.',
            ]);
        }

        return DB::transaction(function () use (
            $actor,
            $serviceOrder,
            $kit,
            $expectedLockVersion,
            $approvalStatus,
            $defaultMechanicId,
        ): ServiceOrder {
            $locked = $this->lockEditableOrder($serviceOrder, $expectedLockVersion);

            $mechanicId = $defaultMechanicId ?? $locked->lead_employee_id;
            if ($mechanicId !== null) {
                $this->assertValidBranchMechanic($locked->branch_id, $mechanicId);
            }

            $nextSort = (int) ServiceOrderItem::query()
                ->withoutBranchScope()
                ->where('service_order_id', $locked->id)
                ->max('sort_order');

            $addedCount = 0;

            foreach ($kit->items as $kitItem) {
                $nextSort++;

                $payload = [
                    'maintenance_kit_id' => $kit->id,
                    'product_id' => $kitItem->product_id,
                    'service_id' => $kitItem->service_id,
                    'employee_id' => $kitItem->item_type === ServiceOrderItemType::Labor ? $mechanicId : null,
                    'description' => $kitItem->description,
                    'quantity' => $kitItem->quantity,
                    'discount_percent' => '0.0000',
                    'is_warranty_covered' => $locked->payer_type !== ServiceOrderPayerType::Client,
                ];

                $resolved = $this->resolveAndValidateItemPayload($actor, $locked, $kitItem->item_type, $payload);

                $createdItem = ServiceOrderItem::query()->create([
                    'branch_id' => $locked->branch_id,
                    'service_order_id' => $locked->id,
                    'maintenance_kit_id' => $kit->id,
                    'item_type' => $kitItem->item_type,
                    'approval_status' => $approvalStatus,
                    'product_id' => $resolved['product_id'],
                    'service_id' => $resolved['service_id'],
                    'employee_id' => $resolved['employee_id'],
                    'stock_reservation_id' => null,
                    'description' => $resolved['description'],
                    'sunat_unit_code' => $resolved['sunat_unit_code'],
                    'tax_affectation' => $resolved['tax_affectation'],
                    'quantity' => $resolved['quantity'],
                    'unit_price' => $resolved['unit_price'],
                    'discount_percent' => $resolved['discount_percent'],
                    'discount_amount' => $resolved['discount_amount'],
                    'line_total' => $resolved['line_total'],
                    'client_amount' => $resolved['client_amount'],
                    'internal_cost' => $resolved['internal_cost'],
                    'cost_price_snapshot' => $resolved['cost_price_snapshot'],
                    'is_warranty_covered' => $resolved['is_warranty_covered'],
                    'approved_by' => $approvalStatus === ServiceOrderItemApprovalStatus::Approved ? $actor->id : null,
                    'approved_at' => $approvalStatus === ServiceOrderItemApprovalStatus::Approved ? now() : null,
                    'notes' => "Cargado desde kit {$kit->code}.",
                    'sort_order' => $nextSort,
                ]);

                if ($this->shouldReserveStock($locked, $kitItem->item_type, $approvalStatus) && $createdItem->product_id !== null) {
                    $this->reserveItemStock($actor, $locked, $createdItem);
                }

                $addedCount++;
            }

            $locked->lock_version = $locked->lock_version + 1;
            $locked->save();

            $this->auditLogger->log(
                logName: 'service_orders',
                event: 'maintenance_kit_applied',
                description: "Kit {$kit->code} ({$addedCount} ítems) cargado en orden {$locked->order_code}.",
                subject: $locked,
                causer: $actor,
                properties: [
                    'order_code' => $locked->order_code,
                    'maintenance_kit_id' => $kit->id,
                    'kit_code' => $kit->code,
                    'approval_status' => $approvalStatus->value,
                    'items_added' => $addedCount,
                ],
                branchId: $locked->branch_id,
            );

            return $locked->refresh();
        });
    }

    /**
     * Atomically reserves all approved part_stock items when a quote converts to received (CA-07-01).
     * Must be invoked inside an already-open DB transaction holding lockForUpdate() on $lockedOrder.
     */
    public function reserveApprovedPartsForActivatedOrder(User $actor, ServiceOrder $lockedOrder): void
    {
        $items = ServiceOrderItem::query()
            ->withoutBranchScope()
            ->where('service_order_id', $lockedOrder->id)
            ->where('item_type', ServiceOrderItemType::PartStock->value)
            ->where('approval_status', ServiceOrderItemApprovalStatus::Approved->value)
            ->whereNull('stock_reservation_id')
            ->lockForUpdate()
            ->get();

        foreach ($items as $item) {
            if ($item->product_id !== null) {
                $this->reserveItemStock($actor, $lockedOrder, $item);
            }
        }
    }

    /**
     * Atomically releases 100% of active stock reservations when an order is cancelled/withdrawn/rejected (CA-07-02).
     * Must be invoked inside an already-open DB transaction holding lockForUpdate() on $lockedOrder.
     */
    public function releaseAllActiveReservations(User $actor, ServiceOrder $lockedOrder, string $reason): int
    {
        $items = ServiceOrderItem::query()
            ->withoutBranchScope()
            ->where('service_order_id', $lockedOrder->id)
            ->whereNotNull('stock_reservation_id')
            ->lockForUpdate()
            ->get();

        $releasedCount = 0;

        foreach ($items as $item) {
            if ($item->stock_reservation_id === null) {
                continue;
            }

            $this->inventoryService->releaseReservation(
                reservationId: $item->stock_reservation_id,
                actor: $actor,
                notes: $reason,
            );

            $item->stock_reservation_id = null;
            $item->save();
            $releasedCount++;
        }

        return $releasedCount;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{
     *     product_id: ?int,
     *     service_id: ?int,
     *     employee_id: ?int,
     *     description: string,
     *     sunat_unit_code: SunatUnitCode,
     *     tax_affectation: TaxAffectation,
     *     quantity: string,
     *     unit_price: string,
     *     discount_percent: string,
     *     discount_amount: string,
     *     line_total: string,
     *     client_amount: string,
     *     internal_cost: string,
     *     cost_price_snapshot: ?string,
     *     is_warranty_covered: bool,
     *     notes: ?string
     * }
     */
    private function resolveAndValidateItemPayload(
        User $actor,
        ServiceOrder $order,
        ServiceOrderItemType $itemType,
        array $data,
    ): array {
        $rawQty = isset($data['quantity']) ? (string) $data['quantity'] : '1';
        $quantity = $this->calculator->roundUnit($rawQty);

        if (! $this->calculator->isPositive($quantity)) {
            throw ValidationException::withMessages([
                'quantity' => 'La cantidad debe ser mayor a cero.',
            ]);
        }

        $warrantyCovered = (bool) ($data['is_warranty_covered'] ?? false)
            || $order->payer_type !== ServiceOrderPayerType::Client;

        $productId = null;
        $serviceId = null;
        $employeeId = null;
        $description = $this->nullableTrim($data['description'] ?? null);
        $sunatUnitCode = SunatUnitCode::Niu;
        $taxAffectation = TaxAffectation::Taxed;
        $resolvedUnitPrice = '0.0000';
        $costSnapshot = null;
        $internalCost = '0.0000';

        if ($itemType === ServiceOrderItemType::PartStock) {
            $productId = isset($data['product_id']) && is_numeric($data['product_id']) ? (int) $data['product_id'] : 0;
            $product = Product::query()->where('is_active', true)->find($productId);

            if (! $product instanceof Product) {
                throw ValidationException::withMessages([
                    'product_id' => 'Debes seleccionar un repuesto activo del catálogo.',
                ]);
            }

            if (! $product->is_fractional && $this->calculator->compare($quantity, $this->calculator->round($quantity, 0)) !== 0) {
                throw ValidationException::withMessages([
                    'quantity' => "El repuesto {$product->sku} no admite cantidades fraccionables.",
                ]);
            }

            $description = $description ?? $product->name;
            $sunatUnitCode = $product->sunat_unit_code;
            $taxAffectation = $product->tax_affectation;

            $effectivePrice = $this->priceResolver->resolveProductPrice($product, $order->branch_id)['effective_price'];
            $resolvedUnitPrice = isset($data['unit_price']) && $data['unit_price'] !== ''
                ? $this->calculator->roundUnit((string) $data['unit_price'])
                : $effectivePrice;

            $branchStock = BranchStock::query()
                ->withoutBranchScope()
                ->where('branch_id', $order->branch_id)
                ->where('product_id', $product->id)
                ->first();

            $unitCost = $branchStock instanceof BranchStock && $this->calculator->isPositive($branchStock->average_cost)
                ? $this->calculator->roundUnit($branchStock->average_cost)
                : $this->calculator->roundUnit($product->cost_price);

            $costSnapshot = $unitCost;
            $internalCost = $this->calculator->multiply($quantity, $unitCost, DecimalCalculator::SCALE_UNIT);
        } elseif ($itemType === ServiceOrderItemType::Labor) {
            $sunatUnitCode = SunatUnitCode::Zz;

            if (isset($data['service_id']) && is_numeric($data['service_id']) && (int) $data['service_id'] > 0) {
                $service = Service::query()->where('is_active', true)->find((int) $data['service_id']);
                if (! $service instanceof Service) {
                    throw ValidationException::withMessages([
                        'service_id' => 'El servicio seleccionado no existe o está inactivo.',
                    ]);
                }

                $serviceId = $service->id;
                $description = $description ?? $service->name;
                $sunatUnitCode = $service->sunat_unit_code;
                $taxAffectation = $service->tax_affectation;
                $effectivePrice = $this->priceResolver->resolveServicePrice($service, $order->branch_id)['effective_price'];
                $resolvedUnitPrice = isset($data['unit_price']) && $data['unit_price'] !== ''
                    ? $this->calculator->roundUnit((string) $data['unit_price'])
                    : $effectivePrice;
            } else {
                if ($description === null) {
                    throw ValidationException::withMessages([
                        'description' => 'Debes ingresar la descripción de la mano de obra o seleccionar un servicio.',
                    ]);
                }
                $resolvedUnitPrice = $this->calculator->roundUnit((string) ($data['unit_price'] ?? '0'));
            }

            $employeeId = isset($data['employee_id']) && is_numeric($data['employee_id']) && (int) $data['employee_id'] > 0
                ? (int) $data['employee_id']
                : $order->lead_employee_id;

            if ($employeeId !== null) {
                $this->assertValidBranchMechanic($order->branch_id, $employeeId);
            }

            if (isset($data['internal_cost_unit']) && $data['internal_cost_unit'] !== '') {
                $unitInternal = $this->calculator->roundUnit((string) $data['internal_cost_unit']);
                if (! $this->calculator->isNegative($unitInternal)) {
                    $costSnapshot = $unitInternal;
                    $internalCost = $this->calculator->multiply($quantity, $unitInternal, DecimalCalculator::SCALE_UNIT);
                }
            }
        } elseif ($itemType === ServiceOrderItemType::PartExternal) {
            if ($description === null) {
                throw ValidationException::withMessages([
                    'description' => 'Debes ingresar la descripción del repuesto externo.',
                ]);
            }

            $resolvedUnitPrice = $this->calculator->roundUnit((string) ($data['unit_price'] ?? '0'));
            $sunatUnitCode = isset($data['sunat_unit_code']) && is_string($data['sunat_unit_code'])
                ? SunatUnitCode::from($data['sunat_unit_code'])
                : SunatUnitCode::Niu;
            $taxAffectation = isset($data['tax_affectation']) && is_string($data['tax_affectation'])
                ? TaxAffectation::from($data['tax_affectation'])
                : TaxAffectation::Taxed;

            $externalCostUnit = isset($data['internal_cost_unit']) && $data['internal_cost_unit'] !== ''
                ? $this->calculator->roundUnit((string) $data['internal_cost_unit'])
                : '0.0000';

            if ($this->calculator->isNegative($externalCostUnit)) {
                throw ValidationException::withMessages([
                    'internal_cost_unit' => 'El costo interno unitario no puede ser negativo.',
                ]);
            }

            $costSnapshot = $externalCostUnit;
            $internalCost = $this->calculator->multiply($quantity, $externalCostUnit, DecimalCalculator::SCALE_UNIT);
        } else {
            // client_supplied: strictly 0.00 price/cost, zero stock impact, visible in technical history (CA-07-04).
            if ($description === null) {
                throw ValidationException::withMessages([
                    'description' => 'Debes detallar el repuesto suministrado por el cliente.',
                ]);
            }

            return [
                'product_id' => null,
                'service_id' => null,
                'employee_id' => null,
                'description' => $description,
                'sunat_unit_code' => SunatUnitCode::Niu,
                'tax_affectation' => TaxAffectation::Unaffected,
                'quantity' => $quantity,
                'unit_price' => '0.0000',
                'discount_percent' => '0.0000',
                'discount_amount' => '0.00',
                'line_total' => '0.00',
                'client_amount' => '0.00',
                'internal_cost' => '0.0000',
                'cost_price_snapshot' => null,
                'is_warranty_covered' => false,
                'notes' => $this->nullableTrim($data['notes'] ?? null),
            ];
        }

        if ($this->calculator->isNegative($resolvedUnitPrice)) {
            throw ValidationException::withMessages([
                'unit_price' => 'El precio unitario no puede ser negativo.',
            ]);
        }

        // Validate and audit role-based discount cap (R-RBAC-01 / CA-07-03).
        $discountPercent = $this->calculator->roundUnit((string) ($data['discount_percent'] ?? '0'));
        if ($this->calculator->isNegative($discountPercent) || $this->calculator->isGreaterThan($discountPercent, '100.0000')) {
            throw ValidationException::withMessages([
                'discount_percent' => 'El descuento porcentual debe estar entre 0% y 100%.',
            ]);
        }

        $maxAllowedDiscount = $actor->maxDiscountPercent();
        if ($this->calculator->isGreaterThan($discountPercent, $maxAllowedDiscount)) {
            $this->auditLogger->log(
                logName: 'service_orders',
                event: 'service_order_discount_rejected',
                description: "Descuento del {$discountPercent}% rechazado para {$actor->email} (tope {$maxAllowedDiscount}%) en orden {$order->order_code}.",
                subject: $order,
                causer: $actor,
                properties: [
                    'order_code' => $order->order_code,
                    'requested_discount_percent' => $discountPercent,
                    'max_allowed_discount_percent' => $maxAllowedDiscount,
                    'role' => $actor->primaryRole()?->value,
                    'item_description' => $description,
                ],
                branchId: $order->branch_id,
            );

            throw ValidationException::withMessages([
                'discount_percent' => sprintf(
                    'El descuento solicitado (%s%%) supera el tope máximo permitido para tu rol (%s%%).',
                    $this->calculator->roundTotal($discountPercent),
                    $this->calculator->roundTotal($maxAllowedDiscount),
                ),
            ]);
        }

        $grossTotal = $this->calculator->multiply($quantity, $resolvedUnitPrice, DecimalCalculator::SCALE_TOTAL);
        $discountAmount = $this->calculator->percentage($grossTotal, $discountPercent, DecimalCalculator::SCALE_TOTAL);
        $lineTotal = $this->calculator->subtract($grossTotal, $discountAmount, DecimalCalculator::SCALE_TOTAL);
        $clientAmount = $warrantyCovered ? '0.00' : $lineTotal;

        if ($this->calculator->isPositive($discountPercent)) {
            $this->auditLogger->log(
                logName: 'service_orders',
                event: 'service_order_discount_applied',
                description: "Descuento autorizado de {$discountPercent}% aplicado a '{$description}' en orden {$order->order_code}.",
                subject: $order,
                causer: $actor,
                properties: [
                    'order_code' => $order->order_code,
                    'discount_percent' => $discountPercent,
                    'discount_amount' => $discountAmount,
                    'max_allowed_discount_percent' => $maxAllowedDiscount,
                    'role' => $actor->primaryRole()?->value,
                ],
                branchId: $order->branch_id,
            );
        }

        return [
            'product_id' => $productId,
            'service_id' => $serviceId,
            'employee_id' => $employeeId,
            'description' => $description,
            'sunat_unit_code' => $sunatUnitCode,
            'tax_affectation' => $taxAffectation,
            'quantity' => $quantity,
            'unit_price' => $resolvedUnitPrice,
            'discount_percent' => $discountPercent,
            'discount_amount' => $discountAmount,
            'line_total' => $lineTotal,
            'client_amount' => $clientAmount,
            'internal_cost' => $internalCost,
            'cost_price_snapshot' => $costSnapshot,
            'is_warranty_covered' => $warrantyCovered,
            'notes' => $this->nullableTrim($data['notes'] ?? null),
        ];
    }

    private function reserveItemStock(User $actor, ServiceOrder $order, ServiceOrderItem $item): void
    {
        if ($item->product_id === null) {
            return;
        }

        try {
            $reservation = $this->inventoryService->reserve(
                branchId: $order->branch_id,
                productId: $item->product_id,
                quantity: $item->quantity,
                referenceType: 'service_order_item',
                referenceId: $item->id,
                actor: $actor,
                idempotencyKey: sprintf('so:%d:item:%d:%s', $order->id, $item->id, Str::uuid()->toString()),
                notes: "Reserva automática orden {$order->order_code} ({$item->description}).",
            );
        } catch (InventoryException $exception) {
            throw ValidationException::withMessages([
                'quantity' => $exception->getMessage(),
            ]);
        }

        $item->stock_reservation_id = $reservation->id;
        $item->save();
    }

    private function lockEditableOrder(ServiceOrder $serviceOrder, int $expectedLockVersion): ServiceOrder
    {
        $locked = ServiceOrder::query()
            ->withoutBranchScope()
            ->whereKey($serviceOrder->id)
            ->lockForUpdate()
            ->firstOrFail();

        $locked->assertSameBranch($serviceOrder->branch_id);

        if ($locked->lock_version !== $expectedLockVersion) {
            throw ServiceOrderConflictException::staleVersion($expectedLockVersion, $locked->lock_version);
        }

        if ($locked->status->isTerminal()) {
            throw ValidationException::withMessages([
                'status' => ServiceOrderException::terminalOrderCannotBeEdited($locked->status)->getMessage(),
            ]);
        }

        $hasActiveInvoice = Invoice::query()
            ->withoutBranchScope()
            ->where('service_order_id', $locked->id)
            ->where('status', '!=', InvoiceStatus::Cancelled->value)
            ->exists();

        if ($hasActiveInvoice) {
            throw ValidationException::withMessages([
                'status' => 'Esta orden ya cuenta con un comprobante emitido activo y no admite modificación de ítems.',
            ]);
        }

        return $locked;
    }

    /**
     * Validates role discount cap outside the mutating transaction so rejected attempts are durably audited (CA-07-03).
     *
     * @param  array<string, mixed>  $data
     */
    private function assertDiscountWithinRoleCap(
        User $actor,
        ServiceOrder $order,
        array $data,
        ?string $fallbackDescription = null,
    ): void {
        $discountPercent = $this->calculator->roundUnit((string) ($data['discount_percent'] ?? '0'));

        if ($this->calculator->isNegative($discountPercent) || $this->calculator->isGreaterThan($discountPercent, '100.0000')) {
            throw ValidationException::withMessages([
                'discount_percent' => 'El descuento porcentual debe estar entre 0% y 100%.',
            ]);
        }

        $maxAllowedDiscount = $actor->maxDiscountPercent();
        if (! $this->calculator->isGreaterThan($discountPercent, $maxAllowedDiscount)) {
            return;
        }

        $itemDescription = $this->nullableTrim($data['description'] ?? null) ?? $fallbackDescription ?? 'Ítem de orden';

        $this->auditLogger->log(
            logName: 'service_orders',
            event: 'service_order_discount_rejected',
            description: "Descuento del {$discountPercent}% rechazado para {$actor->email} (tope {$maxAllowedDiscount}%) en orden {$order->order_code}.",
            subject: $order,
            causer: $actor,
            properties: [
                'order_code' => $order->order_code,
                'requested_discount_percent' => $discountPercent,
                'max_allowed_discount_percent' => $maxAllowedDiscount,
                'role' => $actor->primaryRole()?->value,
                'item_description' => $itemDescription,
            ],
            branchId: $order->branch_id,
        );

        throw ValidationException::withMessages([
            'discount_percent' => sprintf(
                'El descuento solicitado (%s%%) supera el tope máximo permitido para tu rol (%s%%).',
                $this->calculator->roundTotal($discountPercent),
                $this->calculator->roundTotal($maxAllowedDiscount),
            ),
        ]);
    }

    private function assertValidBranchMechanic(int $branchId, int $employeeId): void
    {
        $exists = Employee::query()
            ->withoutBranchScope()
            ->whereKey($employeeId)
            ->where('branch_id', $branchId)
            ->where('is_active', true)
            ->exists();

        if (! $exists) {
            throw ValidationException::withMessages([
                'employee_id' => ServiceOrderException::crossBranchMechanic()->getMessage(),
            ]);
        }
    }

    private function nullableTrim(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
