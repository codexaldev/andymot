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

        $rolePermissions = [
            UserRole::GeneralAdmin->value => self::PERMISSIONS,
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
            // Operator intentionally lacks costs.view, purchases.*, employees.manage, payments.void, payables.*, returns.create, and catalog/inventory write permissions (R-RBAC-03 / CA-04-01).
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
                'service_orders.create',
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
            UserRole::Accountant->value => [
                'branches.switch',
                'fiscal.view',
                'costs.view',
                'global.fiscal.view',
                'employees.view',
                'clients.view',
                'vehicles.view',
                'products.view',
                'services.view',
                'suppliers.view',
                'document_series.view',
                'inventory.view',
                'purchases.view',
                'service_orders.view',
                'maintenance_kits.view',
                'invoices.view',
                'payment_catalogs.view',
                'payments.view',
                'receivables.view',
                'payables.view',
                'cash_registers.view',
                'commissions.view',
                'alerts.view',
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
