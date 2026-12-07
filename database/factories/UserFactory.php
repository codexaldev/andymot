<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\RecoveryCode;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'branch_id' => null,
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'is_active' => true,
            'must_change_password' => false,
            'password_changed_at' => now(),
        ];
    }

    public function unverified(): static
    {
        return $this->state(fn (array $attributes): array => [
            'email_verified_at' => null,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_active' => false,
        ]);
    }

    public function mustChangePassword(): static
    {
        return $this->state(fn (array $attributes): array => [
            'must_change_password' => true,
            'password_changed_at' => null,
        ]);
    }

    public function generalAdmin(): static
    {
        return $this->state(fn (array $attributes): array => [
            'branch_id' => null,
            'is_active' => true,
        ])->afterCreating(static function (User $user): void {
            RolesAndPermissionsSeeder::seedRolesAndPermissions();
            $user->syncRoles([UserRole::GeneralAdmin->value]);
        });
    }

    public function branchManager(?Branch $branch = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'branch_id' => $branch instanceof Branch ? $branch->id : Branch::factory(),
            'is_active' => true,
        ])->afterCreating(static function (User $user): void {
            RolesAndPermissionsSeeder::seedRolesAndPermissions();
            $user->syncRoles([UserRole::BranchManager->value]);
        });
    }

    public function operator(?Branch $branch = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'branch_id' => $branch instanceof Branch ? $branch->id : Branch::factory(),
            'is_active' => true,
        ])->afterCreating(static function (User $user): void {
            RolesAndPermissionsSeeder::seedRolesAndPermissions();
            $user->syncRoles([UserRole::Operator->value]);
        });
    }

    public function accountant(?Branch $branch = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'branch_id' => $branch?->id,
            'is_active' => true,
        ])->afterCreating(static function (User $user): void {
            RolesAndPermissionsSeeder::seedRolesAndPermissions();
            $user->syncRoles([UserRole::Accountant->value]);
        });
    }

    public function withConfirmedTwoFactor(?string $plainSecret = null): static
    {
        return $this->state(function (array $attributes) use ($plainSecret): array {
            $secret = $plainSecret ?? app(TwoFactorAuthenticationProvider::class)->generateSecretKey();
            $recoveryCodes = [];
            for ($i = 0; $i < 8; $i++) {
                $recoveryCodes[] = RecoveryCode::generate();
            }

            return [
                'two_factor_secret' => Fortify::currentEncrypter()->encrypt($secret),
                'two_factor_recovery_codes' => Fortify::currentEncrypter()->encrypt((string) json_encode($recoveryCodes)),
                'two_factor_confirmed_at' => now(),
            ];
        });
    }
}
