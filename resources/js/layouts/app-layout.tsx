import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    AlertCircle,
    ArrowLeftRight,
    Award,
    Banknote,
    BellRing,
    Bike,
    Boxes,
    Building2,
    CheckCircle2,
    ClipboardCheck,
    ClipboardPlus,
    Cog,
    ContactRound,
    DatabaseBackup,
    Eye,
    FileCheck2,
    FileDigit,
    FileKey2,
    FileSpreadsheet,
    FileUp,
    GitBranch,
    Globe,
    KeyRound,
    Landmark,
    Layers,
    LayoutDashboard,
    LogOut,
    Menu,
    MonitorSmartphone,
    Package,
    Receipt,
    ScrollText,
    ShieldCheck,
    ShoppingCart,
    Store,
    Truck,
    Users,
    Vault,
    Wallet,
    Wrench,
    X,
} from 'lucide-react';
import type { ComponentType, ReactNode } from 'react';
import { useState } from 'react';
import { AlertBellMenu } from '@/components/alerts/alert-bell-menu';
import { CompanyBrandMark } from '@/components/company-brand-mark';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Separator } from '@/components/ui/separator';
import { useBrandTheme } from '@/hooks/use-brand-theme';
import {
    BRANCH_CONTEXT_MODE_LABELS,
    TAX_REGIME_LABELS,
    USER_ROLE_LABELS,
} from '@/lib/labels';
import { cn } from '@/lib/utils';
import { dashboard, logout } from '@/routes';
import { index as accountsPayableIndex } from '@/routes/accounts-payable';
import { index as accountsReceivableIndex } from '@/routes/accounts-receivable';
import { update as branchContextUpdate } from '@/routes/branch-context';
import { index as cashRegistersIndex } from '@/routes/cash-registers';
import { index as clientsIndex } from '@/routes/clients';
import { index as commissionsIndex } from '@/routes/commissions';
import { index as employeesIndex } from '@/routes/employees';
import { overview as fiscalOverview } from '@/routes/fiscal';
import { index as importsIndex } from '@/routes/imports';
import {
    index as inventoryIndex,
    kardex as inventoryKardex,
} from '@/routes/inventory';
import { index as invoicesIndex } from '@/routes/invoices';
import { index as maintenanceKitsIndex } from '@/routes/maintenance-kits';
import { index as paymentsIndex } from '@/routes/payments';
import { index as posIndex } from '@/routes/pos';
import { index as productsIndex } from '@/routes/products';
import { index as purchasesIndex } from '@/routes/purchases';
import { index as remindersIndex } from '@/routes/reminders';
import {
    create as serviceOrdersCreate,
    index as serviceOrdersIndex,
} from '@/routes/service-orders';
import { index as servicesIndex } from '@/routes/services';
import { index as auditLogIndex } from '@/routes/settings/audit-log';
import { index as backupsIndex } from '@/routes/settings/backups';
import { index as branchesIndex } from '@/routes/settings/branches';
import { edit as companyEdit } from '@/routes/settings/company';
import { index as documentSeriesIndex } from '@/routes/settings/document-series';
import { edit as electronicInvoicingEdit } from '@/routes/settings/electronic-invoicing';
import { edit as passwordEdit } from '@/routes/settings/password';
import { index as paymentCatalogsIndex } from '@/routes/settings/payment-catalogs';
import { index as sessionsIndex } from '@/routes/settings/sessions';
import { edit as twoFactorEdit } from '@/routes/settings/two-factor';
import { index as usersIndex } from '@/routes/settings/users';
import { index as suppliersIndex } from '@/routes/suppliers';
import { index as vehiclesIndex } from '@/routes/vehicles';
import type { SharedPageProps } from '@/types';

type AppLayoutProps = {
    title: string;
    subtitle?: string;
    children: ReactNode;
};

type NavItem = {
    label: string;
    href: string;
    icon: ComponentType<{ className?: string }>;
    visible: boolean;
};

