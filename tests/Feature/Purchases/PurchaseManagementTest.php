<?php

declare(strict_types=1);

use App\Enums\CurrencyCode;
use App\Enums\PaymentCondition;
use App\Enums\PurchaseDocumentType;
use App\Enums\TaxAffectation;
use App\Enums\TaxRegime;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\CompanySetting;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\BranchSeeder;
use Database\Seeders\CatalogAndSeriesSeeder;
use Database\Seeders\CompanySettingSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\TaxRateSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(CompanySettingSeeder::class);
    $this->seed(TaxRateSeeder::class);
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BranchSeeder::class);
    $this->seed(CatalogAndSeriesSeeder::class);
});

test('purchases in PEN and USD feed Kardex + CPP, expose price history, and support supplier returns at original cost', function (): void {
    $branch = Branch::query()->where('code', 'SUC-01')->firstOrFail();
    $supplier = Supplier::query()->where('ruc', '20604512892')->firstOrFail();
    $product = Product::query()->where('sku', 'BAJ-EMB-TOR4T')->firstOrFail();

    $manager = User::factory()->create([
        'branch_id' => $branch->id,
        'must_change_password' => false,
    ]);
    $manager->assignRole(UserRole::BranchManager->value);

    // 1. PEN Factura with IGV tax credit (10 units @ S/ 50.00 net -> subtotal 500, IGV 90, total 590)
    $this->actingAs($manager)
        ->post('/purchases', [
            'supplier_id' => $supplier->id,
            'document_type' => PurchaseDocumentType::Factura->value,
            'document_series' => 'F001',
            'document_number' => '00090001',
            'currency_code' => CurrencyCode::Pen->value,
            'exchange_rate' => '1.0000',
            'issued_at' => '2026-12-01',
            'payment_condition' => PaymentCondition::Cash->value,
            'is_tax_credit_eligible' => true,
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => '10',
                    'unit_cost' => '50.00',
                    'tax_affectation' => TaxAffectation::Taxed->value,
                ],
            ],
        ])
        ->assertRedirect('/purchases');

    $purchasePen = Purchase::query()->withoutBranchScope()->where('document_number', '00090001')->firstOrFail();
    expect($purchasePen->subtotal)->toBe('500.00')
        ->and($purchasePen->tax_amount)->toBe('90.00')
        ->and($purchasePen->total)->toBe('590.00')
        ->and($purchasePen->total_pen)->toBe('590.00')
        ->and($purchasePen->is_tax_credit_eligible)->toBeTrue();

    // 2. USD Factura with exchange_rate = 3.8000 (10 units @ $20.00 = S/ 76.0000 unit_cost_pen)
    // Combined CPP: (10 * 50 + 10 * 76) / 20 = 63.0000
    $this->actingAs($manager)
        ->post('/purchases', [
            'supplier_id' => $supplier->id,
            'document_type' => PurchaseDocumentType::Factura->value,
            'document_series' => 'F001',
            'document_number' => '00090002',
            'currency_code' => CurrencyCode::Usd->value,
            'exchange_rate' => '3.8000',
            'issued_at' => '2026-12-02',
            'payment_condition' => PaymentCondition::Credit->value,
            'due_date' => '2027-01-01',
            'is_tax_credit_eligible' => true,
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => '10',
                    'unit_cost' => '20.00',
                    'tax_affectation' => TaxAffectation::Taxed->value,
                ],
            ],
        ])
        ->assertRedirect('/purchases');

    $stock = BranchStock::query()->withoutBranchScope()->where('branch_id', $branch->id)->where('product_id', $product->id)->firstOrFail();
    expect($stock->physical_stock)->toBe('20.0000')
        ->and($stock->average_cost)->toBe('63.0000');

    // 3. Purchase price history endpoint returns both entries
    $this->actingAs($manager)
        ->getJson("/purchases/price-history/{$product->id}")
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.unit_cost_pen', '76.0000')
        ->assertJsonPath('data.1.unit_cost_pen', '50.0000');

    // 4. Return 4 units from USD purchase at its original PEN cost (76.0000) -> (20*63 - 4*76)/16 = (1260 - 304)/16 = 59.7500
    $purchaseUsd = Purchase::query()->withoutBranchScope()->where('document_number', '00090002')->firstOrFail();
    $usdItem = $purchaseUsd->items()->withoutBranchScope()->firstOrFail();

    $this->actingAs($manager)
        ->post("/purchases/{$purchaseUsd->id}/return-item", [
            'purchase_item_id' => $usdItem->id,
            'quantity' => '4',
            'return_date' => '2026-12-03',
            'reason' => 'Piezas con empaque dañado en recepción.',
        ])
        ->assertRedirect('/purchases');

    $stock->refresh();
    expect($stock->physical_stock)->toBe('16.0000')
        ->and($stock->average_cost)->toBe('59.7500');

    $this->artisan('inventory:reconcile', ['--branch' => $branch->id])->assertSuccessful();
});

test('R-TAX-01 & R-TAX-02: NRUS forces is_tax_credit_eligible to false and hides referential IGV summary on purchases', function (): void {
    CompanySetting::query()->firstOrFail()->update([
        'tax_regime' => TaxRegime::Nrus,
    ]);

    $branch = Branch::query()->where('code', 'SUC-01')->firstOrFail();
    $supplier = Supplier::query()->where('ruc', '20604512892')->firstOrFail();
    $product = Product::query()->where('sku', 'BAJ-BUJ-DTSI1')->firstOrFail();

    $manager = User::factory()->create([
        'branch_id' => $branch->id,
        'must_change_password' => false,
    ]);
    $manager->assignRole(UserRole::BranchManager->value);

    $this->actingAs($manager)
        ->post('/purchases', [
            'supplier_id' => $supplier->id,
            'document_type' => PurchaseDocumentType::Factura->value,
            'document_series' => 'F001',
            'document_number' => '00099999',
            'currency_code' => CurrencyCode::Pen->value,
            'exchange_rate' => '1.0000',
            'issued_at' => '2026-12-05',
            'payment_condition' => PaymentCondition::Cash->value,
            'is_tax_credit_eligible' => true,
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => '5',
                    'unit_cost' => '10.00',
                    'tax_affectation' => TaxAffectation::Taxed->value,
                ],
            ],
        ])
        ->assertRedirect('/purchases');

    $purchase = Purchase::query()->withoutBranchScope()->where('document_number', '00099999')->firstOrFail();
    expect($purchase->is_tax_credit_eligible)->toBeFalse()
        ->and($purchase->tax_amount)->toBe('0.00')
        ->and($purchase->total)->toBe('50.00');

    $this->actingAs($manager)
        ->get('/purchases')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('purchases/index')
            ->where('discriminatesIgv', false)
            ->where('taxCreditPenTotal', null)
        );
});

test('Phase 05 seeders are idempotent and pass inventory:reconcile with 0 discrepancies', function (): void {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    expect(Purchase::query()->withoutBranchScope()->count())->toBe(2)
        ->and(BranchStock::query()->withoutBranchScope()->count())->toBe(6);

    $this->artisan('inventory:reconcile')
        ->expectsOutputToContain('0 discrepancias detectadas')
        ->assertSuccessful();
});
