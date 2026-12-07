<?php

declare(strict_types=1);

use App\Enums\BranchContextMode;
use App\Enums\UserRole;
use App\Exceptions\InventoryException;
use App\Http\Middleware\ResolveBranchContext;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Product;
use App\Models\User;
use App\Services\InventoryService;
use Database\Seeders\BranchSeeder;
use Database\Seeders\CatalogAndSeriesSeeder;
use Database\Seeders\CompanySettingSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(CompanySettingSeeder::class);
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BranchSeeder::class);
    $this->seed(CatalogAndSeriesSeeder::class);
});

test('CA-05-04: monthly closure blocks retroactive dates, inventory:reconcile reports 0 discrepancies and catches deliberate drift', function (): void {
    $branch = Branch::query()->where('code', 'SUC-01')->firstOrFail();
    $product = Product::query()->where('sku', 'BAJ-ACE-20W50')->firstOrFail();
    $service = app(InventoryService::class);

    $manager = User::factory()->create([
        'branch_id' => $branch->id,
        'must_change_password' => false,
    ]);
    $manager->assignRole(UserRole::BranchManager->value);

    // Record stock in October 2026
    $service->directIn(
        branchId: $branch->id,
        productId: $product->id,
        quantity: '10.0000',
        unitCost: '18.5000',
        actor: $manager,
        movementDate: Carbon::parse('2026-10-15 10:00:00'),
        documentDate: Carbon::parse('2026-10-15'),
    );

    // Close October 2026 via HTTP endpoint
    $this->actingAs($manager)
        ->post('/inventory/closures', [
            'year' => 2026,
            'month' => 10,
            'notes' => 'Cierre mensual octubre verificado.',
        ])
        ->assertRedirect('/inventory');

    // Movement dated 2026-10-31 (or earlier) is blocked
    expect(static fn () => $service->directIn(
        branchId: $branch->id,
        productId: $product->id,
        quantity: '2.0000',
        unitCost: '19.0000',
        documentDate: Carbon::parse('2026-10-31'),
    ))->toThrow(InventoryException::class);

    // Movement dated 2026-11-01 succeeds
    $service->directOut(
        branchId: $branch->id,
        productId: $product->id,
        quantity: '2.0000',
        documentDate: Carbon::parse('2026-11-01'),
    );

    // Reconcile passes with 0 discrepancies
    $this->artisan('inventory:reconcile')
        ->expectsOutputToContain('0 discrepancias detectadas')
        ->assertSuccessful();

    // Introduce deliberate raw SQL corruption to verify reconcile catches it
    DB::table('branch_stocks')
        ->where('branch_id', $branch->id)
        ->where('product_id', $product->id)
        ->update(['physical_stock' => '99.0000']);

    $this->artisan('inventory:reconcile', ['--branch' => $branch->id])
        ->expectsOutputToContain('discrepancia')
        ->assertFailed();
});

test('CA-05-04 & R-RBAC-03: Branch B cannot see or alter Branch A stock/Kardex, operator never receives costs, and Global View blocks writes', function (): void {
    $branchA = Branch::query()->where('code', 'SUC-01')->firstOrFail();
    $branchB = Branch::query()->where('code', 'SUC-02')->firstOrFail();
    $product = Product::query()->where('sku', 'BAJ-EMB-TOR4T')->firstOrFail();

    app(InventoryService::class)->directIn($branchA->id, $product->id, '8.0000', '56.0000');
    $stockA = BranchStock::query()->withoutBranchScope()->where('branch_id', $branchA->id)->where('product_id', $product->id)->firstOrFail();

    $managerB = User::factory()->create([
        'branch_id' => $branchB->id,
        'must_change_password' => false,
    ]);
    $managerB->assignRole(UserRole::BranchManager->value);

    // Branch B manager sees 0 stocks and 0 Kardex rows from Branch A
    $this->actingAs($managerB)
        ->get('/inventory')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('inventory/index')
            ->has('stocks.data', 0)
        );

    $this->actingAs($managerB)
        ->get('/inventory/kardex')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('inventory/kardex')
            ->has('movements.data', 0)
        );

    // Branch B manager cannot update Branch A stock settings (BranchScope -> 404)
    $this->actingAs($managerB)
        ->put("/inventory/stocks/{$stockA->id}", [
            'min_stock' => '99.00',
            'bin_location' => 'HACKED',
        ])
        ->assertNotFound();

    // Operator in Branch A sees stock quantities & Kardex WITHOUT any cost or valuation fields
    $operatorA = User::factory()->create([
        'branch_id' => $branchA->id,
        'must_change_password' => false,
    ]);
    $operatorA->assignRole(UserRole::Operator->value);

    $invResponse = $this->actingAs($operatorA)
        ->get('/inventory')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('inventory/index')
            ->where('canViewCosts', false)
            ->where('canAdjust', false)
            ->missing('totalInventoryValue')
            ->has('stocks.data', 1)
            ->where('stocks.data.0.physical_stock', '8.0000')
            ->missing('stocks.data.0.average_cost')
            ->missing('stocks.data.0.total_value')
        );

    expect($invResponse->getContent())->not->toContain('56.0000')
        ->and($invResponse->getContent())->not->toContain('"average_cost"');

    $kardexResponse = $this->actingAs($operatorA)
        ->get('/inventory/kardex')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('inventory/kardex')
            ->where('canViewCosts', false)
            ->has('movements.data', 1)
            ->missing('movements.data.0.unit_cost')
            ->missing('movements.data.0.total_cost')
            ->missing('movements.data.0.avg_cost_before')
            ->missing('movements.data.0.avg_cost_after')
        );

    expect($kardexResponse->getContent())->not->toContain('56.0000');

    // Operator is forbidden from manual adjustments, closures, and purchases
    $this->actingAs($operatorA)->post('/inventory/adjust', [])->assertForbidden();
    $this->actingAs($operatorA)->get('/purchases')->assertForbidden();
    $this->actingAs($operatorA)->get("/purchases/price-history/{$product->id}")->assertForbidden();

    // Global Operational View blocks inventory writes with 403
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
        ->post('/inventory/adjust', [
            'product_id' => $product->id,
            'direction' => 'in',
            'quantity' => '1',
            'reason' => 'Bloqueado en Vista Global',
        ])
        ->assertForbidden();
});