export function AppLayout({ title, subtitle, children }: AppLayoutProps) {
    const page = usePage<SharedPageProps>();
    const { company, auth, branchContext, flash } = page.props;
    const currentUrl = page.url;
    const [mobileOpen, setMobileOpen] = useState(false);

    useBrandTheme(company);

    const navItems: NavItem[] = [
        {
            label: 'Panel principal',
            href: dashboard.url(),
            icon: LayoutDashboard,
            visible: true,
        },
        {
            label: 'Control de patio',
            href: serviceOrdersIndex.url(),
            icon: ClipboardCheck,
            visible: auth.can.view_service_orders,
        },
        {
            label: 'Recepción móvil',
            href: serviceOrdersCreate.url(),
            icon: ClipboardPlus,
            visible: auth.can.create_service_orders,
        },
        {
            label: 'Punto de Venta (POS)',
            href: posIndex.url(),
            icon: Store,
            visible: auth.can.use_pos,
        },
        {
            label: 'Comprobantes',
            href: invoicesIndex.url(),
            icon: FileCheck2,
            visible: auth.can.view_invoices,
        },
        {
            label: 'Pagos y adelantos',
            href: paymentsIndex.url(),
            icon: Banknote,
            visible: auth.can.view_payments,
        },
        {
            label: 'Caja chica',
            href: cashRegistersIndex.url(),
            icon: Vault,
            visible: auth.can.view_cash_registers,
        },
        {
            label: 'Cuentas por cobrar',
            href: accountsReceivableIndex.url(),
            icon: Wallet,
            visible: auth.can.view_receivables,
        },
        {
            label: 'Cuentas por pagar',
            href: accountsPayableIndex.url(),
            icon: Receipt,
            visible: auth.can.view_payables,
        },
        {
            label: 'Kits de mantenimiento',
            href: maintenanceKitsIndex.url(),
            icon: Layers,
            visible: auth.can.view_maintenance_kits,
        },
        {
            label: 'Clientes',
            href: clientsIndex.url(),
            icon: ContactRound,
            visible: auth.can.view_clients,
        },
        {
            label: 'Mototaxis Bajaj',
            href: vehiclesIndex.url(),
            icon: Bike,
            visible: auth.can.view_vehicles,
        },
        {
            label: 'Empleados y mecánicos',
            href: employeesIndex.url(),
            icon: Wrench,
            visible: auth.can.view_employees,
        },
        {
            label: 'Comisiones',
            href: commissionsIndex.url(),
            icon: Award,
            visible: auth.can.view_commissions,
        },
        {
            label: 'Recordatorios',
            href: remindersIndex.url(),
            icon: BellRing,
            visible: auth.can.view_reminders,
        },
        {
            label: 'Repuestos',
            href: productsIndex.url(),
            icon: Package,
            visible: auth.can.view_products,
        },
        {
            label: 'Inventario',
            href: inventoryIndex.url(),
            icon: Boxes,
            visible: auth.can.view_inventory,
        },
        {
            label: 'Kardex',
            href: inventoryKardex.url(),
            icon: ArrowLeftRight,
            visible: auth.can.view_inventory,
        },
        {
            label: 'Compras',
            href: purchasesIndex.url(),
            icon: ShoppingCart,
            visible: auth.can.view_purchases,
        },
        {
            label: 'Servicios y mano de obra',
            href: servicesIndex.url(),
            icon: Cog,
            visible: auth.can.view_services,
        },
        {
            label: 'Proveedores',
            href: suppliersIndex.url(),
            icon: Truck,
            visible: auth.can.view_suppliers,
        },
        {
            label: 'Importador CSV',
            href: importsIndex.url(),
            icon: FileUp,
            visible: auth.can.execute_imports,
        },
        {
            label: 'Series documentales',
            href: documentSeriesIndex.url(),
            icon: FileDigit,
            visible: auth.can.view_document_series,
        },
        {
            label: 'Medios de pago',
            href: paymentCatalogsIndex.url(),
            icon: Landmark,
            visible: auth.can.view_payment_catalogs,
        },
        {
            label: 'Vista fiscal',
            href: fiscalOverview.url(),
            icon: FileSpreadsheet,
            visible: auth.can.view_fiscal,
        },
        {
            label: 'Sucursales',
            href: branchesIndex.url(),
            icon: GitBranch,
            visible: auth.can.manage_branches,
        },
        {
            label: 'Usuarios y roles',
            href: usersIndex.url(),
            icon: Users,
            visible: auth.can.manage_users,
        },
        {
            label: 'Empresa y tributos',
            href: companyEdit.url(),
            icon: Building2,
            visible: auth.can.manage_company_settings,
        },
        {
            label: 'Facturación SUNAT',
            href: electronicInvoicingEdit.url(),
            icon: FileKey2,
            visible: auth.can.manage_electronic_invoicing,
        },
        {
            label: 'Bitácora de auditoría',
            href: auditLogIndex.url(),
            icon: ScrollText,
            visible: auth.can.view_audit_log,
        },
        {
            label: 'Respaldos y continuidad',
            href: backupsIndex.url(),
            icon: DatabaseBackup,
            visible: auth.can.manage_backups,
        },
        {
            label: 'Seguridad 2FA',
            href: twoFactorEdit.url(),
            icon: ShieldCheck,
            visible: true,
        },
        {
            label: 'Sesiones activas',
            href: sessionsIndex.url(),
            icon: MonitorSmartphone,
            visible: true,
        },
        {
            label: 'Cambiar contraseña',
            href: passwordEdit.url(),
            icon: KeyRound,
            visible: true,
        },
    ];

    const visibleNavItems = navItems.filter((item) => item.visible);

    const currentContextValue = branchContext
        ? branchContext.mode === 'branch' && branchContext.current_branch
            ? `branch:${branchContext.current_branch.id}`
            : branchContext.mode
        : '';

    function handleContextChange(nextValue: string): void {
        if (nextValue.startsWith('branch:')) {
            const branchId = Number.parseInt(
                nextValue.slice('branch:'.length),
                10,
            );
            router.put(
                branchContextUpdate.url(),
                { mode: 'branch', branch_id: branchId },
                { preserveScroll: true },
            );

            return;
        }

        router.put(
            branchContextUpdate.url(),
            { mode: nextValue, branch_id: null },
            { preserveScroll: true },
        );
    }

    function handleLogout(): void {
        router.post(logout.url());
    }

    return (
        <>
            <Head title={`${title} | ${company.trade_name}`} />
            <div className="flex min-h-screen bg-background text-foreground">
                {/* Desktop sidebar */}
                <aside className="hidden w-64 shrink-0 flex-col border-r bg-card lg:flex">
                    <div className="flex items-center gap-3 px-5 py-5">
                        <CompanyBrandMark
                            tradeName={company.trade_name}
                            logoUrl={company.logo_url}
                            size="md"
                        />
                        <div className="min-w-0">
                            <p className="truncate text-sm font-bold text-foreground">
                                {company.trade_name}
                            </p>
                            <p className="truncate text-xs text-muted-foreground">
                                {TAX_REGIME_LABELS[company.tax_regime]}
                            </p>
                        </div>
                    </div>

                    <Separator />

                    <nav
                        aria-label="Navegación principal"
                        className="flex flex-1 flex-col gap-1 overflow-y-auto p-3"
                    >
                        {visibleNavItems.map((item) => {
                            const Icon = item.icon;
                            const isActive =
                                item.href === serviceOrdersIndex.url()
                                    ? currentUrl === item.href ||
                                      currentUrl.startsWith(`${item.href}?`) ||
                                      (currentUrl.startsWith(`${item.href}/`) &&
                                          !currentUrl.startsWith(
                                              serviceOrdersCreate.url(),
                                          ))
                                    : currentUrl === item.href ||
                                      currentUrl.startsWith(`${item.href}?`) ||
                                      currentUrl.startsWith(`${item.href}/`);

                            return (
                                <Link
                                    key={item.href}
                                    href={item.href}
                                    className={cn(
                                        'flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition-colors',
                                        isActive
                                            ? 'bg-primary text-primary-foreground shadow-xs'
                                            : 'text-muted-foreground hover:bg-muted hover:text-foreground',
                                    )}
                                >
                                    <Icon className="size-4 shrink-0" />
                                    <span>{item.label}</span>
                                </Link>
                            );
                        })}
                    </nav>

                    <Separator />

                    <div className="space-y-3 p-4">
                        {auth.user && (
                            <div className="min-w-0 space-y-1">
                                <p className="truncate text-sm font-medium text-foreground">
                                    {auth.user.name}
                                </p>
                                <p className="truncate text-xs text-muted-foreground">
                                    {auth.user.email}
                                </p>
                                {auth.user.role && (
                                    <Badge variant="secondary">
                                        {USER_ROLE_LABELS[auth.user.role]}
                                    </Badge>
                                )}
                            </div>
                        )}
                        <Button
                            type="button"
                            variant="outline"
                            className="w-full justify-start"
                            onClick={handleLogout}
                        >
                            <LogOut className="size-4" />
                            Cerrar sesión
                        </Button>
                    </div>
                </aside>

                {/* Mobile navigation drawer */}
                {mobileOpen && (
                    <div className="fixed inset-0 z-50 flex lg:hidden">
                        <div
                            className="fixed inset-0 bg-slate-950/50"
                            onClick={() => setMobileOpen(false)}
                            aria-hidden="true"
                        />
                        <div className="relative z-10 flex w-72 max-w-[85vw] flex-col bg-card shadow-xl">
                            <div className="flex items-center justify-between px-4 py-4">
                                <div className="flex items-center gap-2.5">
                                    <CompanyBrandMark
                                        tradeName={company.trade_name}
                                        logoUrl={company.logo_url}
                                        size="sm"
                                    />
                                    <span className="text-sm font-bold">
                                        {company.trade_name}
                                    </span>
                                </div>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    aria-label="Cerrar menú"
                                    onClick={() => setMobileOpen(false)}
                                >
                                    <X className="size-4" />
                                </Button>
                            </div>
                            <Separator />
                            <nav
                                aria-label="Navegación móvil"
                                className="flex flex-1 flex-col gap-1 overflow-y-auto p-3"
                            >
                                {visibleNavItems.map((item) => {
                                    const Icon = item.icon;
                                    const isActive =
                                        item.href === serviceOrdersIndex.url()
                                            ? currentUrl === item.href ||
                                              currentUrl.startsWith(
                                                  `${item.href}?`,
                                              ) ||
                                              (currentUrl.startsWith(
                                                  `${item.href}/`,
                                              ) &&
                                                  !currentUrl.startsWith(
                                                      serviceOrdersCreate.url(),
                                                  ))
                                            : currentUrl === item.href ||
                                              currentUrl.startsWith(
                                                  `${item.href}?`,
                                              ) ||
                                              currentUrl.startsWith(
                                                  `${item.href}/`,
                                              );

                                    return (
                                        <Link
                                            key={item.href}
                                            href={item.href}
                                            onClick={() => setMobileOpen(false)}
                                            className={cn(
                                                'flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium',
                                                isActive
                                                    ? 'bg-primary text-primary-foreground'
                                                    : 'text-muted-foreground hover:bg-muted hover:text-foreground',
                                            )}
                                        >
                                            <Icon className="size-4 shrink-0" />
                                            <span>{item.label}</span>
                                        </Link>
                                    );
                                })}
                            </nav>
                            <Separator />
                            <div className="p-4">
                                <Button
                                    type="button"
                                    variant="outline"
                                    className="w-full justify-start"
                                    onClick={handleLogout}
                                >
                                    <LogOut className="size-4" />
                                    Cerrar sesión
                                </Button>
                            </div>
                        </div>
                    </div>
                )}

                {/* Main content */}
                <div className="flex min-w-0 flex-1 flex-col">
                    <header className="sticky top-0 z-20 flex min-h-16 flex-wrap items-center justify-between gap-3 border-b bg-card/95 px-4 py-2 backdrop-blur-xs lg:px-8">
                        <div className="flex items-center gap-3">
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                className="lg:hidden"
                                aria-label="Abrir menú"
                                onClick={() => setMobileOpen(true)}
                            >
                                <Menu className="size-5" />
                            </Button>
                            <div>
                                <h1 className="text-lg font-semibold tracking-tight text-foreground">
                                    {title}
                                </h1>
                                {subtitle && (
                                    <p className="hidden text-xs text-muted-foreground sm:block">
                                        {subtitle}
                                    </p>
                                )}
                            </div>
                        </div>

                        <div className="flex flex-wrap items-center gap-2">
                            <AlertBellMenu />
                            {branchContext && branchContext.can_switch ? (
                                <div className="w-60 sm:w-64">
                                    <Select
                                        value={currentContextValue}
                                        onValueChange={handleContextChange}
                                    >
                                        <SelectTrigger
                                            aria-label="Selector de sucursal y contexto"
                                            className="h-9 text-xs"
                                        >
                                            <SelectValue placeholder="Seleccionar sucursal" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {branchContext.can_global_operational && (
                                                <SelectItem value="global_operational">
                                                    Vista Global Operativa (Solo
                                                    lectura)
                                                </SelectItem>
                                            )}
                                            {branchContext.can_global_fiscal && (
                                                <SelectItem value="global_fiscal">
                                                    Vista Fiscal Global (Solo
                                                    lectura)
                                                </SelectItem>
                                            )}
                                            {branchContext.available_branches.map(
                                                (branch) => (
                                                    <SelectItem
                                                        key={branch.id}
                                                        value={`branch:${branch.id}`}
                                                    >
                                                        {branch.code} —{' '}
                                                        {branch.name}
                                                        {branch.is_main
                                                            ? ' (Principal)'
                                                            : ''}
                                                    </SelectItem>
                                                ),
                                            )}
                                        </SelectContent>
                                    </Select>
                                </div>
                            ) : branchContext?.current_branch ? (
                                <Badge
                                    variant="outline"
                                    className="gap-1.5 py-1"
                                >
                                    <GitBranch className="size-3.5" />
                                    {branchContext.current_branch.code} —{' '}
                                    {branchContext.current_branch.name}
                                </Badge>
                            ) : null}

                            <Badge variant="secondary">
                                {company.currency_code} (
                                {company.currency_symbol})
                            </Badge>
                        </div>
                    </header>

                    <main className="mx-auto w-full max-w-6xl flex-1 space-y-6 p-4 lg:p-8">
                        {branchContext?.is_global && (
                            <Alert variant="warning">
                                <Globe />
                                <AlertDescription className="flex flex-wrap items-center gap-2">
                                    <span className="font-semibold">
                                        {
                                            BRANCH_CONTEXT_MODE_LABELS[
                                                branchContext.mode
                                            ]
                                        }
                                        :
                                    </span>
                                    <span>
                                        Las escrituras operativas están
                                        bloqueadas en modo global. Selecciona
                                        una sucursal activa para operar.
                                    </span>
                                    <Badge variant="outline" className="gap-1">
                                        <Eye className="size-3" />
                                        Solo lectura operativa
                                    </Badge>
                                </AlertDescription>
                            </Alert>
                        )}

                        {flash.success && (
                            <Alert variant="success" role="status">
                                <CheckCircle2 />
                                <AlertDescription>
                                    {flash.success}
                                </AlertDescription>
                            </Alert>
                        )}
                        {flash.error && (
                            <Alert variant="destructive">
                                <AlertCircle />
                                <AlertDescription>
                                    {flash.error}
                                </AlertDescription>
                            </Alert>
                        )}

                        {children}
                    </main>
                </div>
            </div>
        </>
    );
}
