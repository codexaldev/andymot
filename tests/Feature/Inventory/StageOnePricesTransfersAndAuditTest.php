<?php

declare(strict_types=1);

use App\Enums\ProductOrigin;
use App\Enums\StockMovementType;
use App\Enums\SunatUnitCode;
use App\Enums\TaxAffectation;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\OperationalAuditLog;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\StockMovement;
use App\Models\StockTransfer;
use App\Models\User;
use Database\Seeders\CompanySettingSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(CompanySettingSeeder::class);
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->branchMain = Branch::query()->create([
        'code' => 'SUC-01',
        'name' => 'Sede Principal',
        'address' => 'Av. Principal 100',
        'fiscal_address' => 'Av. Principal 100, Lima',
        'ubigeo' => '150101',
        'sunat_establishment_code' => '0000',
        'phone' => '999000111',
        'is_main' => true,
        'is_active' => true,
    ]);

    $this->branchNorth = Branch::query()->create([
        'code' => 'SUC-02',
        'name' => 'Sede Lima Norte',
        'address' => 'Av. Norte 200',
        'fiscal_address' => 'Av. Norte 200, Lima',
        'ubigeo' => '150117',
        'sunat_establishment_code' => '0001',
        'phone' => '999000222',
        'is_main' => false,
        'is_active' => true,
    ]);

    $this->catEngine = ProductCategory::query()->create([
        'slug' => 'motor',
        'name' => 'Motor',
        'is_active' => true,
    ]);

    $this->catBrakes = ProductCategory::query()->create([
        'slug' => 'frenos',
        'name' => 'Frenos',
        'is_active' => true,
    ]);

    $this->oil = Product::query()->create([
        'product_category_id' => $this->catEngine->id,
        'sku' => 'ACE-20W50',
        'name' => 'Aceite 20W50 Bajaj',
        'origin' => ProductOrigin::Original,
        'sunat_unit_code' => SunatUnitCode::Ltr,
        'tax_affectation' => TaxAffectation::Taxed,
        'base_sale_price' => '40.0000',
        'preferential_sale_price' => '36.0000',
        'vip_sale_price' => '32.0000',
        'cost_price' => '22.0000',
        'minimum_stock' => '2.0000',
        'is_active' => true,
    ]);

    $this->brakePad = Product::query()->create([
        'product_category_id' => $this->catBrakes->id,
        'sku' => 'FRE-001',
        'name' => 'Zapata de Freno Posterior',
        'origin' => ProductOrigin::Original,
        'sunat_unit_code' => SunatUnitCode::Niu,
        'tax_affectation' => TaxAffectation::Taxed,
        'base_sale_price' => '28.0000',
        'preferential_sale_price' => '25.0000',
        'vip_sale_price' => '22.0000',
        'cost_price' => '14.0000',
        'minimum_stock' => '2.0000',
        'is_active' => true,
    ]);

    BranchStock::query()->create([
        'branch_id' => $this->branchMain->id,
        'product_id' => $this->oil->id,
        'physical_stock' => '15.0000',
        'reserved_stock' => '0.0000',
        'average_cost' => '22.0000',
    ]);

    BranchStock::query()->create([
        'branch_id' => $this->branchMain->id,
        'product_id' => $this->brakePad->id,
        'physical_stock' => '10.0000',
        'reserved_stock' => '0.0000',
        'average_cost' => '14.0000',
    ]);

    $makeUser = function (string $name, string $email, UserRole $role, ?int $branchId): User {
        $u = User::query()->create([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make('Secret#2026!'),
            'branch_id' => $branchId,
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $u->syncRoles([$role->value]);

        return $u;
    };

    $this->admin = $makeUser('Admin General', 'admin@stage1.test', UserRole::GeneralAdmin, null);
    $this->manager = $makeUser('Jefe Sede', 'manager@stage1.test', UserRole::BranchManager, $this->branchMain->id);
    $this->seller = $makeUser('Vendedor', 'seller@stage1.test', UserRole::Seller, $this->branchMain->id);
    $this->mechanic = $makeUser('Mecanico', 'mechanic@stage1.test', UserRole::Mechanic, $this->branchMain->id);
    $this->cashier = $makeUser('Caja', 'cashier@stage1.test', UserRole::Cashier, $this->branchMain->id);
    $this->accountant = $makeUser('Contabilidad', 'accountant@stage1.test', UserRole::Accountant, null);
});

