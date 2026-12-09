<?php

declare(strict_types=1);

use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\CompanySetting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Fortify\Fortify;
use PragmaRX\Google2FA\Google2FA;

test('general_admin in production without confirmed 2FA is redirected to 2FA setup until confirmed', function (): void {
    CompanySetting::factory()->create();
    $branch = Branch::factory()->main()->create();

    $adminWithout2fa = User::factory()->generalAdmin()->create();
    $adminWith2fa = User::factory()->generalAdmin()->withConfirmedTwoFactor()->create();
    $operatorWithout2fa = User::factory()->operator($branch)->create();

    $this->app->detectEnvironment(static fn (): string => 'production');

    // Admin without 2FA is forced to 2FA setup screen (CA-02-03)
    $this->actingAs($adminWithout2fa)
        ->get(route('dashboard'))
        ->assertRedirect(route('settings.two-factor.edit'));

    $this->actingAs($adminWithout2fa)
        ->get(route('settings.branches.index'))
        ->assertRedirect(route('settings.two-factor.edit'));

    // 2FA setup page itself remains accessible
    $this->actingAs($adminWithout2fa)
        ->get(route('settings.two-factor.edit'))
        ->assertOk();

    // Admin WITH confirmed 2FA accesses dashboard normally in production
    $this->actingAs($adminWith2fa)
        ->get(route('dashboard'))
        ->assertOk();

    // Non-admin role (operator) is not blocked by production admin-2FA middleware
    $this->actingAs($operatorWithout2fa)
        ->get(route('dashboard'))
        ->assertOk();
});

test('user can enable, confirm TOTP 2FA, and authenticate through Fortify 2FA challenge', function (): void {
    CompanySetting::factory()->create();
    Branch::factory()->main()->create();

    $admin = User::factory()->generalAdmin()->create([
        'email' => '2fa-admin@andymotors.pe',
        'password' => Hash::make('StrongPass#2026'),
    ]);

    // Confirm password first (Fortify confirmPassword: true)
    $this->actingAs($admin)
        ->post(route('password.confirm.store'), [
            'password' => 'StrongPass#2026',
        ])
        ->assertRedirect();

    // Enable 2FA
    $this->actingAs($admin)
        ->post(route('two-factor.enable'))
        ->assertRedirect();

    $admin->refresh();
    expect($admin->two_factor_secret)->not->toBeNull()
        ->and($admin->two_factor_confirmed_at)->toBeNull();

    // Confirm 2FA with valid TOTP generated from encrypted secret
    $plainSecret = (string) Fortify::currentEncrypter()->decrypt((string) $admin->two_factor_secret);
    $validOtp = (new Google2FA)->getCurrentOtp($plainSecret);

    $this->actingAs($admin)
        ->post(route('two-factor.confirm'), [
            'code' => $validOtp,
        ])
        ->assertRedirect();

    expect($admin->refresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();

    // Log out and sign in with a separate confirmed 2FA admin to verify live TOTP login challenge (avoiding same-window replay cache)
    $this->post(route('logout'))->assertRedirect('/login');

    $challengeSecret = (new Google2FA)->generateSecretKey();
    $challengeAdmin = User::factory()->generalAdmin()->withConfirmedTwoFactor($challengeSecret)->create([
        'email' => '2fa-login@andymotors.pe',
        'password' => Hash::make('StrongPass#2026'),
    ]);

    $this->post(route('login.store'), [
        'email' => '2fa-login@andymotors.pe',
        'password' => 'StrongPass#2026',
    ])->assertRedirect(route('two-factor.login'));

    $this->assertGuest();

    // Complete 2FA challenge with valid TOTP
    $loginOtp = (new Google2FA)->getCurrentOtp($challengeSecret);

    $this->post(route('two-factor.login.store'), [
        'code' => $loginOtp,
    ])->assertRedirect('/dashboard');

    $this->assertAuthenticatedAs($challengeAdmin);
});

test('artisan admin:reset-2fa disables 2FA for general_admin, revokes sessions, and writes audited log without secrets', function (): void {
    config(['session.driver' => 'database']);

    $branch = Branch::factory()->main()->create();
    $admin = User::factory()->generalAdmin()->withConfirmedTwoFactor('JBSWY3DPEHPK3PXP')->create([
        'email' => 'locked-admin@andymotors.pe',
    ]);
    $operator = User::factory()->operator($branch)->withConfirmedTwoFactor()->create([
        'email' => 'regular-op@andymotors.pe',
    ]);

    DB::table('sessions')->insert([
        'id' => 'locked-admin-session',
        'user_id' => $admin->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'Chrome',
        'payload' => base64_encode('test'),
        'last_activity' => now()->getTimestamp(),
    ]);

    // Rejects unknown email
    $this->artisan('admin:reset-2fa', ['email' => 'missing@andymotors.pe'])
        ->assertExitCode(1);

    // Rejects non-general_admin user
    $this->artisan('admin:reset-2fa', ['email' => 'regular-op@andymotors.pe'])
        ->assertExitCode(1);

    expect($operator->refresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();

    // Succeeds for general_admin
    $this->artisan('admin:reset-2fa', [
        'email' => 'locked-admin@andymotors.pe',
        '--reason' => 'Pérdida de teléfono corporativo',
    ])->assertExitCode(0);

    $admin->refresh();

    expect($admin->two_factor_secret)->toBeNull()
        ->and($admin->two_factor_recovery_codes)->toBeNull()
        ->and($admin->two_factor_confirmed_at)->toBeNull()
        ->and($admin->hasEnabledTwoFactorAuthentication())->toBeFalse()
        ->and(DB::table('sessions')->where('id', 'locked-admin-session')->exists())->toBeFalse();

    $auditEntry = ActivityLog::query()
        ->where('log_name', 'security')
        ->where('event', 'two_factor_reset_cli')
        ->where('subject_id', $admin->id)
        ->latest('id')
        ->first();

    expect($auditEntry)->not->toBeNull()
        ->and($auditEntry?->getExtraProperty('reason'))->toBe('Pérdida de teléfono corporativo')
        ->and(json_encode($auditEntry?->properties))->not->toContain('JBSWY3DPEHPK3PXP');
});
