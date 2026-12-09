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

beforeEach(function (): void {
    $this->seed(CompanySettingSeeder::class);
    $this->seed(TaxRateSeeder::class);
    $this->seed(PaymentCatalogSeeder::class);
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BranchSeeder::class);
    $this->seed(CatalogAndSeriesSeeder::class);
});

test('root redirects directly to /dashboard, intermediate /blocks views are removed, and all sidebar routes remain intact', function (): void {
    $branch = Branch::query()->where('code', 'SUC-01')->firstOrFail();

    $admin = User::factory()->create(['branch_id' => null, 'must_change_password' => false]);
    $admin->assignRole(UserRole::GeneralAdmin->value);

    $operator = User::factory()->create(['branch_id' => $branch->id, 'must_change_password' => false]);
    $operator->assignRole(UserRole::Operator->value);

    // Root "/" redirects directly to /dashboard
    $this->actingAs($admin)->get('/')->assertRedirect('/dashboard');
    $this->actingAs($operator)->get('/')->assertRedirect('/dashboard');

    // Intermediate /blocks routes no longer exist (404)
    $this->actingAs($admin)->get('/blocks')->assertNotFound();
    $this->actingAs($admin)->get('/blocks/ventas-finanzas')->assertNotFound();

    // Switch admin to concrete branch and verify all sidebar routes respond 200
    $this->actingAs($admin)
        ->put('/branch-context', ['mode' => 'branch', 'branch_id' => $branch->id])
        ->assertRedirect();

    $routes = [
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
        '/settings/two-factor',
        '/settings/sessions',
        '/settings/password',
    ];

    foreach ($routes as $url) {
        $this->actingAs($admin)->get($url)->assertOk();
    }

    // Account security routes under "Seguridad y auditoría" remain accessible for all roles
    $this->actingAs($operator)->get('/settings/two-factor')->assertOk();
    $this->actingAs($operator)->get('/settings/sessions')->assertOk();
    $this->actingAs($operator)->get('/settings/password')->assertOk();

    // Backend authorization remains strictly enforced
    $this->actingAs($operator)->get('/settings/audit-log')->assertForbidden();
    $this->actingAs($operator)->get('/settings/backups')->assertForbidden();
});
