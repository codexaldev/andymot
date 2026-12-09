<?php

declare(strict_types=1);

namespace App\Services\Navigation;

use App\Models\User;
use Illuminate\Support\Facades\Route;

/**
 * Mirrors the single navigation block structure on the backend solely for:
 * - Returning 404 on unknown or unauthorized `/blocks/{slug}` without disclosing existence.
 * - Resolving role-aware post-login landing URLs (Prompt C §2.2 & §2.3).
 *
 * Real endpoint authorization remains enforced by each module's own middleware and policies.
 */
final class BlockNavigationService
{
    /**
     * Block slug => list of [href, required_permission|null].
     * Kept strictly synchronized with `resources/js/config/navigation.ts`.
     *
     * @var array<string, list<array{href: string, permission: ?string}>>
     */
    private const array BLOCK_MODULES = [
        'panel-principal' => [
            ['href' => '/dashboard', 'permission' => null],
        ],
        'operaciones-servicios' => [
            ['href' => '/service-orders', 'permission' => 'service_orders.view'],
            ['href' => '/service-orders/reception', 'permission' => 'service_orders.create'],
            ['href' => '/services', 'permission' => 'services.view'],
            ['href' => '/maintenance-kits', 'permission' => 'maintenance_kits.view'],
            ['href' => '/reminders', 'permission' => 'reminders.view'],
        ],
        'ventas-finanzas' => [
            ['href' => '/pos', 'permission' => 'pos.use'],
            ['href' => '/invoices', 'permission' => 'invoices.view'],
            ['href' => '/payments', 'permission' => 'payments.view'],
            ['href' => '/cash-registers', 'permission' => 'cash_registers.view'],
            ['href' => '/accounts-receivable', 'permission' => 'receivables.view'],
            ['href' => '/accounts-payable', 'permission' => 'payables.view'],
            ['href' => '/commissions', 'permission' => 'commissions.view'],
            ['href' => '/fiscal/overview', 'permission' => 'fiscal.view'],
        ],
        'inventario-compras' => [
            ['href' => '/products', 'permission' => 'products.view'],
            ['href' => '/inventory', 'permission' => 'inventory.view'],
            ['href' => '/inventory/kardex', 'permission' => 'inventory.view'],
            ['href' => '/purchases', 'permission' => 'purchases.view'],
            ['href' => '/suppliers', 'permission' => 'suppliers.view'],
            ['href' => '/imports', 'permission' => 'imports.execute'],
        ],
        'clientes-personal' => [
            ['href' => '/clients', 'permission' => 'clients.view'],
            ['href' => '/vehicles', 'permission' => 'vehicles.view'],
            ['href' => '/employees', 'permission' => 'employees.view'],
        ],
        'configuracion-sistema' => [
            ['href' => '/settings/branches', 'permission' => 'branches.manage'],
            ['href' => '/settings/users', 'permission' => 'users.view'],
            ['href' => '/settings/company', 'permission' => 'company.manage'],
            ['href' => '/settings/document-series', 'permission' => 'document_series.view'],
            ['href' => '/settings/payment-catalogs', 'permission' => 'payment_catalogs.view'],
            ['href' => '/settings/electronic-invoicing', 'permission' => 'electronic_invoicing.manage'],
        ],
        'seguridad-auditoria' => [
            ['href' => '/settings/audit-log', 'permission' => 'audit.view'],
            ['href' => '/settings/backups', 'permission' => 'backups.manage'],
        ],
    ];

    /**
     * Natural landing routes per specialized role (Prompt C §2.3 Rule 2).
     *
     * @var array<string, array{href: string, permission: string, route_name?: string}>
     */
    private const array ROLE_NATURAL_LANDINGS = [
        'seller' => ['href' => '/pos', 'permission' => 'pos.use'],
        'vendedor' => ['href' => '/pos', 'permission' => 'pos.use'],
        'mechanic' => ['href' => '/service-orders/reception', 'permission' => 'service_orders.create'],
        'mecanico' => ['href' => '/service-orders/reception', 'permission' => 'service_orders.create'],
        'cashier' => ['href' => '/payments', 'permission' => 'payments.view'],
        'cajero' => ['href' => '/payments', 'permission' => 'payments.view'],
        'accountant' => ['href' => '/reports/sales', 'permission' => 'reports.sales.view', 'route_name' => 'reports.sales'],
        'contabilidad' => ['href' => '/reports/sales', 'permission' => 'reports.sales.view', 'route_name' => 'reports.sales'],
    ];

    public function hasAuthorizedAccessToBlock(User $user, string $slug): bool
    {
        if (! array_key_exists($slug, self::BLOCK_MODULES)) {
            return false;
        }

        foreach (self::BLOCK_MODULES[$slug] as $module) {
            if ($this->canAccessModule($user, $module['permission'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Returns all authorized operational module hrefs (excluding "Mi cuenta").
     *
     * @return list<string>
     */
    public function authorizedOperationalHrefs(User $user): array
    {
        $hrefs = [];

        foreach (self::BLOCK_MODULES as $modules) {
            foreach ($modules as $module) {
                if ($this->canAccessModule($user, $module['permission'])) {
                    $hrefs[] = $module['href'];
                }
            }
        }

        return $hrefs;
    }

    /**
     * Resolves post-login landing URL per user (Prompt C §2.3):
     * 1. Exactly 1 authorized operational module -> redirect directly to it.
     * 2. Single role with an existing, authorized natural landing route -> redirect to it.
     * 3. Any other case (admins, branch managers, multi-role users) -> `/blocks`.
     */
    public function resolveLandingUrl(User $user): string
    {
        $authorizedHrefs = $this->authorizedOperationalHrefs($user);

        if (count($authorizedHrefs) === 1) {
            return $authorizedHrefs[0];
        }

        $roleNames = $user->getRoleNames()->map(static fn (mixed $name): string => strtolower((string) $name))->values()->all();

        if (count($roleNames) === 1) {
            $roleName = $roleNames[0];
            if (array_key_exists($roleName, self::ROLE_NATURAL_LANDINGS)) {
                $target = self::ROLE_NATURAL_LANDINGS[$roleName];
                $routeExists = ! isset($target['route_name']) || Route::has($target['route_name']);

                if ($routeExists && $user->can($target['permission'])) {
                    return $target['href'];
                }
            }
        }

        return '/blocks';
    }

    private function canAccessModule(User $user, ?string $permission): bool
    {
        if ($permission === null) {
            return true;
        }

        return $user->can($permission);
    }
}
