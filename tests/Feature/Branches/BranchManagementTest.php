<?php

declare(strict_types=1);

use App\Models\Branch;
use App\Models\User;

test('only general admin can manage branches', function (): void {
    $mainBranch = Branch::factory()->main()->create();
    $manager = User::factory()->branchManager($mainBranch)->create();
    $operator = User::factory()->operator($mainBranch)->create();
    $accountant = User::factory()->accountant()->create();

    foreach ([$manager, $operator, $accountant] as $user) {
        $this->actingAs($user)->get(route('settings.branches.index'))->assertForbidden();
        $this->actingAs($user)->post(route('settings.branches.store'), [
            'code' => 'SUC-99',
            'name' => 'No autorizada',
            'address' => 'Av. Falsa 123',
            'sunat_establishment_code' => '0009',
        ])->assertForbidden();
    }
});

test('general admin creates and updates branches validating SUNAT establishment code and 6-digit UBIGEO', function (): void {
    $admin = User::factory()->generalAdmin()->create();
    $main = Branch::factory()->main()->create();

    // Invalid UBIGEO and establishment code rejected
    $this->actingAs($admin)
        ->post(route('settings.branches.store'), [
            'code' => 'SUC-02',
            'name' => 'Sede Sur',
            'address' => 'Av. Sur 456',
            'ubigeo' => '1501',
            'sunat_establishment_code' => '12',
        ])
        ->assertSessionHasErrors(['ubigeo', 'sunat_establishment_code']);

    // Valid creation succeeds
    $this->actingAs($admin)
        ->post(route('settings.branches.store'), [
            'code' => 'suc-02',
            'name' => 'Sede Sur',
            'address' => 'Av. Sur 456',
            'fiscal_address' => 'Av. Sur 456, Lima',
            'ubigeo' => '150130',
            'sunat_establishment_code' => '0001',
            'phone' => '+51 912 345 678',
            'is_main' => false,
            'is_active' => true,
        ])
        ->assertRedirect(route('settings.branches.index'))
        ->assertSessionHas('success');

    $branch = Branch::query()->where('code', 'SUC-02')->firstOrFail();

    expect($branch->ubigeo)->toBe('150130')
        ->and($branch->sunat_establishment_code)->toBe('0001')
        ->and($branch->is_main)->toBeFalse();

    // Cannot deactivate main branch while marked main
    $this->actingAs($admin)
        ->put(route('settings.branches.update', $main), [
            'code' => $main->code,
            'name' => $main->name,
            'address' => $main->address,
            'sunat_establishment_code' => $main->sunat_establishment_code,
            'is_main' => true,
            'is_active' => false,
        ])
        ->assertSessionHasErrors('is_active');

    // Promoting SUC-02 to main transfers main flag cleanly
    $this->actingAs($admin)
        ->put(route('settings.branches.update', $branch), [
            'code' => $branch->code,
            'name' => 'Sede Sur Principal',
            'address' => $branch->address,
            'fiscal_address' => $branch->fiscal_address,
            'ubigeo' => $branch->ubigeo,
            'sunat_establishment_code' => '0001',
            'is_main' => true,
            'is_active' => true,
        ])
        ->assertRedirect(route('settings.branches.index'));

    expect($branch->refresh()->is_main)->toBeTrue()
        ->and($main->refresh()->is_main)->toBeFalse();
});