it('restricts creating and updating the 3 product price tiers exclusively to general_admin', function (): void {
    // Admin updates all 3 tiers cleanly
    $this->actingAs($this->admin)
        ->patch(route('products.prices.update', $this->oil), [
            'base_sale_price' => '45.00',
            'preferential_sale_price' => '40.00',
            'vip_sale_price' => '35.00',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $this->oil->refresh();
    expect($this->oil->base_sale_price)->toBe('45.0000')
        ->and($this->oil->preferential_sale_price)->toBe('40.0000')
        ->and($this->oil->vip_sale_price)->toBe('35.0000');

    // Every non-admin role gets 403 on PATCH /products/{product}/prices
    foreach ([$this->manager, $this->seller, $this->mechanic, $this->cashier, $this->accountant] as $nonAdmin) {
        $this->actingAs($nonAdmin)
            ->patch(route('products.prices.update', $this->oil), [
                'base_sale_price' => '99.00',
                'preferential_sale_price' => '88.00',
                'vip_sale_price' => '77.00',
            ])
            ->assertForbidden();
    }

    // Even branch_manager with products.manage gets 403 if trying to alter prices via PUT /products/{product}
    $this->actingAs($this->manager)
        ->put(route('products.update', $this->oil), [
            'product_category_id' => $this->catEngine->id,
            'sku' => $this->oil->sku,
            'name' => $this->oil->name,
            'origin' => ProductOrigin::Original->value,
            'sunat_unit_code' => SunatUnitCode::Ltr->value,
            'tax_affectation' => TaxAffectation::Taxed->value,
            'base_sale_price' => '99.00',
            'preferential_sale_price' => '88.00',
            'vip_sale_price' => '77.00',
            'cost_price' => '22.00',
            'minimum_stock' => '2',
            'is_active' => true,
        ])
        ->assertForbidden();
});

it('filters inventory by product name and category/section accurately', function (): void {
    $this->actingAs($this->admin)
        ->get(route('inventory.index', [
            'search' => 'Aceite',
            'category_id' => $this->catEngine->id,
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('inventory/index')
            ->has('stocks.data', 1)
            ->where('stocks.data.0.sku', 'ACE-20W50')
            ->where('stocks.data.0.base_sale_price', '40.0000')
            ->where('stocks.data.0.preferential_sale_price', '36.0000')
            ->where('stocks.data.0.vip_sale_price', '32.0000'),
        );

    $this->actingAs($this->admin)
        ->get(route('inventory.index', [
            'category_id' => $this->catBrakes->id,
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('inventory/index')
            ->has('stocks.data', 1)
            ->where('stocks.data.0.sku', 'FRE-001'),
        );
});

it('executes atomic inter-branch transfer, rejects insufficient stock, generates printable receipt, and records operational audit', function (): void {
    // 1. Insufficient stock in source branch is rejected atomically (422) without altering balances
    $this->actingAs($this->admin)
        ->postJson(route('inventory.transfers.store'), [
            'source_branch_id' => $this->branchMain->id,
            'destination_branch_id' => $this->branchNorth->id,
            'items' => [
                ['product_id' => $this->oil->id, 'quantity' => '99'],
            ],
        ])
        ->assertUnprocessable();

    expect(StockTransfer::query()->count())->toBe(0)
        ->and(BranchStock::query()->withoutBranchScope()->where('branch_id', $this->branchMain->id)->where('product_id', $this->oil->id)->firstOrFail()->physical_stock)->toBe('15.0000')
        ->and(BranchStock::query()->withoutBranchScope()->where('branch_id', $this->branchNorth->id)->where('product_id', $this->oil->id)->first())->toBeNull();

    // 2. Valid transfer deducts source, credits destination, logs Kardex, generates receipt & operational audit
    $this->actingAs($this->admin)
        ->post(route('inventory.transfers.store'), [
            'source_branch_id' => $this->branchMain->id,
            'destination_branch_id' => $this->branchNorth->id,
            'notes' => 'Reposición semanal sede norte',
            'items' => [
                ['product_id' => $this->oil->id, 'quantity' => '5'],
                ['product_id' => $this->brakePad->id, 'quantity' => '3'],
            ],
        ])
        ->assertRedirect(route('inventory.index'))
        ->assertSessionHasNoErrors();

    $transfer = StockTransfer::query()->firstOrFail();
    expect($transfer->transfer_number)->toBe('T-0001')
        ->and($transfer->items()->count())->toBe(2);

    $sourceOil = BranchStock::query()->withoutBranchScope()->where('branch_id', $this->branchMain->id)->where('product_id', $this->oil->id)->firstOrFail();
    $destOil = BranchStock::query()->withoutBranchScope()->where('branch_id', $this->branchNorth->id)->where('product_id', $this->oil->id)->firstOrFail();
    expect($sourceOil->physical_stock)->toBe('10.0000')
        ->and($destOil->physical_stock)->toBe('5.0000');

    expect(StockMovement::query()->withoutBranchScope()->where('movement_type', StockMovementType::TransferOut->value)->count())->toBe(2)
        ->and(StockMovement::query()->withoutBranchScope()->where('movement_type', StockMovementType::TransferIn->value)->count())->toBe(2);

    // 3. Printable Transfer Receipt renders cleanly with correlative, branches, user, and items
    $this->actingAs($this->admin)
        ->get(route('inventory.transfers.receipt', $transfer))
        ->assertOk()
        ->assertSee('Boleta de Traslado')
        ->assertSee('#T-0001')
        ->assertSee('Sede Principal')
        ->assertSee('Sede Lima Norte')
        ->assertSee('Admin General')
        ->assertSee('Aceite 20W50 Bajaj');

    // 4. Operational audit log recorded the exact transfer receipt event and renders in /settings/audit-log
    $audit = OperationalAuditLog::query()->firstOrFail();
    expect($audit->user_id)->toBe($this->admin->id)
        ->and($audit->document_number)->toBe('T-0001')
        ->and($audit->description)->toBe('Emitió Boleta de Traslado #T-0001');

    $this->actingAs($this->admin)
        ->get(route('settings.audit-log.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/audit-log')
            ->has('operationalLogs.data', 1)
            ->where('operationalLogs.data.0.user_name', 'Admin General')
            ->where('operationalLogs.data.0.description', 'Emitió Boleta de Traslado #T-0001'),
        );
});
