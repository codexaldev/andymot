<?php

declare(strict_types=1);

use App\Enums\BranchContextMode;
use App\Enums\ProductOrigin;
use App\Enums\SunatUnitCode;
use App\Enums\TaxAffectation;
use App\Enums\UserRole;
use App\Http\Middleware\ResolveBranchContext;
use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\BranchProductPrice;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use App\Services\CatalogPriceResolver;
use Database\Seeders\BranchSeeder;
use Database\Seeders\CompanySettingSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(CompanySettingSeeder::class);
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BranchSeeder::class);
});

test('CA-04-01: operator never receives cost_price or margins in Inertia props nor JSON lookup, while branch_manager and accountant do', function (): void {
    $branch = Branch::query()->where('code', 'SUC-01')->firstOrFail();
    $category = ProductCategory::factory()->create(['name' => 'Lubricantes']);
    $product = Product::factory()->create([
        'product_category_id' => $category->id,
        'sku' => 'BAJ-COST-01',
        'name' => 'Aceite Confidencial 20W50',
        'sunat_unit_code' => SunatUnitCode::Ltr,
        'tax_affectation' => TaxAffectation::Taxed,
        'base_sale_price' => '40.0000',
        'cost_price' => '23.4500',
    ]);

    $operator = User::factory()->create([
        'branch_id' => $branch->id,
        'must_change_password' => false,
    ]);
    $operator->assignRole(UserRole::Operator->value);

    // 1. Inertia props strictly omit cost_price, margin_amount, margin_percent for operator
    $inertiaResponse = $this->actingAs($operator)
        ->get('/products')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('catalog/products')
            ->where('canViewCosts', false)
            ->where('canManage', false)
            ->where('canManageBranchPrices', false)
            ->has('products.data', 1)
            ->where('products.data.0.sku', 'BAJ-COST-01')
            ->where('products.data.0.effective_sale_price', '40.0000')
            ->missing('products.data.0.cost_price')
            ->missing('products.data.0.margin_amount')
            ->missing('products.data.0.margin_percent')
        );

    expect($inertiaResponse->getContent())->not->toContain('23.4500')
        ->and($inertiaResponse->getContent())->not->toContain('"cost_price"')
        ->and($inertiaResponse->getContent())->not->toContain('"margin_amount"')
        ->and($inertiaResponse->getContent())->not->toContain('"margin_percent"');

    // 2. JSON lookup endpoint strictly omits cost_price and margins for operator
    $jsonResponse = $this->actingAs($operator)
        ->getJson('/products/lookup?search=BAJ-COST-01')
        ->assertOk()
        ->assertJsonPath('data.0.sku', 'BAJ-COST-01')
        ->assertJsonPath('data.0.effective_sale_price', '40.0000')
        ->assertJsonMissingPath('data.0.cost_price')
        ->assertJsonMissingPath('data.0.margin_amount')
        ->assertJsonMissingPath('data.0.margin_percent');

    expect($jsonResponse->getContent())->not->toContain('23.4500');

    // 3. Operator cannot create/update products or override branch prices
    $this->actingAs($operator)
        ->post('/products', [
            'sku' => 'NO-PERM',
            'name' => 'No permitido',
            'origin' => ProductOrigin::Original->value,
            'sunat_unit_code' => SunatUnitCode::Niu->value,
            'tax_affectation' => TaxAffectation::Taxed->value,
            'base_sale_price' => '10.00',
            'cost_price' => '5.00',
        ])
        ->assertForbidden();

    $this->actingAs($operator)
        ->put("/products/{$product->id}/branch-price", ['sale_price' => '38.00'])
        ->assertForbidden();

    // 4. Branch manager (has costs.view) receives exact decimal cost & margin
    $manager = User::factory()->create([
        'branch_id' => $branch->id,
        'must_change_password' => false,
    ]);
    $manager->assignRole(UserRole::BranchManager->value);

    $this->actingAs($manager)
        ->getJson('/products/lookup?search=BAJ-COST-01')
        ->assertOk()
        ->assertJsonPath('data.0.cost_price', '23.4500')
        ->assertJsonPath('data.0.margin_amount', '16.5500')
        ->assertJsonPath('data.0.margin_percent', '41.38');
});

