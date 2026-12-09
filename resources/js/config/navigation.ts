import type { LucideIcon } from 'lucide-react';
import {
    ArrowLeftRight,
    Award,
    Banknote,
    BellRing,
    Bike,
    Boxes,
    Building2,
    ClipboardCheck,
    ClipboardPlus,
    Cog,
    ContactRound,
    DatabaseBackup,
    FileCheck2,
    FileDigit,
    FileKey2,
    FileSpreadsheet,
    FileUp,
    GitBranch,
    KeyRound,
    Landmark,
    Layers,
    LayoutDashboard,
    MonitorSmartphone,
    Package,
    Receipt,
    ScrollText,
    Settings,
    ShieldCheck,
    ShoppingCart,
    Store,
    Truck,
    Users,
    Vault,
    Wallet,
    Wrench,
} from 'lucide-react';
import type { AuthPermissions } from '@/types';

export type NavigationPermissionKey = keyof AuthPermissions;

export type NavigationModule = {
    id: string;
    title: string;
    href: string;
    icon: LucideIcon;
    permission: NavigationPermissionKey | null;
    matchExactOnly?: boolean;
};

export type NavigationGroup = {
    slug: string;
    title: string;
    icon: LucideIcon;
    directHref?: string;
    modules: NavigationModule[];
};

/**
 * Single source of truth for the sidebar accordion structure (exact 7-group order).
 * UI visibility is strictly convenience; real authorization is enforced by Laravel backend middleware/policies.
 */
