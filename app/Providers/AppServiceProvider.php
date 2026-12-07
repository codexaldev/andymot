<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\CompanySetting;
use App\Models\TaxRate;
use App\Models\User;
use App\Policies\CompanySettingPolicy;
use App\Policies\TaxRatePolicy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureAuthorization();
    }

    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }

    protected function configureAuthorization(): void
    {
        Gate::policy(CompanySetting::class, CompanySettingPolicy::class);
        Gate::policy(TaxRate::class, TaxRatePolicy::class);

        // Temporary Phase 01 guards before Spatie RBAC activation in Phase 02.
        Gate::define('manage-company-settings', static fn (User $user): bool => $user->canManageCompanySettings());
        Gate::define('manage-tax-rates', static fn (User $user): bool => $user->canManageCompanySettings());
    }
}
