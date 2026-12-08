<?php

declare(strict_types=1);

namespace App\Providers;

use App\Contracts\DocumentLookupProvider;
use App\Models\Bank;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\CashRegister;
use App\Models\Client;
use App\Models\CompanySetting;
use App\Models\DocumentSeries;
use App\Models\Employee;
use App\Models\Invoice;
use App\Models\InvoiceReturn;
use App\Models\MaintenanceKit;
use App\Models\Payment;
use App\Models\PaymentTerm;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Service;
use App\Models\ServiceOrder;
use App\Models\Supplier;
use App\Models\TaxRate;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\YapeAccount;
use App\Policies\BranchPolicy;
use App\Policies\CashRegisterPolicy;
use App\Policies\ClientPolicy;
use App\Policies\CompanySettingPolicy;
use App\Policies\DocumentSeriesPolicy;
use App\Policies\EmployeePolicy;
use App\Policies\InventoryPolicy;
use App\Policies\InvoicePolicy;
use App\Policies\MaintenanceKitPolicy;
use App\Policies\PaymentCatalogPolicy;
use App\Policies\PaymentPolicy;
use App\Policies\ProductPolicy;
use App\Policies\PurchasePolicy;
use App\Policies\ReturnPolicy;
use App\Policies\ServiceOrderPolicy;
use App\Policies\ServicePolicy;
use App\Policies\SupplierPolicy;
use App\Policies\TaxRatePolicy;
use App\Policies\UserPolicy;
use App\Policies\VehiclePolicy;
use App\Services\AuditLogger;
use App\Services\DocumentLookup\HttpDocumentLookupProvider;
use App\Support\Branch\BranchContext;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationEnabled;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(BranchContext::class, static fn (): BranchContext => new BranchContext);
        $this->app->bind(DocumentLookupProvider::class, HttpDocumentLookupProvider::class);
    }

    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureAuthorization();
        $this->configureAuditListeners();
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
        Gate::policy(Branch::class, BranchPolicy::class);
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(Employee::class, EmployeePolicy::class);
        Gate::policy(Client::class, ClientPolicy::class);
        Gate::policy(Vehicle::class, VehiclePolicy::class);
        Gate::policy(Product::class, ProductPolicy::class);
        Gate::policy(Service::class, ServicePolicy::class);
        Gate::policy(Supplier::class, SupplierPolicy::class);
        Gate::policy(DocumentSeries::class, DocumentSeriesPolicy::class);
        Gate::policy(BranchStock::class, InventoryPolicy::class);
        Gate::policy(Purchase::class, PurchasePolicy::class);
        Gate::policy(ServiceOrder::class, ServiceOrderPolicy::class);
        Gate::policy(MaintenanceKit::class, MaintenanceKitPolicy::class);
        Gate::policy(Invoice::class, InvoicePolicy::class);
        Gate::policy(Bank::class, PaymentCatalogPolicy::class);
        Gate::policy(YapeAccount::class, PaymentCatalogPolicy::class);
        Gate::policy(PaymentTerm::class, PaymentCatalogPolicy::class);
        Gate::policy(Payment::class, PaymentPolicy::class);
        Gate::policy(InvoiceReturn::class, ReturnPolicy::class);
        Gate::policy(CashRegister::class, CashRegisterPolicy::class);

        Gate::define('manage-company-settings', static fn (User $user): bool => $user->is_active && $user->can('company.manage'));
        Gate::define('manage-tax-rates', static fn (User $user): bool => $user->is_active && $user->can('tax_rates.manage'));
        Gate::define('manage-branches', static fn (User $user): bool => $user->is_active && $user->can('branches.manage'));
        Gate::define('view-audit-log', static fn (User $user): bool => $user->is_active && $user->can('audit.view'));
        Gate::define('view-fiscal', static fn (User $user): bool => $user->is_active && $user->can('fiscal.view'));
        Gate::define('manage-backups', static fn (User $user): bool => $user->is_active && $user->can('backups.manage'));
        Gate::define('manage-electronic-invoicing', static fn (User $user): bool => $user->is_active && $user->can('electronic_invoicing.manage'));
    }

    protected function configureAuditListeners(): void
    {
        Event::listen(Login::class, static function (Login $event): void {
            if (! $event->user instanceof User) {
                return;
            }

            app(AuditLogger::class)->log(
                logName: 'auth',
                event: 'login_succeeded',
                description: "Inicio de sesión exitoso de {$event->user->email}.",
                subject: $event->user,
                causer: $event->user,
                properties: [
                    'email' => $event->user->email,
                    'ip' => request()->ip(),
                ],
                branchId: $event->user->branch_id,
            );
        });

        Event::listen(Failed::class, static function (Failed $event): void {
            $rawEmail = $event->credentials['email'] ?? '';
            $email = is_string($rawEmail) ? Str::lower(trim($rawEmail)) : '';
            $subject = $event->user instanceof User ? $event->user : null;

            // Strictly exclude credentials/passwords from audit properties (CA-02-04).
            app(AuditLogger::class)->log(
                logName: 'auth',
                event: 'login_failed',
                description: $email !== ''
                    ? "Intento fallido de inicio de sesión para {$email}."
                    : 'Intento fallido de inicio de sesión.',
                subject: $subject,
                causer: null,
                properties: [
                    'email' => $email,
                    'ip' => request()->ip(),
                ],
                branchId: $subject?->branch_id,
            );
        });

        Event::listen(Logout::class, static function (Logout $event): void {
            if (! $event->user instanceof User) {
                return;
            }

            app(AuditLogger::class)->log(
                logName: 'auth',
                event: 'logout',
                description: "Cierre de sesión de {$event->user->email}.",
                subject: $event->user,
                causer: $event->user,
                properties: [
                    'email' => $event->user->email,
                    'ip' => request()->ip(),
                ],
                branchId: $event->user->branch_id,
            );
        });

        Event::listen(TwoFactorAuthenticationEnabled::class, static function (TwoFactorAuthenticationEnabled $event): void {
            $user = $event->user;

            app(AuditLogger::class)->log(
                logName: 'security',
                event: 'two_factor_enabled',
                description: "Activación de 2FA iniciada por {$user->email}.",
                subject: $user,
                causer: $user,
                properties: ['email' => $user->email],
                branchId: $user->branch_id,
            );
        });

        Event::listen(TwoFactorAuthenticationConfirmed::class, static function (TwoFactorAuthenticationConfirmed $event): void {
            $user = $event->user;

            app(AuditLogger::class)->log(
                logName: 'security',
                event: 'two_factor_confirmed',
                description: "Autenticación en dos pasos (2FA) confirmada por {$user->email}.",
                subject: $user,
                causer: $user,
                properties: ['email' => $user->email],
                branchId: $user->branch_id,
            );
        });

        Event::listen(TwoFactorAuthenticationDisabled::class, static function (TwoFactorAuthenticationDisabled $event): void {
            $user = $event->user;

            app(AuditLogger::class)->log(
                logName: 'security',
                event: 'two_factor_disabled',
                description: "Autenticación en dos pasos (2FA) desactivada por {$user->email}.",
                subject: $user,
                causer: $user,
                properties: ['email' => $user->email],
                branchId: $user->branch_id,
            );
        });
    }
}
