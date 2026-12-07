<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    config(['session.driver' => 'database']);
});

test('authenticated user can view active database sessions and revoke another device', function (): void {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();

    DB::table('sessions')->insert([
        [
            'id' => 'device-session-own',
            'user_id' => $user->id,
            'ip_address' => '192.168.1.50',
            'user_agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/130.0.0.0',
            'payload' => base64_encode('test'),
            'last_activity' => now()->subMinutes(5)->getTimestamp(),
        ],
        [
            'id' => 'device-session-foreign',
            'user_id' => $otherUser->id,
            'ip_address' => '10.0.0.10',
            'user_agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X) Safari/605.1',
            'payload' => base64_encode('test'),
            'last_activity' => now()->subMinutes(2)->getTimestamp(),
        ],
    ]);

    $this->actingAs($user)
        ->get(route('settings.sessions.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('settings/sessions')
            ->where('sessionDriver', 'database')
            ->has('sessions', 1)
            ->where('sessions.0.id', 'device-session-own')
            ->where('sessions.0.browser', 'Google Chrome')
            ->where('sessions.0.platform', 'Windows'),
        );

    // Revoking own other session deletes it
    $this->actingAs($user)
        ->delete(route('settings.sessions.destroy', 'device-session-own'))
        ->assertRedirect(route('settings.sessions.index'))
        ->assertSessionHas('success');

    expect(DB::table('sessions')->where('id', 'device-session-own')->exists())->toBeFalse();

    // Attempting to revoke another user's session does not affect it
    $this->actingAs($user)
        ->delete(route('settings.sessions.destroy', 'device-session-foreign'))
        ->assertRedirect(route('settings.sessions.index'))
        ->assertSessionHas('error');

    expect(DB::table('sessions')->where('id', 'device-session-foreign')->exists())->toBeTrue();
});

test('authenticated user can revoke all other sessions after confirming password', function (): void {
    $user = User::factory()->create([
        'password' => Hash::make('CurrentPass123!'),
    ]);

    DB::table('sessions')->insert([
        [
            'id' => 'other-device-1',
            'user_id' => $user->id,
            'ip_address' => '192.168.1.20',
            'user_agent' => 'Mozilla/5.0 (Android 14) Chrome/130.0.0.0',
            'payload' => base64_encode('test'),
            'last_activity' => now()->subMinutes(10)->getTimestamp(),
        ],
        [
            'id' => 'other-device-2',
            'user_id' => $user->id,
            'ip_address' => '192.168.1.21',
            'user_agent' => 'Mozilla/5.0 (Linux) Firefox/131.0',
            'payload' => base64_encode('test'),
            'last_activity' => now()->subMinutes(3)->getTimestamp(),
        ],
    ]);

    // Wrong password rejected
    $this->actingAs($user)
        ->delete(route('settings.sessions.destroy-others'), [
            'current_password' => 'WrongPass!',
        ])
        ->assertSessionHasErrors('current_password');

    expect(DB::table('sessions')->whereIn('id', ['other-device-1', 'other-device-2'])->count())->toBe(2);

    // Valid password revokes all other sessions
    $this->actingAs($user)
        ->delete(route('settings.sessions.destroy-others'), [
            'current_password' => 'CurrentPass123!',
        ])
        ->assertRedirect(route('settings.sessions.index'))
        ->assertSessionHas('success');

    expect(DB::table('sessions')->whereIn('id', ['other-device-1', 'other-device-2'])->count())->toBe(0);
});
