<?php

declare(strict_types=1);

use App\Enums\BranchContextMode;
use App\Enums\FuelType;
use App\Enums\UserRole;
use App\Http\Middleware\ResolveBranchContext;
use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Client;
use App\Models\Employee;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleOwner;
use Database\Seeders\BranchSeeder;
use Database\Seeders\CompanySettingSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(CompanySettingSeeder::class);
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BranchSeeder::class);
});

test('CA-03-03: allows registering multiple Bajaj mototaxis without plate by VIN or engine_number and rejects duplicate plates or missing identifiers', function (): void {
    $branch = Branch::query()->where('code', 'SUC-01')->firstOrFail();
    $operator = User::factory()->create([
        'branch_id' => $branch->id,
        'must_change_password' => false,
    ]);
    $operator->assignRole(UserRole::Operator->value);

    // 1. Register first mototaxi WITHOUT plate using VIN only
    $this->actingAs($operator)
        ->post('/vehicles', [
            'plate' => '',
            'vin' => 'md2a25bz8pwl00001',
            'engine_number' => '',
            'brand' => 'Bajaj',
            'model' => 'Torito RE 4T',
            'year' => 2025,
            'fuel_type' => FuelType::DualLpg->value,
            'current_odometer_km' => 150,
        ])
        ->assertRedirect('/vehicles');

    // 2. Register second mototaxi WITHOUT plate using engine_number only (multiple NULL plates allowed!)
    $this->actingAs($operator)
        ->post('/vehicles', [
            'plate' => null,
            'vin' => null,
            'engine_number' => 'azzwpl88002',
            'brand' => 'Bajaj',
            'model' => 'Maxima Z',
            'year' => 2025,
            'fuel_type' => FuelType::Gasoline->value,
            'current_odometer_km' => 20,
        ])
        ->assertRedirect('/vehicles');

    expect(Vehicle::query()->whereNull('plate')->count())->toBe(2)
        ->and(Vehicle::query()->where('vin', 'MD2A25BZ8PWL00001')->exists())->toBeTrue()
        ->and(Vehicle::query()->where('engine_number', 'AZZWPL88002')->exists())->toBeTrue();

    // 3. Reject mototaxi with NO plate, NO vin, and NO engine_number
    $this->actingAs($operator)
        ->post('/vehicles', [
            'plate' => '',
            'vin' => '',
            'engine_number' => '',
            'model' => 'Torito Crom',
            'fuel_type' => FuelType::Gasoline->value,
        ])
        ->assertSessionHasErrors('plate');

    // 4. Register mototaxi WITH plate normalized uppercase
    $this->actingAs($operator)
        ->post('/vehicles', [
            'plate' => ' b1a-901 ',
            'model' => 'Torito RE 4T',
            'fuel_type' => FuelType::DualCng->value,
        ])
        ->assertRedirect('/vehicles');

    expect(Vehicle::query()->where('plate', 'B1A-901')->exists())->toBeTrue();

    // 5. Reject duplicate plate (case-insensitive / whitespace normalized)
    $this->actingAs($operator)
        ->post('/vehicles', [
            'plate' => 'b1a-901',
            'model' => 'Torito RE 2T',
            'fuel_type' => FuelType::Gasoline->value,
        ])
        ->assertSessionHasErrors('plate');

    // 6. Database CHECK constraint also enforces at least one identifier
    $rawInvalidInsert = static function (): void {
        DB::table('vehicles')->insert([
            'plate' => null,
            'vin' => null,
            'engine_number' => null,
            'brand' => 'Bajaj',
            'model' => 'Torito RE 4T',
            'fuel_type' => 'gasoline',
            'current_odometer_km' => 0,
            'is_active' => true,
        ]);
    };

    expect($rawInvalidInsert)->toThrow(QueryException::class);
});

