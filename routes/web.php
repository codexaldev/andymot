<?php

declare(strict_types=1);

use App\Http\Controllers\Auth\ForcePasswordChangeController;
use App\Http\Controllers\BranchContextController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Fiscal\FiscalOverviewController;
use App\Http\Controllers\Settings\ActiveSessionController;
use App\Http\Controllers\Settings\AuditLogController;
use App\Http\Controllers\Settings\BranchController;
use App\Http\Controllers\Settings\CompanySettingController;
use App\Http\Controllers\Settings\PasswordController;
use App\Http\Controllers\Settings\TaxRateController;
use App\Http\Controllers\Settings\TwoFactorController;
use App\Http\Controllers\Settings\UserController;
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

    Route::middleware(['password.changed', 'branch.context', 'two-factor.enforced'])->group(function (): void {
        Route::get('/dashboard', DashboardController::class)->name('dashboard');
        Route::put('/branch-context', [BranchContextController::class, 'update'])->name('branch-context.update');

        // Read-only Fiscal View (general_admin and accountant; restricted to assigned branch if accountant has branch_id)
        Route::get('/fiscal/overview', FiscalOverviewController::class)
            ->middleware(['fiscal.access'])
            ->name('fiscal.overview');

        Route::prefix('settings')->name('settings.')->group(function (): void {
            Route::get('/password', [PasswordController::class, 'edit'])->name('password.edit');
            Route::put('/password', [PasswordController::class, 'update'])->name('password.update');

            Route::get('/two-factor', [TwoFactorController::class, 'edit'])->name('two-factor.edit');

            Route::get('/sessions', [ActiveSessionController::class, 'index'])->name('sessions.index');
            Route::delete('/sessions', [ActiveSessionController::class, 'destroyOthers'])->name('sessions.destroy-others');
            Route::delete('/sessions/{sessionId}', [ActiveSessionController::class, 'destroy'])->name('sessions.destroy');

            // User management (general_admin global; branch_manager scoped to own branch with anti-escalation)
            Route::middleware(['permission:users.view'])->group(function (): void {
                Route::get('/users', [UserController::class, 'index'])->name('users.index');
                Route::post('/users', [UserController::class, 'store'])->name('users.store');
                Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
                Route::patch('/users/{user}/toggle-status', [UserController::class, 'toggleStatus'])->name('users.toggle-status');
            });

            // Global Administration (exclusive to general_admin; allowed regardless of active branch view)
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

            Route::middleware(['can:manage-branches'])->group(function (): void {
                Route::get('/branches', [BranchController::class, 'index'])->name('branches.index');
                Route::post('/branches', [BranchController::class, 'store'])->name('branches.store');
                Route::put('/branches/{branch}', [BranchController::class, 'update'])->name('branches.update');
            });

            Route::middleware(['can:view-audit-log'])->group(function (): void {
                Route::get('/audit-log', [AuditLogController::class, 'index'])->name('audit-log.index');
            });
        });
    });
});
