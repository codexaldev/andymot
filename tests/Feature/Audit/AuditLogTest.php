<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia;

test('audit log records users, roles, branches, and login events without leaking any secrets', function (): void {
    $branch = Branch::factory()->main()->create();
    $admin = User::factory()->generalAdmin()->create([
        'email' => 'audit-admin@andymotors.pe',
        'password' => Hash::make('SuperSecretPassword#999'),
    ]);

    // 1. Failed login (must NOT log attempted password)
    $this->from('/login')->post('/login', [
        'email' => 'audit-admin@andymotors.pe',
        'password' => 'WrongAttemptedSecret#777',
    ]);

    // 2. Successful login
    $this->post('/login', [
        'email' => 'audit-admin@andymotors.pe',
        'password' => 'SuperSecretPassword#999',
    ])->assertRedirect('/dashboard');

    // 3. Branch creation & update
    $this->actingAs($admin)
        ->post(route('settings.branches.store'), [
            'code' => 'SUC-AUD',
            'name' => 'Sucursal Auditoría',
            'address' => 'Av. Lima 100',
            'sunat_establishment_code' => '0002',
        ])
        ->assertRedirect();

    // 4. User creation & role change
    $this->actingAs($admin)
        ->post(route('settings.users.store'), [
            'name' => 'Usuario Auditado',
            'email' => 'audited-user@andymotors.pe',
            'password' => 'InitialUserSecret#888',
            'password_confirmation' => 'InitialUserSecret#888',
            'role' => UserRole::Operator->value,
            'branch_id' => $branch->id,
        ])
        ->assertRedirect();

    $createdUser = User::query()->where('email', 'audited-user@andymotors.pe')->firstOrFail();

    $this->actingAs($admin)
        ->put(route('settings.users.update', $createdUser), [
            'name' => 'Usuario Auditado Actualizado',
            'email' => $createdUser->email,
            'role' => UserRole::Accountant->value,
            'branch_id' => $branch->id,
            'is_active' => true,
        ])
        ->assertRedirect();

    // Verify expected audit events exist
    expect(ActivityLog::query()->where('log_name', 'auth')->where('event', 'login_failed')->exists())->toBeTrue()
        ->and(ActivityLog::query()->where('log_name', 'auth')->where('event', 'login_succeeded')->exists())->toBeTrue()
        ->and(ActivityLog::query()->where('log_name', 'branches')->where('event', 'created')->exists())->toBeTrue()
        ->and(ActivityLog::query()->where('log_name', 'users')->where('event', 'created')->exists())->toBeTrue()
        ->and(ActivityLog::query()->where('log_name', 'rbac')->where('event', 'role_assigned')->exists())->toBeTrue()
        ->and(ActivityLog::query()->where('log_name', 'rbac')->where('event', 'role_changed')->exists())->toBeTrue();

    // Verify ZERO secrets appear in ANY activity log entry (CA-02-04)
    $allSerialized = ActivityLog::query()->get()->map(static fn (ActivityLog $a): string => json_encode([
        'description' => $a->description,
        'properties' => $a->properties?->toArray() ?? [],
    ]) ?: '')->implode("\n");

    expect($allSerialized)
        ->not->toContain('SuperSecretPassword#999')
        ->not->toContain('WrongAttemptedSecret#777')
        ->not->toContain('InitialUserSecret#888')
        ->not->toContain('"password"')
        ->not->toContain('"remember_token"')
        ->not->toContain('"two_factor_secret"')
        ->not->toContain('"two_factor_recovery_codes"');
});

test('audit log screen is exclusive to general_admin and supports filtering', function (): void {
    $branch = Branch::factory()->main()->create();
    $admin = User::factory()->generalAdmin()->create();
    $manager = User::factory()->branchManager($branch)->create();
    $operator = User::factory()->operator($branch)->create();
    $accountant = User::factory()->accountant()->create();

    foreach ([$manager, $operator, $accountant] as $nonAdmin) {
        $this->actingAs($nonAdmin)
            ->get(route('settings.audit-log.index'))
            ->assertForbidden();
    }

    $this->actingAs($admin)
        ->get(route('settings.audit-log.index', ['log_name' => 'users']))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('settings/audit-log')
            ->where('filters.log_name', 'users')
            ->has('logs.data'),
        );
});
