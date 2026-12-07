<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

test('public registration routes are disabled', function (): void {
    $this->get('/register')->assertNotFound();

    $this->post('/register', [
        'name' => 'Unauthorized User',
        'email' => 'intruder@example.com',
        'password' => 'Secret1234!',
        'password_confirmation' => 'Secret1234!',
    ])->assertNotFound();

    expect(User::query()->where('email', 'intruder@example.com')->exists())->toBeFalse();
});

test('active user can sign in and sign out', function (): void {
    $user = User::factory()->create([
        'email' => 'operator@andymotors.pe',
        'password' => Hash::make('ValidPass123!'),
    ]);

    $this->post('/login', [
        'email' => 'operator@andymotors.pe',
        'password' => 'ValidPass123!',
    ])->assertRedirect('/dashboard');

    $this->assertAuthenticatedAs($user);

    $this->post('/logout')->assertRedirect('/login');
    $this->assertGuest();
});

test('login enforces rate limiting after 5 failed attempts', function (): void {
    $email = 'throttled@andymotors.pe';
    User::factory()->create([
        'email' => $email,
        'password' => Hash::make('CorrectPass123!'),
    ]);

    RateLimiter::clear($email.'|127.0.0.1');

    for ($attempt = 1; $attempt <= 5; $attempt++) {
        $this->from('/login')
            ->post('/login', [
                'email' => $email,
                'password' => 'WrongPassword!',
            ])
            ->assertRedirect('/login')
            ->assertSessionHasErrors('email');
    }

    $this->from('/login')
        ->post('/login', [
            'email' => $email,
            'password' => 'WrongPassword!',
        ])
        ->assertStatus(429);
});

test('inactive user cannot authenticate and deactivated active session is terminated', function (): void {
    $inactiveUser = User::factory()->inactive()->create([
        'email' => 'inactive@andymotors.pe',
        'password' => Hash::make('ValidPass123!'),
    ]);

    $this->from('/login')
        ->post('/login', [
            'email' => 'inactive@andymotors.pe',
            'password' => 'ValidPass123!',
        ])
        ->assertRedirect('/login')
        ->assertSessionHasErrors('email');

    $this->assertGuest();

    // If user is deactivated while holding a session, middleware forces logout
    $this->actingAs($inactiveUser)
        ->get(route('dashboard'))
        ->assertRedirect(route('login'));

    $this->assertGuest();
});

test('user with must_change_password is forced to update password before accessing system', function (): void {
    $admin = User::factory()->bootstrapAdmin()->mustChangePassword()->create([
        'password' => Hash::make('InitialPass123!'),
    ]);

    $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertRedirect(route('password.force.edit'));

    $this->actingAs($admin)
        ->get(route('settings.company.edit'))
        ->assertRedirect(route('password.force.edit'));

    // Reject reusing the exact same password
    $this->actingAs($admin)
        ->put(route('password.force.update'), [
            'current_password' => 'InitialPass123!',
            'password' => 'InitialPass123!',
            'password_confirmation' => 'InitialPass123!',
        ])
        ->assertSessionHasErrors('password');

    // Accept strong new password
    $this->actingAs($admin)
        ->put(route('password.force.update'), [
            'current_password' => 'InitialPass123!',
            'password' => 'NewSecurePass#2026',
            'password_confirmation' => 'NewSecurePass#2026',
        ])
        ->assertRedirect(route('dashboard'));

    $admin->refresh();

    expect($admin->must_change_password)->toBeFalse()
        ->and($admin->password_changed_at)->not->toBeNull()
        ->and(Hash::check('NewSecurePass#2026', $admin->password))->toBeTrue();

    $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertOk();
});
