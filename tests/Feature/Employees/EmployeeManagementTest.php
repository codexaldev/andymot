<?php

declare(strict_types=1);

use App\Enums\BranchContextMode;
use App\Enums\CommissionType;
use App\Enums\DocumentType;
use App\Enums\MechanicSpecialty;
use App\Enums\UserRole;
use App\Http\Middleware\ResolveBranchContext;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\User;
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

test('CA-03-01: mechanic operates without user_id and can optionally link and unlink an active user of the same branch', function (): void {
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

    $this->actingAs($manager)
        ->post('/employees', [
            'user_id' => null,
            'document_type' => DocumentType::Dni->value,
            'document_number' => '45821034',
            'full_name' => 'Carlos Quispe Huamán',
            'phone' => '+51987111222',
            'specialty' => MechanicSpecialty::Engine->value,
            'commission_type' => CommissionType::PercentageLabor->value,
            'commission_value' => '12.5',
            'is_active' => true,
        ])
        ->assertRedirect('/employees');

    $employee = Employee::query()->withoutBranchScope()->where('document_number', '45821034')->firstOrFail();

    expect($employee->user_id)->toBeNull()
        ->and($employee->branch_id)->toBe($branch->id)
        ->and($employee->commission_value)->toBe('12.5000');

    // Optionally link to a user in the same branch
    $this->actingAs($manager)
        ->put("/employees/{$employee->id}", [
            'user_id' => $operator->id,
            'document_type' => DocumentType::Dni->value,
            'document_number' => '45821034',
            'full_name' => 'Carlos Quispe Huamán',
            'phone' => '+51987111222',
            'specialty' => MechanicSpecialty::Engine->value,
            'commission_type' => CommissionType::FixedPerService->value,
            'commission_value' => '35.25',
            'is_active' => true,
        ])
        ->assertRedirect('/employees');

    $employee->refresh();

    expect($employee->user_id)->toBe($operator->id)
        ->and($employee->commission_type)->toBe(CommissionType::FixedPerService)
        ->and($employee->commission_value)->toBe('35.2500');

    // Unlink user back to null
    $this->actingAs($manager)
        ->put("/employees/{$employee->id}", [
            'user_id' => null,
            'document_type' => DocumentType::Dni->value,
            'document_number' => '45821034',
            'full_name' => 'Carlos Quispe Huamán',
            'phone' => '+51987111222',
            'specialty' => MechanicSpecialty::Engine->value,
            'commission_type' => CommissionType::None->value,
            'commission_value' => '99.00',
            'is_active' => true,
        ])
        ->assertRedirect('/employees');

    $employee->refresh();

    expect($employee->user_id)->toBeNull()
        ->and($employee->commission_value)->toBe('0.0000');
});

test('linking a user from another branch or an already linked user is rejected', function (): void {
    $branchA = Branch::query()->where('code', 'SUC-01')->firstOrFail();
    $branchB = Branch::query()->where('code', 'SUC-02')->firstOrFail();

    $managerA = User::factory()->create([
        'branch_id' => $branchA->id,
        'must_change_password' => false,
    ]);
    $managerA->assignRole(UserRole::BranchManager->value);

    $userBranchB = User::factory()->create([
        'branch_id' => $branchB->id,
        'must_change_password' => false,
    ]);
    $userBranchB->assignRole(UserRole::Operator->value);

    $userBranchA = User::factory()->create([
        'branch_id' => $branchA->id,
        'must_change_password' => false,
    ]);
    $userBranchA->assignRole(UserRole::Operator->value);

    // Reject cross-branch user linkage
    $this->actingAs($managerA)
        ->post('/employees', [
            'user_id' => $userBranchB->id,
            'document_type' => DocumentType::Dni->value,
            'document_number' => '41112222',
            'full_name' => 'Mecánico Prueba',
            'specialty' => MechanicSpecialty::General->value,
            'commission_type' => CommissionType::None->value,
            'commission_value' => '0',
        ])
        ->assertSessionHasErrors('user_id');

    // Create first mechanic linked to userBranchA
    Employee::factory()->create([
        'branch_id' => $branchA->id,
        'user_id' => $userBranchA->id,
        'document_number' => '41112223',
    ]);

    // Reject duplicate user linkage
    $this->actingAs($managerA)
        ->post('/employees', [
            'user_id' => $userBranchA->id,
            'document_type' => DocumentType::Dni->value,
            'document_number' => '41112224',
            'full_name' => 'Segundo Mecánico',
            'specialty' => MechanicSpecialty::Electrical->value,
            'commission_type' => CommissionType::None->value,
            'commission_value' => '0',
        ])
        ->assertSessionHasErrors('user_id');
});