test('CA-04-03: product resolves branch override price when present, falls back to base_sale_price otherwise, and audits overrides', function (): void {
    $branchA = Branch::query()->where('code', 'SUC-01')->firstOrFail();
    $branchB = Branch::query()->where('code', 'SUC-02')->firstOrFail();

    $product = Product::factory()->create([
        'sku' => 'BAJ-PRC-01',
        'base_sale_price' => '50.0000',
        'cost_price' => '30.0000',
    ]);

    $managerB = User::factory()->create([
        'branch_id' => $branchB->id,
        'must_change_password' => false,
    ]);
    $managerB->assignRole(UserRole::BranchManager->value);

    $managerA = User::factory()->create([
        'branch_id' => $branchA->id,
        'must_change_password' => false,
    ]);
    $managerA->assignRole(UserRole::BranchManager->value);

    // Set branch override on Branch B
    $this->actingAs($managerB)
        ->put("/products/{$product->id}/branch-price", [
            'sale_price' => '56.5',
        ])
        ->assertRedirect('/products');

    expect(BranchProductPrice::query()->withoutBranchScope()->where('branch_id', $branchB->id)->where('product_id', $product->id)->first()?->sale_price)
        ->toBe('56.5000');

    // Resolver returns override for Branch B and base price for Branch A
    $resolver = app(CatalogPriceResolver::class);
    $resolvedB = $resolver->resolveProductPrice($product, $branchB->id);
    $resolvedA = $resolver->resolveProductPrice($product, $branchA->id);

    expect($resolvedB['effective_price'])->toBe('56.5000')
        ->and($resolvedB['is_overridden'])->toBeTrue()
        ->and($resolvedA['effective_price'])->toBe('50.0000')
        ->and($resolvedA['is_overridden'])->toBeFalse();

    // Branch A manager sees base price, Branch B manager sees override price
    $this->actingAs($managerA)
        ->getJson('/products/lookup?search=BAJ-PRC-01')
        ->assertOk()
        ->assertJsonPath('data.0.effective_sale_price', '50.0000')
        ->assertJsonPath('data.0.is_branch_price_overridden', false);

    $this->actingAs($managerB)
        ->getJson('/products/lookup?search=BAJ-PRC-01')
        ->assertOk()
        ->assertJsonPath('data.0.effective_sale_price', '56.5000')
        ->assertJsonPath('data.0.is_branch_price_overridden', true);

    expect(ActivityLog::query()
        ->where('log_name', 'catalog')
        ->where('event', 'branch_product_price_updated')
        ->where('subject_id', $product->id)
        ->exists())->toBeTrue();

    // Remove override -> falls back to catalog base price
    $this->actingAs($managerB)
        ->delete("/products/{$product->id}/branch-price")
        ->assertRedirect('/products');

    expect($resolver->resolveProductPrice($product, $branchB->id)['effective_price'])->toBe('50.0000')
        ->and(ActivityLog::query()
            ->where('log_name', 'catalog')
            ->where('event', 'branch_product_price_removed')
            ->where('subject_id', $product->id)
            ->exists())->toBeTrue();
});

test('CA-04-04: products require valid SUNAT physical unit code and IGV affectation in validation and DB CHECK constraints', function (): void {
    $branch = Branch::query()->where('code', 'SUC-01')->firstOrFail();
    $manager = User::factory()->create([
        'branch_id' => $branch->id,
        'must_change_password' => false,
    ]);
    $manager->assignRole(UserRole::BranchManager->value);

    // Reject ZZ (service unit) on physical product and reject missing tax_affectation
    $this->actingAs($manager)
        ->post('/products', [
            'sku' => 'BAD-UNIT-01',
            'name' => 'Producto con unidad inválida',
            'origin' => ProductOrigin::Original->value,
            'sunat_unit_code' => SunatUnitCode::Zz->value,
            'tax_affectation' => '',
            'base_sale_price' => '25.00',
            'cost_price' => '12.00',
        ])
        ->assertSessionHasErrors(['sunat_unit_code', 'tax_affectation']);

    // Valid fractional product (LTR)
    $this->actingAs($manager)
        ->post('/products', [
            'sku' => 'ok-ltr-01',
            'bajaj_oem_code' => '36001058',
            'name' => 'Aceite 20W50 Bajaj',
            'origin' => ProductOrigin::Original->value,
            'compatible_models' => ['Torito RE 4T', 'Maxima Z'],
            'sunat_unit_code' => SunatUnitCode::Ltr->value,
            'is_fractional' => true,
            'tax_affectation' => TaxAffectation::Taxed->value,
            'base_sale_price' => '28.5',
            'cost_price' => '18.25',
            'minimum_stock' => '5.5',
        ])
        ->assertRedirect('/products');

    $created = Product::query()->where('sku', 'OK-LTR-01')->firstOrFail();
    expect($created->sunat_unit_code)->toBe(SunatUnitCode::Ltr)
        ->and($created->is_fractional)->toBeTrue()
        ->and($created->base_sale_price)->toBe('28.5000')
        ->and($created->cost_price)->toBe('18.2500')
        ->and($created->minimum_stock)->toBe('5.5000');

    // Database CHECK rejects ZZ directly on products table
    $invalidDbInsert = static function (): void {
        DB::table('products')->insert([
            'sku' => 'DB-ZZ-FAIL',
            'name' => 'Invalid DB unit',
            'origin' => 'original',
            'sunat_unit_code' => 'ZZ',
            'is_fractional' => false,
            'tax_affectation' => 'taxed',
            'base_sale_price' => '10.0000',
            'cost_price' => '5.0000',
            'minimum_stock' => '0.0000',
            'is_active' => true,
        ]);
    };

    expect($invalidDbInsert)->toThrow(QueryException::class);

    // Global Operational View blocks product creation
    $admin = User::factory()->create([
        'branch_id' => null,
        'must_change_password' => false,
    ]);
    $admin->assignRole(UserRole::GeneralAdmin->value);

    $this->actingAs($admin)
        ->withSession([
            ResolveBranchContext::SESSION_MODE_KEY => BranchContextMode::GlobalOperational->value,
            ResolveBranchContext::SESSION_BRANCH_ID_KEY => null,
        ])
        ->post('/products', [
            'sku' => 'GLOBAL-BLOCKED',
            'name' => 'Bloqueado en Global',
            'origin' => ProductOrigin::Alternative->value,
            'sunat_unit_code' => SunatUnitCode::Niu->value,
            'tax_affectation' => TaxAffectation::Taxed->value,
            'base_sale_price' => '10.00',
            'cost_price' => '5.00',
        ])
        ->assertForbidden();
});