export const NAVIGATION_GROUPS: readonly NavigationGroup[] = [
    {
        slug: 'panel-principal',
        title: 'Panel principal',
        icon: LayoutDashboard,
        directHref: '/dashboard',
        modules: [
            {
                id: 'dashboard',
                title: 'Panel principal',
                href: '/dashboard',
                icon: LayoutDashboard,
                permission: null,
            },
        ],
    },
    {
        slug: 'operaciones-servicios',
        title: 'Operaciones y servicios',
        icon: Wrench,
        modules: [
            {
                id: 'service-orders',
                title: 'Control de patio',
                href: '/service-orders',
                icon: ClipboardCheck,
                permission: 'view_service_orders',
            },
            {
                id: 'service-orders-reception',
                title: 'Recepción móvil',
                href: '/service-orders/reception',
                icon: ClipboardPlus,
                permission: 'create_service_orders',
                matchExactOnly: true,
            },
            {
                id: 'services',
                title: 'Servicios y mano de obra',
                href: '/services',
                icon: Cog,
                permission: 'view_services',
            },
            {
                id: 'maintenance-kits',
                title: 'Kits de mantenimiento',
                href: '/maintenance-kits',
                icon: Layers,
                permission: 'view_maintenance_kits',
            },
            {
                id: 'reminders',
                title: 'Recordatorios',
                href: '/reminders',
                icon: BellRing,
                permission: 'view_reminders',
            },
        ],
    },
    {
        slug: 'ventas-finanzas',
        title: 'Ventas y finanzas',
        icon: Wallet,
        modules: [
            {
                id: 'pos',
                title: 'Punto de Venta (POS)',
                href: '/pos',
                icon: Store,
                permission: 'use_pos',
            },
            {
                id: 'invoices',
                title: 'Comprobantes',
                href: '/invoices',
                icon: FileCheck2,
                permission: 'view_invoices',
            },
            {
                id: 'payments',
                title: 'Pagos y adelantos',
                href: '/payments',
                icon: Banknote,
                permission: 'view_payments',
            },
            {
                id: 'cash-registers',
                title: 'Caja chica',
                href: '/cash-registers',
                icon: Vault,
                permission: 'view_cash_registers',
            },
            {
                id: 'accounts-receivable',
                title: 'Cuentas por cobrar',
                href: '/accounts-receivable',
                icon: Wallet,
                permission: 'view_receivables',
            },
            {
                id: 'accounts-payable',
                title: 'Cuentas por pagar',
                href: '/accounts-payable',
                icon: Receipt,
                permission: 'view_payables',
            },
            {
                id: 'commissions',
                title: 'Comisiones',
                href: '/commissions',
                icon: Award,
                permission: 'view_commissions',
            },
            {
                id: 'fiscal-overview',
                title: 'Vista fiscal',
                href: '/fiscal/overview',
                icon: FileSpreadsheet,
                permission: 'view_fiscal',
            },
        ],
    },
    {
        slug: 'inventario-compras',
        title: 'Inventario y compras',
        icon: Boxes,
        modules: [
            {
                id: 'products',
                title: 'Repuestos',
                href: '/products',
                icon: Package,
                permission: 'view_products',
            },
            {
                id: 'inventory',
                title: 'Inventario',
                href: '/inventory',
                icon: Boxes,
                permission: 'view_inventory',
                matchExactOnly: true,
            },
            {
                id: 'kardex',
                title: 'Kardex',
                href: '/inventory/kardex',
                icon: ArrowLeftRight,
                permission: 'view_inventory',
            },
            {
                id: 'purchases',
                title: 'Compras',
                href: '/purchases',
                icon: ShoppingCart,
                permission: 'view_purchases',
            },
            {
                id: 'suppliers',
                title: 'Proveedores',
                href: '/suppliers',
                icon: Truck,
                permission: 'view_suppliers',
            },
            {
                id: 'imports',
                title: 'Importador CSV',
                href: '/imports',
                icon: FileUp,
                permission: 'execute_imports',
            },
        ],
    },
    {
        slug: 'clientes-personal',
        title: 'Clientes y personal',
        icon: Users,
        modules: [
            {
                id: 'clients',
                title: 'Clientes',
                href: '/clients',
                icon: ContactRound,
                permission: 'view_clients',
            },
            {
                id: 'vehicles',
                title: 'Mototaxis Bajaj',
                href: '/vehicles',
                icon: Bike,
                permission: 'view_vehicles',
            },
            {
                id: 'employees',
                title: 'Empleados y mecánicos',
                href: '/employees',
                icon: Wrench,
                permission: 'view_employees',
            },
        ],
    },
    {
        slug: 'configuracion-sistema',
        title: 'Configuración del sistema',
        icon: Settings,
        modules: [
            {
                id: 'branches',
                title: 'Sucursales',
                href: '/settings/branches',
                icon: GitBranch,
                permission: 'manage_branches',
            },
            {
                id: 'users',
                title: 'Usuarios y roles',
                href: '/settings/users',
                icon: Users,
                permission: 'manage_users',
            },
            {
                id: 'company',
                title: 'Empresa y tributos',
                href: '/settings/company',
                icon: Building2,
                permission: 'manage_company_settings',
            },
            {
                id: 'document-series',
                title: 'Series documentales',
                href: '/settings/document-series',
                icon: FileDigit,
                permission: 'view_document_series',
            },
            {
                id: 'payment-catalogs',
                title: 'Medios de pago',
                href: '/settings/payment-catalogs',
                icon: Landmark,
                permission: 'view_payment_catalogs',
            },
            {
                id: 'electronic-invoicing',
                title: 'Facturación SUNAT',
                href: '/settings/electronic-invoicing',
                icon: FileKey2,
                permission: 'manage_electronic_invoicing',
            },
        ],
    },
    {
        slug: 'seguridad-auditoria',
        title: 'Seguridad y auditoría',
        icon: ShieldCheck,
        modules: [
            {
                id: 'audit-log',
                title: 'Bitácora de auditoría',
                href: '/settings/audit-log',
                icon: ScrollText,
                permission: 'view_audit_log',
            },
            {
                id: 'backups',
                title: 'Respaldos y continuidad',
                href: '/settings/backups',
                icon: DatabaseBackup,
                permission: 'manage_backups',
            },
            {
                id: 'two-factor',
                title: 'Seguridad 2FA',
                href: '/settings/two-factor',
                icon: ShieldCheck,
                permission: null,
            },
            {
                id: 'sessions',
                title: 'Sesiones activas',
                href: '/settings/sessions',
                icon: MonitorSmartphone,
                permission: null,
            },
            {
                id: 'password',
                title: 'Cambiar contraseña',
                href: '/settings/password',
                icon: KeyRound,
                permission: null,
            },
        ],
    },
];

export function canAccessModule(
    mod: NavigationModule,
    can: AuthPermissions,
): boolean {
    if (mod.permission === null) {
        return true;
    }

    return Boolean(can[mod.permission]);
}

export function getAuthorizedGroups(can: AuthPermissions): NavigationGroup[] {
    return NAVIGATION_GROUPS.map((group) => ({
        ...group,
        modules: group.modules.filter((mod) => canAccessModule(mod, can)),
    })).filter((group) => group.modules.length > 0);
}

export function isModuleUrlActive(
    currentUrl: string,
    mod: NavigationModule,
): boolean {
    const cleanPath = currentUrl.split('?')[0];

    if (mod.matchExactOnly) {
        return cleanPath === mod.href;
    }

    if (mod.href === '/service-orders') {
        return (
            cleanPath === '/service-orders' ||
            (cleanPath.startsWith('/service-orders/') &&
                cleanPath !== '/service-orders/reception')
        );
    }

    return cleanPath === mod.href || cleanPath.startsWith(`${mod.href}/`);
}

export function findActiveCollapsibleGroupSlug(
    currentUrl: string,
    groups: readonly NavigationGroup[],
): string | null {
    for (const group of groups) {
        if (group.directHref) {
            continue;
        }

        if (group.modules.some((mod) => isModuleUrlActive(currentUrl, mod))) {
            return group.slug;
        }
    }

    return null;
}
