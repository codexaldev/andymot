<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\CompanySetting;
use App\Models\DocumentSeries;
use App\Models\User;

test('CA-10-05: php artisan app:install is idempotent and resumable, and security headers + production-check work', function (): void {
    // Run installer twice in non-interactive mode
    $this->artisan('app:install', [
        '--business-name' => 'ANDY MOTORS E.I.R.L.',
        '--trade-name' => 'Andy Motors',
        '--ruc' => '20601234565',
        '--tax-regime' => 'RMT',
        '--branch-code' => 'SUC-01',
        '--branch-name' => 'Sede Principal',
        '--admin-email' => 'admin@andymotors.pe',
        '--admin-password' => 'AndyMotors#2026!',
        '--no-interaction' => true,
    ])->assertSuccessful();

    $this->artisan('app:install', [
        '--business-name' => 'OTRO NOMBRE IGNORADO',
        '--trade-name' => 'Otro Nombre',
        '--ruc' => '20601234565',
        '--branch-code' => 'SUC-01',
        '--admin-email' => 'admin@andymotors.pe',
        '--no-interaction' => true,
    ])->assertSuccessful();

    $admin = User::query()->where('email', 'admin@andymotors.pe')->firstOrFail();

    expect(CompanySetting::query()->count())->toBe(1)
        ->and(CompanySetting::query()->first()?->trade_name)->toBe('Andy Motors')
        ->and(Branch::query()->where('is_main', true)->count())->toBe(1)
        ->and(DocumentSeries::query()->withoutBranchScope()->count())->toBe(9)
        ->and($admin->hasRole(UserRole::GeneralAdmin->value))->toBeTrue()
        ->and($admin->must_change_password)->toBeTrue()
        ->and($admin->branch_id)->toBeNull();

    // Production check runs cleanly
    $this->artisan('app:production-check')->assertSuccessful();

    // Security headers present on web responses
    $this->get('/login')
        ->assertOk()
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
});
