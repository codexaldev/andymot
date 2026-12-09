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
    description: string;
    href: string;
    icon: LucideIcon;
    permission: NavigationPermissionKey | null;
    matchExactOnly?: boolean;
};

export type NavigationBlock = {
    slug: string;
    title: string;
    description: string;
    icon: LucideIcon;
    modules: NavigationModule[];
};

/**
 * Single source of truth for CODEXAL block-based navigation (Prompt C).
 * Note: UI visibility is strictly convenience; real authorization is enforced by Laravel backend middleware/policies.
 * Omitted module: `/reports/sales` (does not exist in the current project).
 */
export const NAVIGATION_BLOCKS: readonly NavigationBlock[] = [
    {
        slug: 'panel-principal',
        title: 'Panel principal',
        description:
            'Indicadores operativos, financieros, tributarios y evolución en tiempo real.',
        icon: LayoutDashboard,
        modules: [
            {
                id: 'dashboard',
                title: 'Panel principal',
                description:
                    'KPIs de patio, stock crítico, caja del día, CxC/CxP, IGV referencial y gráficas.',
                href: '/dashboard',
                icon: LayoutDashboard,
                permission: null,
            },
        ],
    },
    {
        slug: 'operaciones-servicios',
        title: 'Operaciones y servicios',
        description:
            'Recepción de mototaxis Bajaj, control de patio, mano de obra, kits y recordatorios.',
        icon: Wrench,
        modules: [
            {
                id: 'service-orders',
                title: 'Control de patio',
                description:
                    'Seguimiento de órdenes activas, estados, fotos de inspección y liquidación.',
                href: '/service-orders',
                icon: ClipboardCheck,
                permission: 'view_service_orders',
            },
            {
                id: 'service-orders-reception',
                title: 'Recepción móvil',
                description:
                    'Ingreso rápido de mototaxis 3 ruedas con checklist, fotos y contingencia offline.',
                href: '/service-orders/reception',
                icon: ClipboardPlus,
                permission: 'create_service_orders',
                matchExactOnly: true,
            },
            {
                id: 'services',
                title: 'Servicios y mano de obra',
                description:
                    'Catálogo de servicios de taller, códigos SUNAT ZZ y tarifas por sucursal.',
                href: '/services',
                icon: Cog,
                permission: 'view_services',
            },
            {
                id: 'maintenance-kits',
                title: 'Kits de mantenimiento',
                description:
                    'Paquetes prearmados de repuestos y mano de obra para aplicación en 1 clic.',
                href: '/maintenance-kits',
                icon: Layers,
                permission: 'view_maintenance_kits',
            },
            {
                id: 'reminders',
                title: 'Recordatorios',
                description:
                    'Bandeja de mantenimientos preventivos (+1/+3/+6 meses o km) y seguimiento WhatsApp.',
                href: '/reminders',
                icon: BellRing,
                permission: 'view_reminders',
            },
        ],
    },
    {
        slug: 'ventas-finanzas',
        title: 'Ventas y finanzas',
        description:
            'Punto de venta, comprobantes SUNAT, pagos, caja chica, créditos y comisiones.',
        icon: Wallet,
        modules: [
            {
                id: 'pos',
                title: 'Punto de Venta (POS)',
                description:
                    'Venta rápida de mostrador con lector de barras, boletas, facturas y cotizaciones.',
                href: '/pos',
                icon: Store,
                permission: 'use_pos',
            },
            {
                id: 'invoices',
                title: 'Comprobantes',
                description:
                    'Boletas, facturas, notas internas, notas de crédito/débito, bajas y PDFs con QR.',
                href: '/invoices',
                icon: FileCheck2,
                permission: 'view_invoices',
            },
            {
                id: 'payments',
                title: 'Pagos y adelantos',
                description:
                    'Cobros a clientes, adelantos de taller, abonos a proveedores e imputaciones.',
                href: '/payments',
                icon: Banknote,
                permission: 'view_payments',
            },
            {
                id: 'cash-registers',
                title: 'Caja chica',
                description:
                    'Apertura de turno, ingresos/egresos manuales con sustento y arqueo de cierre.',
                href: '/cash-registers',
                icon: Vault,
                permission: 'view_cash_registers',
            },
            {
                id: 'accounts-receivable',
                title: 'Cuentas por cobrar',
                description:
                    'Saldos pendientes de clientes, créditos vencidos y cobro directo.',
                href: '/accounts-receivable',
                icon: Wallet,
                permission: 'view_receivables',
            },
            {
                id: 'accounts-payable',
                title: 'Cuentas por pagar',
                description:
                    'Control de facturas de proveedores a crédito, vencimientos y abonos.',
                href: '/accounts-payable',
                icon: Receipt,
                permission: 'view_payables',
            },
            {
                id: 'commissions',
                title: 'Comisiones',
                description:
                    'Libro inmutable de comisiones por mano de obra y reversas compensatorias.',
                href: '/commissions',
                icon: Award,
                permission: 'view_commissions',
            },
            {
                id: 'fiscal-overview',
                title: 'Vista fiscal',
                description:
                    'Resumen tributario de solo lectura por sucursal o consolidado global.',
                href: '/fiscal/overview',
                icon: FileSpreadsheet,
                permission: 'view_fiscal',
            },
        ],
    },
    {
        slug: 'inventario-compras',
        title: 'Inventario y compras',
        description:
            'Catálogo de repuestos Bajaj, stock disponible/reservado, Kardex, compras y CSV.',
        icon: Boxes,
        modules: [
            {
                id: 'products',
                title: 'Repuestos',
                description:
                    'Catálogo de repuestos originales/alternativos, códigos OEM y precios por sucursal.',
                href: '/products',
                icon: Package,
                permission: 'view_products',
            },
            {
                id: 'inventory',
                title: 'Inventario',
                description:
                    'Stock físico, reservado, disponible, ajustes manuales y cierres mensuales.',
                href: '/inventory',
                icon: Boxes,
                permission: 'view_inventory',
                matchExactOnly: true,
            },
            {
                id: 'kardex',
                title: 'Kardex',
                description:
                    'Libro inmutable de movimientos de inventario y costo promedio ponderado (CPP).',
                href: '/inventory/kardex',
                icon: ArrowLeftRight,
                permission: 'view_inventory',
            },
            {
                id: 'purchases',
                title: 'Compras',
                description:
                    'Registro de compras a proveedores en PEN/USD, crédito fiscal y devoluciones.',
                href: '/purchases',
                icon: ShoppingCart,
                permission: 'view_purchases',
            },
            {
                id: 'suppliers',
                title: 'Proveedores',
                description:
                    'Directorio compartido de proveedores, RUC y datos de contacto.',
                href: '/suppliers',
                icon: Truck,
                permission: 'view_suppliers',
            },
            {
                id: 'imports',
                title: 'Importador CSV',
                description:
                    'Carga masiva en 2 pasos (vista previa + confirmación atómica) con saldos iniciales.',
                href: '/imports',
                icon: FileUp,
                permission: 'execute_imports',
            },
        ],
    },
    {
        slug: 'clientes-personal',
        title: 'Clientes y personal',
        description:
            'Propietarios, mototaxis Bajaj con historial técnico y mecánicos de sucursal.',
        icon: Users,
        modules: [
            {
                id: 'clients',
                title: 'Clientes',
                description:
                    'Registro de clientes DNI/RUC/CE, consentimientos WhatsApp y consulta de documento.',
                href: '/clients',
                icon: ContactRound,
                permission: 'view_clients',
            },
            {
                id: 'vehicles',
                title: 'Mototaxis Bajaj',
                description:
                    'Parque vehicular Torito/Maxima, transferencias de dueño e historial técnico.',
                href: '/vehicles',
                icon: Bike,
                permission: 'view_vehicles',
            },
            {
                id: 'employees',
                title: 'Empleados y mecánicos',
                description:
                    'Personal de taller por sucursal, especialidad y esquema de comisiones.',
                href: '/employees',
                icon: Wrench,
                permission: 'view_employees',
            },
        ],
    },
    {
        slug: 'configuracion-sistema',
        title: 'Configuración del sistema',
        description:
            'Sucursales, usuarios, identidad de empresa, series documentales, pagos y SUNAT.',
        icon: Settings,
        modules: [
            {
                id: 'branches',
                title: 'Sucursales',
                description:
                    'Gestión de sedes, códigos de establecimiento SUNAT y estado operativo.',
                href: '/settings/branches',
                icon: GitBranch,
                permission: 'manage_branches',
            },
            {
                id: 'users',
                title: 'Usuarios y roles',
                description:
                    'Cuentas de acceso, roles RBAC, sucursal asignada y bloqueo anti-escalada.',
                href: '/settings/users',
                icon: Users,
                permission: 'manage_users',
            },
            {
                id: 'company',
                title: 'Empresa y tributos',
                description:
                    'Razón social, RUC, régimen tributario, logotipo, colores y plantillas WhatsApp.',
                href: '/settings/company',
                icon: Building2,
                permission: 'manage_company_settings',
            },
            {
                id: 'document-series',
                title: 'Series documentales',
                description:
                    'Series internas (OS, NV, COT) y series SUNAT (F, B, FC, BC, FD, BD) por sucursal.',
                href: '/settings/document-series',
                icon: FileDigit,
                permission: 'view_document_series',
            },
            {
                id: 'payment-catalogs',
                title: 'Medios de pago',
                description:
                    'Cuentas bancarias, billeteras Yape/Plin y condiciones de crédito.',
                href: '/settings/payment-catalogs',
                icon: Landmark,
                permission: 'view_payment_catalogs',
            },
            {
                id: 'electronic-invoicing',
                title: 'Facturación SUNAT',
                description:
                    'Proveedor PSE/OSE, credenciales cifradas, certificado digital y prueba de conexión.',
                href: '/settings/electronic-invoicing',
                icon: FileKey2,
                permission: 'manage_electronic_invoicing',
            },
        ],
    },
    {
        slug: 'seguridad-auditoria',
        title: 'Seguridad y auditoría',
        description:
            'Bitácora inmutable de eventos críticos y respaldos completos de continuidad.',
        icon: ShieldCheck,
        modules: [
            {
                id: 'audit-log',
                title: 'Bitácora de auditoría',
                description:
                    'Registro auditable de acciones financieras, inventario, seguridad y SUNAT.',
                href: '/settings/audit-log',
                icon: ScrollText,
                permission: 'view_audit_log',
            },
            {
                id: 'backups',
                title: 'Respaldos y continuidad',
                description:
                    'Backups completos (BD + archivos privados) y verificación de integridad SHA-256.',
                href: '/settings/backups',
                icon: DatabaseBackup,
                permission: 'manage_backups',
            },
        ],
    },
];

