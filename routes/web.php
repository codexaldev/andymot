<?php

declare(strict_types=1);

use App\Http\Controllers\Auth\ForcePasswordChangeController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Settings\ActiveSessionController;
use App\Http\Controllers\Settings\CompanySettingController;
use App\Http\Controllers\Settings\PasswordController;
use App\Http\Controllers\Settings\TaxRateController;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', static function (Request $request): RedirectResponse {
    if ($request->user() !== null) {
        return redirect()->route('dashboard');
    }

    return redirect()->route('login');
})->name('home');

Route::middleware(['auth', 'active'])->group(function (): void {
    Route::get('/password/change', [ForcePasswordChangeController::class, 'edit'])
        ->name('password.force.edit');
    Route::put('/password/change', [ForcePasswordChangeController::class, 'update'])
        ->name('password.force.update');

    Route::middleware(['password.changed'])->group(function (): void {
        Route::get('/dashboard', DashboardController::class)->name('dashboard');

        Route::prefix('settings')->name('settings.')->group(function (): void {
            Route::get('/password', [PasswordController::class, 'edit'])->name('password.edit');
            Route::put('/password', [PasswordController::class, 'update'])->name('password.update');

            Route::get('/sessions', [ActiveSessionController::class, 'index'])->name('sessions.index');
            Route::delete('/sessions', [ActiveSessionController::class, 'destroyOthers'])->name('sessions.destroy-others');
            Route::delete('/sessions/{sessionId}', [ActiveSessionController::class, 'destroy'])->name('sessions.destroy');

            Route::middleware(['can:manage-company-settings'])->group(function (): void {
                Route::get('/company', [CompanySettingController::class, 'edit'])->name('company.edit');
                Route::put('/company', [CompanySettingController::class, 'update'])->name('company.update');
                Route::post('/company/logo', [CompanySettingController::class, 'updateLogo'])->name('company.logo.update');
                Route::delete('/company/logo', [CompanySettingController::class, 'destroyLogo'])->name('company.logo.destroy');
            });

            Route::middleware(['can:manage-tax-rates'])->group(function (): void {
                Route::post('/tax-rates', [TaxRateController::class, 'store'])->name('tax-rates.store');
                Route::put('/tax-rates/{taxRate}', [TaxRateController::class, 'update'])->name('tax-rates.update');
            });
        });
    });
});
