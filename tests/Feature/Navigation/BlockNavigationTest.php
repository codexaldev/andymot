<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\User;
use Database\Seeders\BranchSeeder;
use Database\Seeders\CatalogAndSeriesSeeder;
use Database\Seeders\CompanySettingSeeder;
use Database\Seeders\PaymentCatalogSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\TaxRateSeeder;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    $this->seed(CompanySettingSeeder::class);
    $this->seed(TaxRateSeeder::class);
    $this->seed(PaymentCatalogSeeder::class);
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BranchSeeder::class);
    $this->seed(CatalogAndSeriesSeeder::class);
});

test('Prompt C: post-login landing redirects each role/user to its expected destination', function (): void {
    $branch = Branch::query()->where('code', 'SUC-01')->firstOrFail();

    // 1. General Admin (administrative) -> /blocks
    $admin = User::factory()->create([
        'branch_id' => null,
        'email' => 'admin-nav@andymotors.pe',
        'password' => Hash::make('ValidPass123!'),
        'must_change_password' => false,
    ]);
    $admin->assignRole(UserRole::GeneralAdmin->value);

    $this->post('/login', [
        'email' => 'admin-nav@andymotors.pe',
        'password' => 'ValidPass123!',
    ])->assertRedirect('/blocks');

    $this->post('/logout');

    // 2. Specialized role: Seller -> /pos
    $sellerRole = Role::query()->firstOrCreate(['name' => 'seller', 'guard_name' => 'web']);
    $sellerRole->syncPermissions(['pos.use', 'invoices.view']);
    $seller = User::factory()->create([
        'branch_id' => $branch->id,
        'email' => 'seller-nav@andymotors.pe',
        'password' => Hash::make('ValidPass123!'),
        'must_change_password' => false,
    ]);
    $seller->assignRole($sellerRole);

    $this->post('/login', [
        'email' => 'seller-nav@andymotors.pe',
        'password' => 'ValidPass123!',
    ])->assertRedirect('/pos');

    $this->post('/logout');

    // 3. Specialized role: Mechanic -> /service-orders/reception
    $mechanicRole = Role::query()->firstOrCreate(['name' => 'mechanic', 'guard_name' => 'web']);
    $mechanicRole->syncPermissions(['service_orders.view', 'service_orders.create']);
    $mechanic = User::factory()->create([
        'branch_id' => $branch->id,
        'email' => 'mechanic-nav@andymotors.pe',
        'password' => Hash::make('ValidPass123!'),
        'must_change_password' => false,
    ]);
    $mechanic->assignRole($mechanicRole);

    $this->post('/login', [
        'email' => 'mechanic-nav@andymotors.pe',
        'password' => 'ValidPass123!',
    ])->assertRedirect('/service-orders/reception');

    $this->post('/logout');

    // 4. Specialized role: Cashier -> /payments
    $cashierRole = Role::query()->firstOrCreate(['name' => 'cashier', 'guard_name' => 'web']);
    $cashierRole->syncPermissions(['payments.view', 'cash_registers.view']);
    $cashier = User::factory()->create([
        'branch_id' => $branch->id,
        'email' => 'cashier-nav@andymotors.pe',
        'password' => Hash::make('ValidPass123!'),
        'must_change_password' => false,
    ]);
    $cashier->assignRole($cashierRole);

    $this->post('/login', [
        'email' => 'cashier-nav@andymotors.pe',
        'password' => 'ValidPass123!',
    ])->assertRedirect('/payments');

    $this->post('/logout');

    // 5. Bare user with only 1 authorized operational module (/dashboard) -> /dashboard
    User::factory()->create([
        'branch_id' => $branch->id,
        'email' => 'bare-nav@andymotors.pe',
        'password' => Hash::make('ValidPass123!'),
        'must_change_password' => false,
    ]);

    $this->post('/login', [
        'email' => 'bare-nav@andymotors.pe',
        'password' => 'ValidPass123!',
    ])->assertRedirect('/dashboard');
});

