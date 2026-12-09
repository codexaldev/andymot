<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Branch;
use App\Models\User;
use App\Services\CompanySettingsService;
use App\Support\Branch\BranchContext;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function __construct(
        private readonly CompanySettingsService $companySettingsService,
        private readonly BranchContext $branchContext,
    ) {}

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => (string) config('app.name', 'CODEXAL'),
            'company' => fn (): array => $this->companySettingsService->getPublicBranding(),
            'auth' => [
                'user' => $user instanceof User ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'branch_id' => $user->branch_id,
                    'role' => $user->primaryRole()?->value,
                    'max_discount_percent' => $user->maxDiscountPercent(),
                    'is_active' => $user->is_active,
                    'must_change_password' => $user->must_change_password,
                    'two_factor_enabled' => $user->hasEnabledTwoFactorAuthentication(),
                ] : null,
                'can' => [
                    'manage_company_settings' => $user instanceof User && $user->can('company.manage'),
                    'manage_tax_rates' => $user instanceof User && $user->can('tax_rates.manage'),
                    'manage_branches' => $user instanceof User && $user->can('branches.manage'),
                    'manage_users' => $user instanceof User && $user->can('users.view'),
                    'view_audit_log' => $user instanceof User && $user->can('audit.view'),
                    'view_fiscal' => $user instanceof User && $user->can('fiscal.view'),
                    'view_costs' => $user instanceof User && $user->can('costs.view'),
                    'view_employees' => $user instanceof User && $user->can('employees.view'),
                    'manage_employees' => $user instanceof User && $user->can('employees.manage'),
                    'view_clients' => $user instanceof User && $user->can('clients.view'),
                    'create_clients' => $user instanceof User && $user->can('clients.create'),
                    'update_clients' => $user instanceof User && $user->can('clients.update'),
                    'anonymize_clients' => $user instanceof User && $user->can('clients.anonymize'),
                    'view_vehicles' => $user instanceof User && $user->can('vehicles.view'),
                    'create_vehicles' => $user instanceof User && $user->can('vehicles.create'),
                    'update_vehicles' => $user instanceof User && $user->can('vehicles.update'),
                    'transfer_vehicle_owner' => $user instanceof User && $user->can('vehicles.transfer_owner'),
                    'view_products' => $user instanceof User && $user->can('products.view'),
                    'manage_products' => $user instanceof User && $user->can('products.manage'),
                    'view_services' => $user instanceof User && $user->can('services.view'),
                    'manage_services' => $user instanceof User && $user->can('services.manage'),
                    'manage_branch_prices' => $user instanceof User && $user->can('branch_prices.manage'),
                    'view_suppliers' => $user instanceof User && $user->can('suppliers.view'),
                    'manage_suppliers' => $user instanceof User && $user->can('suppliers.manage'),
                    'view_document_series' => $user instanceof User && $user->can('document_series.view'),
                    'manage_document_series' => $user instanceof User && $user->can('document_series.manage'),
                    'view_inventory' => $user instanceof User && $user->can('inventory.view'),
                    'adjust_inventory' => $user instanceof User && $user->can('inventory.adjust'),
                    'close_inventory_period' => $user instanceof User && $user->can('inventory.close_period'),
                    'view_purchases' => $user instanceof User && $user->can('purchases.view'),
                    'create_purchases' => $user instanceof User && $user->can('purchases.create'),
                    'view_service_orders' => $user instanceof User && $user->can('service_orders.view'),
                    'create_service_orders' => $user instanceof User && $user->isMechanic() && $user->can('service_orders.create'),
                    'update_service_orders' => $user instanceof User && $user->can('service_orders.update'),
                    'transition_service_orders' => $user instanceof User && $user->can('service_orders.transition'),
                    'cancel_service_orders' => $user instanceof User && $user->can('service_orders.cancel'),
                    'settle_service_orders' => $user instanceof User && $user->can('service_orders.settle'),
                    'view_maintenance_kits' => $user instanceof User && $user->can('maintenance_kits.view'),
                    'manage_maintenance_kits' => $user instanceof User && $user->can('maintenance_kits.manage'),
                    'view_invoices' => $user instanceof User && $user->can('invoices.view'),
                    'view_payment_catalogs' => $user instanceof User && $user->can('payment_catalogs.view'),
                    'manage_payment_catalogs' => $user instanceof User && $user->can('payment_catalogs.manage'),
                    'use_pos' => $user instanceof User && $user->can('pos.use'),
                    'view_payments' => $user instanceof User && $user->can('payments.view'),
                    'create_payments' => $user instanceof User && $user->can('payments.create'),
                    'void_payments' => $user instanceof User && $user->can('payments.void'),
                    'view_receivables' => $user instanceof User && $user->can('receivables.view'),
                    'view_payables' => $user instanceof User && $user->can('payables.view'),
                    'pay_payables' => $user instanceof User && $user->can('payables.pay'),
                    'create_returns' => $user instanceof User && $user->can('returns.create'),
                    'view_cash_registers' => $user instanceof User && $user->can('cash_registers.view'),
                    'open_cash_registers' => $user instanceof User && $user->can('cash_registers.open'),
                    'manage_cash_movements' => $user instanceof User && $user->can('cash_registers.manage_movements'),
                    'close_cash_registers' => $user instanceof User && $user->can('cash_registers.close'),
                    'execute_imports' => $user instanceof User && $user->can('imports.execute'),
                    'manage_backups' => $user instanceof User && $user->can('backups.manage'),
                    'manage_electronic_invoicing' => $user instanceof User && $user->can('electronic_invoicing.manage'),
                    'resend_electronic_invoicing' => $user instanceof User && $user->can('electronic_invoicing.resend'),
                    'emit_electronic_notes' => $user instanceof User && $user->can('electronic_invoicing.emit_notes'),
                    'void_electronic_invoicing' => $user instanceof User && $user->can('electronic_invoicing.void'),
                    'view_commissions' => $user instanceof User && $user->can('commissions.view'),
                    'view_alerts' => $user instanceof User && $user->can('alerts.view'),
                    'manage_alerts' => $user instanceof User && $user->can('alerts.manage'),
                    'view_reminders' => $user instanceof User && $user->can('reminders.view'),
                    'manage_reminders' => $user instanceof User && $user->can('reminders.manage'),
                    'manage_pdf_links' => $user instanceof User && $user->can('pdf_links.manage'),
                ],
            ],
            'branchContext' => fn (): ?array => $user instanceof User ? $this->shareBranchContext($user) : null,
            'flash' => [
                'success' => fn (): mixed => $request->session()->get('success'),
                'error' => fn (): mixed => $request->session()->get('error'),
            ],
        ];
    }

    /**
     * @return array{
     *     mode: string,
     *     is_global: bool,
     *     current_branch: ?array{id: int, code: string, name: string, sunat_establishment_code: string},
     *     available_branches: list<array{id: int, code: string, name: string, is_main: bool}>,
     *     can_switch: bool,
     *     can_global_operational: bool,
     *     can_global_fiscal: bool
     * }
     */
    private function shareBranchContext(User $user): array
    {
        $canSwitch = $user->branch_id === null && ($user->isGeneralAdmin() || $user->isGlobalAccountant());
        $currentBranch = $this->branchContext->branch();

        $availableBranches = $canSwitch
            ? array_values(
                Branch::query()
                    ->where('is_active', true)
                    ->orderByDesc('is_main')
                    ->orderBy('code')
                    ->get(['id', 'code', 'name', 'is_main'])
                    ->map(static fn (Branch $b): array => [
                        'id' => $b->id,
                        'code' => $b->code,
                        'name' => $b->name,
                        'is_main' => $b->is_main,
                    ])
                    ->all(),
            )
            : [];

        return [
            'mode' => $this->branchContext->mode()->value,
            'is_global' => $this->branchContext->isGlobal(),
            'default_branch_id' => $this->branchContext->defaultBranchId(),
            'current_branch' => $currentBranch instanceof Branch ? [
                'id' => $currentBranch->id,
                'code' => $currentBranch->code,
                'name' => $currentBranch->name,
                'sunat_establishment_code' => $currentBranch->sunat_establishment_code,
            ] : null,
            'available_branches' => $availableBranches,
            'can_switch' => $canSwitch,
            'can_global_operational' => $canSwitch,
            'can_global_fiscal' => $canSwitch,
        ];
    }
}