test('CA-03-04: transferring owner atomically closes previous vehicle_owners period and preserves history even after prior owner anonymization', function (): void {
    $branch = Branch::query()->where('code', 'SUC-01')->firstOrFail();
    $admin = User::factory()->create([
        'branch_id' => null,
        'must_change_password' => false,
    ]);
    $admin->assignRole(UserRole::GeneralAdmin->value);

    $ownerOne = Client::factory()->create(['full_name' => 'Propietario Inicial']);
    $ownerTwo = Client::factory()->create(['full_name' => 'Propietario Nuevo']);

    // Register vehicle with initial owner
    $this->actingAs($admin)
        ->withSession([
            ResolveBranchContext::SESSION_MODE_KEY => BranchContextMode::Branch->value,
            ResolveBranchContext::SESSION_BRANCH_ID_KEY => $branch->id,
        ])
        ->post('/vehicles', [
            'plate' => 'C2B-777',
            'vin' => 'MD2A25BZ8PWL77777',
            'model' => 'Maxima C',
            'fuel_type' => FuelType::DualLpg->value,
            'current_owner_id' => $ownerOne->id,
        ])
        ->assertRedirect('/vehicles');

    $vehicle = Vehicle::query()->where('plate', 'C2B-777')->firstOrFail();

    expect($vehicle->current_owner_id)->toBe($ownerOne->id)
        ->and(VehicleOwner::query()->where('vehicle_id', $vehicle->id)->where('is_current', true)->count())->toBe(1);

    // Transfer ownership atomically to ownerTwo
    $this->actingAs($admin)
        ->withSession([
            ResolveBranchContext::SESSION_MODE_KEY => BranchContextMode::Branch->value,
            ResolveBranchContext::SESSION_BRANCH_ID_KEY => $branch->id,
        ])
        ->post("/vehicles/{$vehicle->id}/transfer-owner", [
            'new_owner_id' => $ownerTwo->id,
            'notes' => 'Transferencia por compraventa notarial.',
        ])
        ->assertRedirect("/vehicles/{$vehicle->id}");

    $vehicle->refresh();
    $history = VehicleOwner::query()
        ->where('vehicle_id', $vehicle->id)
        ->orderBy('id')
        ->get();

    expect($vehicle->current_owner_id)->toBe($ownerTwo->id)
        ->and($history)->toHaveCount(2)
        ->and($history[0]->client_id)->toBe($ownerOne->id)
        ->and($history[0]->is_current)->toBeFalse()
        ->and($history[0]->ended_at)->not->toBeNull()
        ->and($history[1]->client_id)->toBe($ownerTwo->id)
        ->and($history[1]->is_current)->toBeTrue()
        ->and($history[1]->ended_at)->toBeNull();

    // Audit log recorded the transfer
    expect(ActivityLog::query()
        ->where('log_name', 'vehicles')
        ->where('event', 'owner_transferred')
        ->where('subject_id', $vehicle->id)
        ->exists())->toBeTrue();

    // Anonymize ownerOne and verify vehicle history remains intact on vehicles/show
    $this->actingAs($admin)
        ->post("/clients/{$ownerOne->id}/anonymize", [
            'reason' => 'Solicitud del antiguo titular.',
        ])
        ->assertRedirect('/clients');

    $this->actingAs($admin)
        ->get("/vehicles/{$vehicle->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('vehicles/show')
            ->where('vehicle.current_owner_id', $ownerTwo->id)
            ->has('ownershipHistory', 2)
            ->where('ownershipHistory.0.is_current', true)
            ->where('ownershipHistory.0.client_id', $ownerTwo->id)
            ->where('ownershipHistory.1.is_current', false)
            ->where('ownershipHistory.1.client_id', $ownerOne->id)
            ->where('ownershipHistory.1.client_anonymized', true)
        );
});

test('global operational view blocks vehicle creation, updates, and ownership transfers', function (): void {
    $ownerOne = Client::factory()->create();
    $ownerTwo = Client::factory()->create();
    $vehicle = Vehicle::factory()->create([
        'current_owner_id' => $ownerOne->id,
    ]);

    $admin = User::factory()->create([
        'branch_id' => null,
        'must_change_password' => false,
    ]);
    $admin->assignRole(UserRole::GeneralAdmin->value);

    $globalSession = [
        ResolveBranchContext::SESSION_MODE_KEY => BranchContextMode::GlobalOperational->value,
        ResolveBranchContext::SESSION_BRANCH_ID_KEY => null,
    ];

    $this->actingAs($admin)
        ->withSession($globalSession)
        ->get('/vehicles')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('vehicles/index')
            ->where('canCreate', false)
            ->where('canUpdate', false)
        );

    $this->actingAs($admin)
        ->withSession($globalSession)
        ->post('/vehicles', [
            'plate' => 'D9Z-111',
            'model' => 'Torito RE 4T',
            'fuel_type' => FuelType::Gasoline->value,
        ])
        ->assertForbidden();

    $this->actingAs($admin)
        ->withSession($globalSession)
        ->post("/vehicles/{$vehicle->id}/transfer-owner", [
            'new_owner_id' => $ownerTwo->id,
        ])
        ->assertForbidden();
});

test('Phase 03 realistic Peruvian demo seeders are idempotent and populate 2 branches, mechanics, clients, and Bajaj mototaxis with and without plate', function (): void {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    expect(Branch::query()->count())->toBe(2)
        ->and(Employee::query()->withoutBranchScope()->count())->toBe(4)
        ->and(Client::query()->count())->toBe(3)
        ->and(Vehicle::query()->count())->toBe(4)
        ->and(Vehicle::query()->whereNotNull('plate')->count())->toBe(2)
        ->and(Vehicle::query()->whereNull('plate')->count())->toBe(2)
        ->and(VehicleOwner::query()->where('is_current', true)->count())->toBe(4);
});