/**
 * "Mi cuenta" — Always accessible to every authenticated user regardless of role.
 */
export const ACCOUNT_MODULES: readonly NavigationModule[] = [
    {
        id: 'account-password',
        title: 'Cambiar contraseña',
        description: 'Actualiza tu contraseña de acceso al sistema.',
        href: '/settings/password',
        icon: KeyRound,
        permission: null,
    },
    {
        id: 'account-two-factor',
        title: 'Seguridad 2FA',
        description: 'Configura y gestiona tu autenticación en dos pasos.',
        href: '/settings/two-factor',
        icon: ShieldCheck,
        permission: null,
    },
    {
        id: 'account-sessions',
        title: 'Sesiones activas',
        description:
            'Consulta dispositivos conectados y cierra sesiones remotas.',
        href: '/settings/sessions',
        icon: MonitorSmartphone,
        permission: null,
    },
];

export function canAccessModule(
    module: NavigationModule,
    can: AuthPermissions,
): boolean {
    if (module.permission === null) {
        return true;
    }

    return Boolean(can[module.permission]);
}

export function getAuthorizedBlocks(can: AuthPermissions): NavigationBlock[] {
    return NAVIGATION_BLOCKS.map((block) => ({
        ...block,
        modules: block.modules.filter((mod) => canAccessModule(mod, can)),
    })).filter((block) => block.modules.length > 0);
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

export function findActiveBlockForUrl(
    currentUrl: string,
    blocks: readonly NavigationBlock[],
): NavigationBlock | null {
    const cleanPath = currentUrl.split('?')[0];

    if (cleanPath.startsWith('/blocks/')) {
        const slug = cleanPath.slice('/blocks/'.length).split('/')[0];
        return blocks.find((b) => b.slug === slug) ?? null;
    }

    for (const block of blocks) {
        for (const mod of block.modules) {
            if (isModuleUrlActive(currentUrl, mod)) {
                return block;
            }
        }
    }

    return null;
}

export function isAccountUrl(currentUrl: string): boolean {
    const cleanPath = currentUrl.split('?')[0];

    return ACCOUNT_MODULES.some(
        (mod) => cleanPath === mod.href || cleanPath.startsWith(`${mod.href}/`),
    );
}
