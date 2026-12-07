<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Exceptions\InventoryException;
use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Product;
use App\Models\User;
use App\Services\InventoryService;
use App\Support\Math\DecimalCalculator;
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

test('CA-05-03: verifies all 5 weighted-average CPP rules (R-INV-04) with 4-decimal HALF_UP precision, customer return value invariant, and supplier return without division by zero', function (): void {
    $branch = Branch::query()->where('code', 'SUC-01')->firstOrFail();
    $productA = Product::query()->where('sku', 'BAJ-ACE-20W50')->firstOrFail();
    $productB = Product::query()->where('sku', 'BAJ-EMB-TOR4T')->firstOrFail();
    $productC = Product::query()->where('sku', 'BAJ-CAB-ACE01')->firstOrFail();
    $service = app(InventoryService::class);
    $calc = app(DecimalCalculator::class);

    // RULE 1: Purchases recalculate CPP at 4 decimals HALF_UP
    // 10 @ 20.0000 + 5 @ 25.0000 = 325 / 15 = 21.666666... -> 21.6667
    $service->purchaseIn($branch->id, $productA->id, '10.0000', '20.0000', 'purchase', 1);
    $mPurchase2 = $service->purchaseIn($branch->id, $productA->id, '5.0000', '25.0000', 'purchase', 2);

    expect($mPurchase2->stock_before)->toBe('10.0000')
        ->and($mPurchase2->stock_after)->toBe('15.0000')
        ->and($mPurchase2->avg_cost_before)->toBe('20.0000')
        ->and($mPurchase2->avg_cost_after)->toBe('21.6667');

    // RULE 2: Normal outbound keeps CPP unchanged
    $mOut = $service->directOut($branch->id, $productA->id, '4.0000');

    expect($mOut->stock_before)->toBe('15.0000')
        ->and($mOut->stock_after)->toBe('11.0000')
        ->and($mOut->unit_cost)->toBe('21.6667')
        ->and($mOut->avg_cost_after)->toBe('21.6667');

    // RULE 3: Customer return at originalCostSnapshot preserves value = stock * CPP
    // (11 * 21.6667 + 2 * 18.0000) / 13 = (238.3337 + 36.0000) / 13 = 274.3337 / 13 = 21.102592... -> 21.1026
    $valueBefore = $calc->multiply('11.0000', '21.6667', 4);
    $returnedValue = $calc->multiply('2.0000', '18.0000', 4);
    $expectedCombinedValue = $calc->add($valueBefore, $returnedValue, 4); // 274.3337

    $mCustomerReturn = $service->customerReturnIn(
        branchId: $branch->id,
        productId: $productA->id,
        quantity: '2.0000',
        originalCostSnapshot: '18.0000',
    );

    $actualValueAfter = $calc->multiply($mCustomerReturn->stock_after, $mCustomerReturn->avg_cost_after, 4); // 13 * 21.1026 = 274.3338
    $roundingDrift = $calc->subtract($actualValueAfter, $expectedCombinedValue, 4);

    expect($mCustomerReturn->stock_after)->toBe('13.0000')
        ->and($mCustomerReturn->avg_cost_after)->toBe('21.1026')
        ->and($calc->isLessThan($roundingDrift, '0.0020'))->toBeTrue();

    // RULE 4a: Supplier return at originalPurchaseCost with remaining stock > 0
    // 10 @ 10.0000 + 10 @ 20.0000 = 20 @ 15.0000 (val 300). Return 5 @ 20.0000 -> (300 - 100) / 15 = 13.3333
    $service->purchaseIn($branch->id, $productB->id, '10.0000', '10.0000', 'purchase', 3);
    $service->purchaseIn($branch->id, $productB->id, '10.0000', '20.0000', 'purchase', 4);
    $mSupplierReturn = $service->supplierReturnOut($branch->id, $productB->id, '5.0000', '20.0000');

    expect($mSupplierReturn->stock_before)->toBe('20.0000')
        ->and($mSupplierReturn->stock_after)->toBe('15.0000')
        ->and($mSupplierReturn->avg_cost_before)->toBe('15.0000')
        ->and($mSupplierReturn->avg_cost_after)->toBe('13.3333');

    // RULE 4b: Supplier return bringing stock to EXACTLY 0 -> NO division by zero, average_cost resets to 0.0000
    $service->purchaseIn($branch->id, $productC->id, '4.0000', '35.0000', 'purchase', 5);
    $mReturnToZero = $service->supplierReturnOut($branch->id, $productC->id, '4.0000', '35.0000');

    $stockC = BranchStock::query()->withoutBranchScope()->where('branch_id', $branch->id)->where('product_id', $productC->id)->firstOrFail();
    expect($mReturnToZero->stock_after)->toBe('0.0000')
        ->and($mReturnToZero->avg_cost_after)->toBe('0.0000')
        ->and($stockC->physical_stock)->toBe('0.0000')
        ->and($stockC->average_cost)->toBe('0.0000');

    // RULE 5: Manual adjustment requires reason, logs audit, and respects reserved_stock
    $manager = User::factory()->create([
        'branch_id' => $branch->id,
        'must_change_password' => false,
    ]);
    $manager->assignRole(UserRole::BranchManager->value);

    // Reserve 10 out of 15 units of productB -> available = 5
    $service->reserve($branch->id, $productB->id, '10.0000', 'order_item', 99);

    // Cannot manually adjust out 6 (exceeds available 5)
    expect(static fn () => $service->adjustStock($manager, $branch->id, $productB->id, 'out', '6.0000', 'Merma de prueba'))
        ->toThrow(InventoryException::class);

    // Adjusting out 2 succeeds and preserves CPP 13.3333
    $mAdjOut = $service->adjustStock($manager, $branch->id, $productB->id, 'out', '2.0000', 'Conteo físico mensual con diferencia');

    expect($mAdjOut->stock_after)->toBe('13.0000')
        ->and($mAdjOut->avg_cost_after)->toBe('13.3333')
        ->and(ActivityLog::query()
            ->where('log_name', 'inventory')
            ->where('event', 'manual_stock_adjusted')
            ->where('subject_id', $mAdjOut->id)
            ->exists())->toBeTrue();
});
