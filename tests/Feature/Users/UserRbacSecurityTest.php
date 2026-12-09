<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

test('branch_manager anti-escalation prevents creating admins/managers, cross-branch edits, or self-role changes', function (): void {
    $branchA = Branch::factory()->main()->create();
    $branchB = Branch::factory()->create(['code' => 'SUC-B']);

    $admin = User::factory()->generalAdmin()->create();
    $managerA = User::factory()->branchManager($branchA)->create();
    $otherManagerA = User::factory()->branchManager($branchA)->create();
    $operatorA = User::factory()->operator($branchA)->create();
    $operatorB = User::factory()->operator($branchB)->create();

    // Manager A only sees users from Branch A (excluding general_admin and Branch B)
    $this->actingAs($managerA)
        ->get(route('settings.users.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('settings/users')
            ->where('assignableRoles', ['seller', 'mechanic', 'cashier', 'accountant'])
            ->has('users', 3), // managerA, otherManagerA, operatorA
        );

    // Manager A CAN create seller/mechanic/cashier/accountant in Branch A
    $this->actingAs($managerA)
        ->post(route('settings.users.store'), [
            'name' => 'Vendedor Nuevo',
            'email' => 'nuevo-op@andymotors.pe',
            'password' => 'SecretPass123!',
            'password_confirmation' => 'SecretPass123!',
            'role' => UserRole::Seller->value,
            'branch_id' => $branchA->id,
        ])
        ->assertRedirect(route('settings.users.index'));

    $createdOp = User::query()->where('email', 'nuevo-op@andymotors.pe')->firstOrFail();
    expect($createdOp->hasRole(UserRole::Seller->value))->toBeTrue()
        ->and($createdOp->branch_id)->toBe($branchA->id)
        ->and($createdOp->must_change_password)->toBeTrue();

    // Manager A CANNOT create general_admin or branch_manager (403)
    $this->actingAs($managerA)
        ->post(route('settings.users.store'), [
            'name' => 'Escalada Admin',
            'email' => 'escalada-admin@andymotors.pe',
            'password' => 'SecretPass123!',
            'password_confirmation' => 'SecretPass123!',
            'role' => UserRole::GeneralAdmin->value,
            'branch_id' => null,
        ])
        ->assertForbidden();

    $this->actingAs($managerA)
        ->post(route('settings.users.store'), [
            'name' => 'Escalada Manager',
            'email' => 'escalada-mgr@andymotors.pe',
            'password' => 'SecretPass123!',
            'password_confirmation' => 'SecretPass123!',
            'role' => UserRole::BranchManager->value,
            'branch_id' => $branchA->id,
        ])
        ->assertForbidden();

    // Manager A CANNOT create user in Branch B or global (branch_id = null)
    $this->actingAs($managerA)
        ->post(route('settings.users.store'), [
            'name' => 'Cruce Sucursal',
            'email' => 'cruce@andymotors.pe',
            'password' => 'SecretPass123!',
            'password_confirmation' => 'SecretPass123!',
            'role' => UserRole::Operator->value,
            'branch_id' => $branchB->id,
        ])
        ->assertForbidden();

    $this->actingAs($managerA)
        ->post(route('settings.users.store'), [
            'name' => 'Contador Global No Autorizado',
            'email' => 'global-acc@andymotors.pe',
            'password' => 'SecretPass123!',
            'password_confirmation' => 'SecretPass123!',
            'role' => UserRole::Accountant->value,
            'branch_id' => null,
        ])
        ->assertForbidden();

    // Manager A CANNOT edit general_admin, another branch_manager, Branch B operator, or self
    $this->actingAs($managerA)
        ->put(route('settings.users.update', $admin), [
            'name' => 'Tampered Admin',
            'email' => $admin->email,
            'role' => UserRole::Operator->value,
            'branch_id' => $branchA->id,
        ])
        ->assertForbidden();

    $this->actingAs($managerA)
        ->put(route('settings.users.update', $otherManagerA), [
            'name' => 'Tampered Mgr',
            'email' => $otherManagerA->email,
            'role' => UserRole::Operator->value,
            'branch_id' => $branchA->id,
        ])
        ->assertForbidden();

    $this->actingAs($managerA)
        ->put(route('settings.users.update', $operatorB), [
            'name' => 'Cross Branch Op',
            'email' => $operatorB->email,
            'role' => UserRole::Operator->value,
            'branch_id' => $branchA->id,
        ])
        ->assertForbidden();

    $this->actingAs($managerA)
        ->put(route('settings.users.update', $managerA), [
            'name' => 'Self Escalate',
            'email' => $managerA->email,
            'role' => UserRole::GeneralAdmin->value,
            'branch_id' => null,
        ])
        ->assertForbidden();

    // Manager A CANNOT promote Branch A operator to branch_manager or general_admin
    $this->actingAs($managerA)
        ->put(route('settings.users.update', $operatorA), [
            'name' => $operatorA->name,
            'email' => $operatorA->email,
            'role' => UserRole::BranchManager->value,
            'branch_id' => $branchA->id,
        ])
        ->assertForbidden();

    expect($operatorA->refresh()->hasRole(UserRole::Operator->value))->toBeTrue();
});

test('last active general_admin cannot be deactivated or downgraded and deactivation revokes sessions when another admin exists', function (): void {
    config(['session.driver' => 'database']);

    $branch = Branch::factory()->main()->create();
    $soleAdmin = User::factory()->generalAdmin()->create();

    // Cannot downgrade sole active general_admin to branch_manager
    $this->actingAs($soleAdmin)
        ->put(route('settings.users.update', $soleAdmin), [
            'name' => $soleAdmin->name,
            'email' => $soleAdmin->email,
            'role' => UserRole::BranchManager->value,
            'branch_id' => $branch->id,
            'is_active' => true,
        ])
        ->assertSessionHasErrors('role');

    expect($soleAdmin->refresh()->isGeneralAdmin())->toBeTrue();

    // Create a second general_admin -> now first can be deactivated by second, revoking sessions
    $secondAdmin = User::factory()->generalAdmin()->create();

    DB::table('sessions')->insert([
        'id' => 'admin-active-session',
        'user_id' => $soleAdmin->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'TestBrowser',
        'payload' => base64_encode('data'),
        'last_activity' => now()->getTimestamp(),
    ]);

    $this->actingAs($secondAdmin)
        ->patch(route('settings.users.toggle-status', $soleAdmin))
        ->assertRedirect(route('settings.users.index'));

    expect($soleAdmin->refresh()->is_active)->toBeFalse()
        ->and(DB::table('sessions')->where('id', 'admin-active-session')->exists())->toBeFalse();

    // Now $secondAdmin is the sole active general_admin -> cannot downgrade self either
    $this->actingAs($secondAdmin)
        ->put(route('settings.users.update', $secondAdmin), [
            'name' => $secondAdmin->name,
            'email' => $secondAdmin->email,
            'role' => UserRole::Operator->value,
            'branch_id' => $branch->id,
            'is_active' => true,
        ])
        ->assertSessionHasErrors('role');

    expect($secondAdmin->refresh()->isGeneralAdmin())->toBeTrue();
});

test('role discount limits and costs visibility follow RBAC rules', function (): void {
    $branch = Branch::factory()->main()->create();

    $admin = User::factory()->generalAdmin()->create();
    $manager = User::factory()->branchManager($branch)->create();
    $operator = User::factory()->operator($branch)->create();
    $accountant = User::factory()->accountant()->create();

    expect($admin->maxDiscountPercent())->toBe('100.0000')
        ->and($manager->maxDiscountPercent())->toBe('15.0000')
        ->and($operator->maxDiscountPercent())->toBe('5.0000')
        ->and($accountant->maxDiscountPercent())->toBe('0.0000')
        ->and($operator->can('costs.view'))->toBeFalse()
        ->and($manager->can('costs.view'))->toBeTrue()
        ->and($accountant->can('costs.view'))->toBeTrue()
        ->and($admin->can('costs.view'))->toBeTrue();
});
