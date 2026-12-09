<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\UserRole;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

final class RolesAndPermissionsSeeder extends Seeder
{
    /** @var list<string> */
    public const array PERMISSIONS = [
        'company.manage',
        'tax_rates.manage',
        'branches.manage',
        'branches.switch',
        'users.view',
        'users.create',
        'users.update',
        'users.toggle_status',
        'audit.view',
        'fiscal.view',
        'costs.view',
        'global.operational.view',
        'global.fiscal.view',
        'employees.view',
        'employees.manage',
        'clients.view',
        'clients.create',
        'clients.update',
        'clients.anonymize',
        'vehicles.view',
        'vehicles.create',
        'vehicles.update',
        'vehicles.transfer_owner',
        'products.view',
        'products.manage',
        'services.view',
        'services.manage',
        'branch_prices.manage',
        'suppliers.view',
        'suppliers.manage',
        'document_series.view',
        'document_series.manage',
        'inventory.view',
        'inventory.adjust',
        'inventory.close_period',
        'purchases.view',
        'purchases.create',
        'service_orders.view',
        'service_orders.create',
        'service_orders.update',
        'service_orders.transition',
        'service_orders.cancel',
        'service_orders.settle',
        'maintenance_kits.view',
        'maintenance_kits.manage',
        'invoices.view',
        'payment_catalogs.view',
        'payment_catalogs.manage',
        'pos.use',
        'payments.view',
        'payments.create',
        'payments.void',
        'receivables.view',
        'payables.view',
        'payables.pay',
        'returns.create',
        'cash_registers.view',
        'cash_registers.open',
        'cash_registers.manage_movements',
        'cash_registers.close',
        'imports.execute',
        'backups.manage',
        'electronic_invoicing.manage',
        'electronic_invoicing.resend',
        'electronic_invoicing.emit_notes',
        'electronic_invoicing.void',
        'commissions.view',
        'alerts.view',
        'alerts.manage',
        'reminders.view',
        'reminders.manage',
        'pdf_links.manage',
    ];

    public function run(): void
    {
        self::seedRolesAndPermissions();
    }

    public static function seedRolesAndPermissions(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $permissionName) {
            Permission::query()->firstOrCreate([
                'name' => $permissionName,
                'guard_name' => 'web',
            ]);
        }

        // Administrator / Owner has full access EXCEPT vehicle reception (service_orders.create),
        // which is strictly exclusive to the Mechanic role.
        $adminPermissions = array_values(array_filter(
            self::PERMISSIONS,
            static fn (string $perm): bool => $perm !== 'service_orders.create',
        ));

        $rolePermissions = [
            UserRole::GeneralAdmin->value => $adminPermissions,

            // 1. VENDEDOR: ONLY creates pending sales receipts/boletas in POS + views needed catalogs & issued receipts.
            UserRole::Seller->value => [
                'pos.use',
                'products.view',
                'services.view',
                'clients.view',
                'clients.create',
                'invoices.view',
                'alerts.view',
            ],

            // 2. MECÁNICO: EXCLUSIVE role allowed to receive vehicles (/service-orders/reception) + patio work.
            UserRole::Mechanic->value => [
                'service_orders.create',
                'service_orders.view',
                'service_orders.update',
                'service_orders.transition',
                'vehicles.view',
                'vehicles.create',
                'vehicles.update',
                'clients.view',
                'clients.create',
                'maintenance_kits.view',
                'services.view',
                'products.view',
                'reminders.view',
                'reminders.manage',
                'alerts.view',
            ],

            // 3. CAJA (Cajero): Collects pending receipts/boletas from Seller, manages petty cash & prints paid receipts.
            UserRole::Cashier->value => [
                'invoices.view',
                'payments.view',
                'payments.create',
                'receivables.view',
                'cash_registers.view',
                'cash_registers.open',
                'cash_registers.manage_movements',
                'cash_registers.close',
                'pdf_links.manage',
                'alerts.view',
            ],

            // 4. CONTABILIDAD: Strictly read-only sales reports, issued invoices, and fiscal overview.
            UserRole::Accountant->value => [
                'branches.switch',
                'invoices.view',
                'fiscal.view',
                'global.fiscal.view',
                'costs.view',
                'commissions.view',
            ],

            // Legacy roles kept for backward compatibility (without vehicle reception).
            UserRole::BranchManager->value => [
                'users.view',
                'users.create',
                'users.update',
                'users.toggle_status',
                'costs.view',
                'employees.view',
                'employees.manage',
                'clients.view',
                'clients.create',
                'clients.update',
                'vehicles.view',
                'vehicles.create',
                'vehicles.update',
                'vehicles.transfer_owner',
                'products.view',
                'products.manage',
                'services.view',
                'services.manage',
                'branch_prices.manage',
                'suppliers.view',
                'suppliers.manage',
                'document_series.view',
                'document_series.manage',
                'inventory.view',
                'inventory.adjust',
                'inventory.close_period',
                'purchases.view',
                'purchases.create',
                'service_orders.view',
                'service_orders.update',
                'service_orders.transition',
                'service_orders.cancel',
                'service_orders.settle',
                'maintenance_kits.view',
                'maintenance_kits.manage',
                'invoices.view',
                'payment_catalogs.view',
                'payment_catalogs.manage',
                'pos.use',
                'payments.view',
                'payments.create',
                'payments.void',
                'receivables.view',
                'payables.view',
                'payables.pay',
                'returns.create',
                'cash_registers.view',
                'cash_registers.open',
                'cash_registers.manage_movements',
                'cash_registers.close',
                'imports.execute',
                'electronic_invoicing.resend',
                'electronic_invoicing.emit_notes',
                'electronic_invoicing.void',
                'commissions.view',
                'alerts.view',
                'alerts.manage',
                'reminders.view',
                'reminders.manage',
                'pdf_links.manage',
            ],
            UserRole::Operator->value => [
                'employees.view',
                'clients.view',
                'clients.create',
                'clients.update',
                'vehicles.view',
                'vehicles.create',
                'vehicles.update',
                'vehicles.transfer_owner',
                'products.view',
                'services.view',
                'inventory.view',
                'service_orders.view',
                'service_orders.update',
                'service_orders.transition',
                'service_orders.settle',
                'maintenance_kits.view',
                'invoices.view',
                'payment_catalogs.view',
                'pos.use',
                'payments.view',
                'payments.create',
                'receivables.view',
                'cash_registers.view',
                'cash_registers.open',
                'cash_registers.manage_movements',
                'cash_registers.close',
                'alerts.view',
                'reminders.view',
                'reminders.manage',
                'pdf_links.manage',
            ],
        ];

        foreach ($rolePermissions as $roleName => $permissions) {
            $role = Role::query()->firstOrCreate([
                'name' => $roleName,
                'guard_name' => 'web',
            ]);

            $role->syncPermissions($permissions);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
