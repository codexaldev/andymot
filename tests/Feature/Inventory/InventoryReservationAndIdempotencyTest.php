<?php

declare(strict_types=1);

use App\Enums\StockMovementType;
use App\Enums\StockReservationStatus;
use App\Exceptions\InventoryException;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Product;
use App\Models\StockMovement;
use App\Services\InventoryService;
use Database\Seeders\BranchSeeder;
use Database\Seeders\CatalogAndSeriesSeeder;
use Database\Seeders\CompanySettingSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function (): void {
    $this->seed(CompanySettingSeeder::class);
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BranchSeeder::class);
    $this->seed(CatalogAndSeriesSeeder::class);
});

test('CA-05-02: calling releaseReservation or commitReservationOut twice is strictly idempotent without duplicating movements or altering stock', function (): void {
    $branch = Branch::query()->where('code', 'SUC-01')->firstOrFail();
    $product = Product::query()->where('sku', 'BAJ-BUJ-DTSI1')->firstOrFail();
    $service = app(InventoryService::class);

    $service->directIn($branch->id, $product->id, '10.0000', '9.2000');

    // 1. Reserve with idempotency_key twice -> returns same reservation without doubling reserved_stock
    $resA1 = $service->reserve($branch->id, $product->id, '3.0000', 'service_order_item', 101, idempotencyKey: 'item-101');
    $resA2 = $service->reserve($branch->id, $product->id, '3.0000', 'service_order_item', 101, idempotencyKey: 'item-101');

    expect($resA1->id)->toBe($resA2->id);

    $stock = BranchStock::query()->withoutBranchScope()->where('branch_id', $branch->id)->where('product_id', $product->id)->firstOrFail();
    expect($stock->reserved_stock)->toBe('3.0000')
        ->and($stock->available_stock)->toBe('7.0000');

    // 2. Call releaseReservation TWICE -> stock released only once
    $released1 = $service->releaseReservation($resA1->id);
    $released2 = $service->releaseReservation($resA1->id);

    $stock->refresh();
    expect($released1->status)->toBe(StockReservationStatus::Released)
        ->and($released2->status)->toBe(StockReservationStatus::Released)
        ->and($stock->physical_stock)->toBe('10.0000')
        ->and($stock->reserved_stock)->toBe('0.0000')
        ->and($stock->available_stock)->toBe('10.0000');

    // Cannot commit a released reservation
    expect(static fn () => $service->commitReservationOut($resA1->id, 'service_order', 501))
        ->toThrow(InventoryException::class);

    // 3. Create new reservation and call commitReservationOut TWICE -> strictly 1 Kardex movement & 1 deduction
    $resB = $service->reserve($branch->id, $product->id, '4.0000', 'service_order_item', 102);

    $movement1 = $service->commitReservationOut($resB->id, 'service_order', 502);
    $movement2 = $service->commitReservationOut($resB->id, 'service_order', 502);

    $stock->refresh();
    expect($movement1->id)->toBe($movement2->id)
        ->and($movement1->movement_type)->toBe(StockMovementType::ReservationCommitOut)
        ->and($stock->physical_stock)->toBe('6.0000')
        ->and($stock->reserved_stock)->toBe('0.0000')
        ->and($stock->available_stock)->toBe('6.0000')
        ->and($stock->average_cost)->toBe('9.2000')
        ->and(StockMovement::query()
            ->withoutBranchScope()
            ->where('stock_reservation_id', $resB->id)
            ->count())->toBe(1);

    // Cannot release an already committed reservation
    expect(static fn () => $service->releaseReservation($resB->id))
        ->toThrow(InventoryException::class);
});

test('R-INV-03: Kardex movements are immutable and fractional quantities respect product.is_fractional', function (): void {
    $branch = Branch::query()->where('code', 'SUC-01')->firstOrFail();
    $integerProduct = Product::query()->where('sku', 'BAJ-EMB-TOR4T')->firstOrFail(); // NIU, is_fractional = false
    $fractionalProduct = Product::query()->where('sku', 'BAJ-ACE-20W50')->firstOrFail(); // LTR, is_fractional = true
    $service = app(InventoryService::class);

    // Reject fractional quantity on integer NIU product
    expect(static fn () => $service->directIn($branch->id, $integerProduct->id, '1.5000', '50.0000'))
        ->toThrow(InventoryException::class);

    // Allow fractional quantity on LTR product
    $movement = $service->directIn($branch->id, $fractionalProduct->id, '2.7500', '18.5000');
    expect($movement->quantity)->toBe('2.7500');

    // Kardex row cannot be updated or deleted
    expect(static fn () => $movement->update(['notes' => 'alterado']))
        ->toThrow(InventoryException::class);

    expect(static fn () => $movement->delete())
        ->toThrow(InventoryException::class);
});
