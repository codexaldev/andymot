<?php

declare(strict_types=1);

namespace App\Providers;

use App\Actions\Fortify\UpdateUserPassword;
use App\Http\Responses\LoginResponse;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse as TwoFactorLoginResponseContract;
use Laravel\Fortify\Fortify;

final class FortifyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(LoginResponseContract::class, LoginResponse::class);
        $this->app->singleton(TwoFactorLoginResponseContract::class, LoginResponse::class);
    }

    public function boot(): void
    {
        Fortify::loginView(static fn (): InertiaResponse => Inertia::render('auth/login'));
        Fortify::twoFactorChallengeView(static fn (): InertiaResponse => Inertia::render('auth/two-factor-challenge'));
        Fortify::confirmPasswordView(static fn (): InertiaResponse => Inertia::render('auth/confirm-password'));

        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);

        Fortify::authenticateUsing(static function (Request $request): ?User {
            $email = Str::lower((string) $request->string(Fortify::username())->trim());
            $password = (string) $request->string('password');

            $user = User::query()
                ->where('email', $email)
                ->first();

            if (! $user instanceof User || ! Hash::check($password, $user->password)) {
                return null;
            }

            if (! $user->is_active) {
                throw ValidationException::withMessages([
                    Fortify::username() => [__('auth.inactive')],
                ]);
            }

            if ($user->branch_id !== null) {
                $branchActive = Branch::query()
                    ->whereKey($user->branch_id)
                    ->where('is_active', true)
                    ->exists();

                if (! $branchActive) {
                    throw ValidationException::withMessages([
                        Fortify::username() => [__('auth.branch_inactive')],
                    ]);
                }
            }

            return $user;
        });

        RateLimiter::for('login', static function (Request $request): Limit {
            $email = Str::transliterate(Str::lower((string) $request->string(Fortify::username())->trim()));
            $throttleKey = $email.'|'.((string) $request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });

        RateLimiter::for('two-factor', static function (Request $request): Limit {
            $loginId = $request->session()->get('login.id');
            $key = is_scalar($loginId) ? (string) $loginId : (string) $request->ip();

            return Limit::perMinute(5)->by($key);
        });
    }
}
