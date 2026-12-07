<?php

declare(strict_types=1);

use App\Enums\BranchContextMode;
use App\Enums\ServiceCategory;
use App\Enums\SunatUnitCode;
use App\Enums\TaxAffectation;
use App\Enums\UserRole;
use App\Http\Middleware\ResolveBranchContext;
use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Service;
use App\Models\Supplier;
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

test('CA-04-03 & CA-04-04: services enforce SUNAT ZZ unit, IGV affectation, detraction flag, and audited branch price overrides', function (): void {
    $branchA = Branch::query()->where('code', 'SUC-01')->firstOrFail();
    $branchB = Branch::query()->where('code', 'SUC-02')->firstOrFail();

    $managerB = User::factory()->create([
        'branch_id' => $branchB->id,
        'must_change_password' => false,
    ]);
    $managerB->assignRole(UserRole::BranchManager->value);

    // Reject NIU on services (must be ZZ)
    $this->actingAs($managerB)
        ->post('/services', [
            'code' => 'SRV-BAD-01',
            'name' => 'Servicio con NIU inválido',
            'category' => ServiceCategory::Maintenance->value,
            'sunat_unit_code' => SunatUnitCode::Niu->value,
            'tax_affectation' => TaxAffectation::Taxed->value,
            'base_price' => '45.00',
            'estimated_minutes' => 60,
        ])
        ->assertSessionHasErrors('sunat_unit_code');

    // Create valid service with ZZ + detraction
    $this->actingAs($managerB)
        ->post('/services', [
            'code' => 'srv-ovh-01',
            'name' => 'Overhaul motor Torito 4T',
            'category' => ServiceCategory::Engine->value,
            'sunat_unit_code' => SunatUnitCode::Zz->value,
            'tax_affectation' => TaxAffectation::Taxed->value,
            'base_price' => '350.00',
            'estimated_minutes' => 300,
            'applies_detraction' => true,
        ])
        ->assertRedirect('/services');

    $service = Service::query()->where('code', 'SRV-OVH-01')->firstOrFail();

    expect($service->sunat_unit_code)->toBe(SunatUnitCode::Zz)
        ->and($service->applies_detraction)->toBeTrue()
        ->and($service->base_price)->toBe('350.0000');

    // Apply branch override on Branch B
    $this->actingAs($managerB)
        ->put("/services/{$service->id}/branch-price", [
            'price' => '390.00',
        ])
        ->assertRedirect('/services');

    $resolver = app(CatalogPriceResolver::class);
    expect($resolver->resolveServicePrice($service, $branchB->id)['effective_price'])->toBe('390.0000')
        ->and($resolver->resolveServicePrice($service, $branchA->id)['effective_price'])->toBe('350.0000')
        ->and(ActivityLog::query()
            ->where('log_name', 'catalog')
            ->where('event', 'branch_service_price_updated')
            ->where('subject_id', $service->id)
            ->exists())->toBeTrue();

    // Renders Inertia services page showing override in Branch B
    $this->actingAs($managerB)
        ->get('/services')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('catalog/services')
            ->has('services.data', 1)
            ->where('services.data.0.effective_price', '390.0000')
            ->where('services.data.0.is_branch_price_overridden', true)
            ->where('services.data.0.sunat_unit_code', 'ZZ')
        );

    // Remove override -> reverts to base_price
    $this->actingAs($managerB)
        ->delete("/services/{$service->id}/branch-price")
        ->assertRedirect('/services');

    expect($resolver->resolveServicePrice($service, $branchB->id)['effective_price'])->toBe('350.0000');

    // Database CHECK rejects non-ZZ directly on services
    $invalidDbInsert = static function (): void {
        DB::table('services')->insert([
            'code' => 'SRV-DB-BAD',
            'name' => 'DB Check Fail',
            'category' => 'general',
            'sunat_unit_code' => 'NIU',
            'tax_affectation' => 'taxed',
            'base_price' => '20.0000',
            'estimated_minutes' => 30,
            'applies_detraction' => false,
            'is_active' => true,
        ]);
    };

    expect($invalidDbInsert)->toThrow(QueryException::class);
});

test('suppliers validate Peruvian SUNAT RUC, block operator access, and block global operational writes', function (): void {
    $branch = Branch::query()->where('code', 'SUC-01')->firstOrFail();

    $manager = User::factory()->create([
        'branch_id' => $branch->id,
        'must_change_password' => false,
    ]);
    $manager->assignRole(UserRole::BranchManager->value);

    $operator = User::factory()->create([
        'branch_id' => $branch->id,
        'must_change_password' => false,
    ]);
    $operator->assignRole(UserRole::Operator->value);

    // Operator cannot access suppliers
    $this->actingAs($operator)->get('/suppliers')->assertForbidden();

    // Reject invalid RUC checksum
    $this->actingAs($manager)
        ->post('/suppliers', [
            'ruc' => '20604512899',
            'business_name' => 'Proveedor RUC Inválido S.A.C.',
        ])
        ->assertSessionHasErrors('ruc');

    // Valid RUC succeeds
    $this->actingAs($manager)
        ->post('/suppliers', [
            'ruc' => '20604512892',
            'business_name' => 'Importadora Bajaj S.A.C.',
            'trade_name' => 'Bajaj Import',
            'contact_name' => 'Martín Salas',
            'phone' => '+51981223344',
            'email' => 'ventas@bajajimport.pe',
            'address' => 'Av. México 1420, Lima',
        ])
        ->assertRedirect('/suppliers');

    expect(Supplier::query()->where('ruc', '20604512892')->exists())->toBeTrue();

    // Renders suppliers index cleanly
    $this->actingAs($manager)
        ->get('/suppliers')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('suppliers/index')
            ->has('suppliers.data', 1)
            ->where('suppliers.data.0.ruc', '20604512892')
        );

    // Global Operational View blocks supplier writes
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
        ->post('/suppliers', [
            'ruc' => '20518934229',
            'business_name' => 'Bloqueado en Global S.A.C.',
        ])
        ->assertForbidden();
});
