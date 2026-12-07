<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

final class BootstrapAdminSeeder extends Seeder
{
    public function run(): void
    {
        RolesAndPermissionsSeeder::seedRolesAndPermissions();

        $email = Str::lower((string) config('codexal.bootstrap_admin.email', 'admin@codexal.local'));
        $existing = User::query()->where('email', $email)->first();

        if ($existing instanceof User) {
            if (! $existing->hasRole(UserRole::GeneralAdmin->value)) {
                $existing->syncRoles([UserRole::GeneralAdmin->value]);
            }

            return;
        }

        $configuredPassword = config('codexal.bootstrap_admin.password');
        $password = is_string($configuredPassword) && $configuredPassword !== ''
            ? $configuredPassword
            : null;

        if ($password === null) {
            if (app()->isProduction()) {
                throw new RuntimeException(
                    'CODEXAL_BOOTSTRAP_ADMIN_PASSWORD must be configured before seeding in production.',
                );
            }

            $password = 'Codexal#2026!';
        }

        $admin = User::query()->create([
            'branch_id' => null,
            'name' => (string) config('codexal.bootstrap_admin.name', 'Administrador General'),
            'email' => $email,
            'email_verified_at' => now(),
            'password' => Hash::make($password),
            'is_active' => true,
            'must_change_password' => true,
            'password_changed_at' => null,
        ]);

        $admin->syncRoles([UserRole::GeneralAdmin->value]);
    }
}