test('employees are strictly isolated by branch and global view blocks operational writes', function (): void {
    $branchA = Branch::query()->where('code', 'SUC-01')->firstOrFail();
    $branchB = Branch::query()->where('code', 'SUC-02')->firstOrFail();

    $employeeA = Employee::factory()->create([
        'branch_id' => $branchA->id,
        'full_name' => 'Mecánico Sede Principal',
    ]);
    $employeeB = Employee::factory()->create([
        'branch_id' => $branchB->id,
        'full_name' => 'Mecánico Sede Norte',
    ]);

    $managerA = User::factory()->create([
        'branch_id' => $branchA->id,
        'must_change_password' => false,
    ]);
    $managerA->assignRole(UserRole::BranchManager->value);

    // Manager A only sees Branch A employees
    $this->actingAs($managerA)
        ->get('/employees')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('employees/index')
            ->has('employees', 1)
            ->where('employees.0.id', $employeeA->id)
        );

    // Manager A cannot update Branch B employee (BranchScope returns 404)
    $this->actingAs($managerA)
        ->put("/employees/{$employeeB->id}", [
            'document_type' => DocumentType::Dni->value,
            'document_number' => $employeeB->document_number,
            'full_name' => 'Intento Cross Branch',
            'specialty' => MechanicSpecialty::General->value,
            'commission_type' => CommissionType::None->value,
            'commission_value' => '0',
        ])
        ->assertNotFound();

    // General admin in Global Operational View sees both branches read-only and gets 403 on write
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
        ->get('/employees')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('employees/index')
            ->has('employees', 2)
            ->where('canManage', false)
        );

    $this->actingAs($admin)
        ->withSession([
            ResolveBranchContext::SESSION_MODE_KEY => BranchContextMode::GlobalOperational->value,
            ResolveBranchContext::SESSION_BRANCH_ID_KEY => null,
        ])
        ->post('/employees', [
            'document_type' => DocumentType::Dni->value,
            'document_number' => '47778888',
            'full_name' => 'Bloqueado en Global',
            'specialty' => MechanicSpecialty::General->value,
            'commission_type' => CommissionType::None->value,
            'commission_value' => '0',
        ])
        ->assertForbidden();
});

test('operator cannot view mechanic commission data or manage employees, and percentage over 100 is rejected', function (): void {
    $branch = Branch::query()->where('code', 'SUC-01')->firstOrFail();

    Employee::factory()->create([
        'branch_id' => $branch->id,
        'commission_type' => CommissionType::PercentageLabor,
        'commission_value' => '18.0000',
    ]);

    $operator = User::factory()->create([
        'branch_id' => $branch->id,
        'must_change_password' => false,
    ]);
    $operator->assignRole(UserRole::Operator->value);

    $this->actingAs($operator)
        ->get('/employees')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('employees/index')
            ->where('canManage', false)
            ->where('canViewCompensation', false)
            ->where('employees.0.commission_type', null)
            ->where('employees.0.commission_value', null)
        );

    $this->actingAs($operator)
        ->post('/employees', [
            'document_type' => DocumentType::Dni->value,
            'document_number' => '45556666',
            'full_name' => 'Sin Permiso',
            'specialty' => MechanicSpecialty::General->value,
            'commission_type' => CommissionType::None->value,
            'commission_value' => '0',
        ])
        ->assertForbidden();

    $manager = User::factory()->create([
        'branch_id' => $branch->id,
        'must_change_password' => false,
    ]);
    $manager->assignRole(UserRole::BranchManager->value);

    $this->actingAs($manager)
        ->post('/employees', [
            'document_type' => DocumentType::Dni->value,
            'document_number' => '45556667',
            'full_name' => 'Comisión Excesiva',
            'specialty' => MechanicSpecialty::Engine->value,
            'commission_type' => CommissionType::PercentageLabor->value,
            'commission_value' => '105.00',
        ])
        ->assertSessionHasErrors('commission_value');
});

test('employees database CHECK constraints reject invalid specialty or negative commission value', function (): void {
    $branch = Branch::query()->where('code', 'SUC-01')->firstOrFail();

    $invalidInsert = static function () use ($branch): void {
        DB::table('employees')->insert([
            'branch_id' => $branch->id,
            'document_type' => 'dni',
            'document_number' => '48889999',
            'full_name' => 'DB Check Fail',
            'specialty' => 'engine',
            'commission_type' => 'fixed_per_service',
            'commission_value' => '-5.0000',
            'is_active' => true,
        ]);
    };

    expect($invalidInsert)->toThrow(QueryException::class);
});