test('Prompt C: /blocks and /blocks/{slug} enforce 404 for unknown or unauthorized blocks and keep Mi cuenta accessible to all roles', function (): void {
    $branch = Branch::query()->where('code', 'SUC-01')->firstOrFail();

    $admin = User::factory()->create(['branch_id' => null, 'must_change_password' => false]);
    $admin->assignRole(UserRole::GeneralAdmin->value);

    $operator = User::factory()->create(['branch_id' => $branch->id, 'must_change_password' => false]);
    $operator->assignRole(UserRole::Operator->value);

    $accountant = User::factory()->create(['branch_id' => null, 'must_change_password' => false]);
    $accountant->assignRole(UserRole::Accountant->value);

    // Admin accesses /blocks and any valid block directly
    $this->actingAs($admin)
        ->get('/blocks')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('blocks/index'));

    $this->actingAs($admin)
        ->get('/blocks/seguridad-auditoria')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('blocks/show')
            ->where('slug', 'seguridad-auditoria'));

    // Unknown slug returns 404
    $this->actingAs($admin)
        ->get('/blocks/bloque-inexistente')
        ->assertNotFound();

    // Operator has zero authorized modules in seguridad-auditoria -> 404 (does not disclose existence)
    $this->actingAs($operator)
        ->get('/blocks/seguridad-auditoria')
        ->assertNotFound();

    // Operator CAN access authorized block operaciones-servicios directly
    $this->actingAs($operator)
        ->get('/blocks/operaciones-servicios')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('blocks/show')
            ->where('slug', 'operaciones-servicios'));

    // Accountant has zero authorized modules in seguridad-auditoria -> 404
    $this->actingAs($accountant)
        ->get('/blocks/seguridad-auditoria')
        ->assertNotFound();

    // "Mi cuenta" routes are accessible to EVERY role
    foreach ([$admin, $operator, $accountant] as $user) {
        $this->actingAs($user)->get('/settings/password')->assertOk();
        $this->actingAs($user)->get('/settings/two-factor')->assertOk();
        $this->actingAs($user)->get('/settings/sessions')->assertOk();
    }

    // Backend security barrier: operator pasting unauthorized module URLs receives 403
    $this->actingAs($operator)->get('/settings/audit-log')->assertForbidden();
    $this->actingAs($operator)->get('/settings/backups')->assertForbidden();
    $this->actingAs($operator)->get('/settings/company')->assertForbidden();
    $this->actingAs($operator)->get('/purchases')->assertForbidden();
});

test('Prompt C: all original module routes remain intact and reachable for authorized general_admin', function (): void {
    $branch = Branch::query()->where('code', 'SUC-01')->firstOrFail();
    $admin = User::factory()->create(['branch_id' => null, 'must_change_password' => false]);
    $admin->assignRole(UserRole::GeneralAdmin->value);

    // Switch admin to concrete branch so all operational & admin views render
    $this->actingAs($admin)
        ->put('/branch-context', ['mode' => 'branch', 'branch_id' => $branch->id])
        ->assertRedirect();

    $routes = [
        '/blocks',
        '/dashboard',
        '/service-orders',
        '/service-orders/reception',
        '/services',
        '/maintenance-kits',
        '/reminders',
        '/pos',
        '/invoices',
        '/payments',
        '/cash-registers',
        '/accounts-receivable',
        '/accounts-payable',
        '/commissions',
        '/fiscal/overview',
        '/products',
        '/inventory',
        '/inventory/kardex',
        '/purchases',
        '/suppliers',
        '/imports',
        '/clients',
        '/vehicles',
        '/employees',
        '/settings/branches',
        '/settings/users',
        '/settings/company',
        '/settings/document-series',
        '/settings/payment-catalogs',
        '/settings/electronic-invoicing',
        '/settings/audit-log',
        '/settings/backups',
        '/settings/password',
        '/settings/two-factor',
        '/settings/sessions',
    ];

    foreach ($routes as $url) {
        $this->actingAs($admin)->get($url)->assertOk();
    }
});
