import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    AlertCircle,
    Building2,
    CheckCircle2,
    KeyRound,
    LayoutDashboard,
    LogOut,
    Menu,
    MonitorSmartphone,
    X,
} from 'lucide-react';
import type { ComponentType, ReactNode } from 'react';
import { useState } from 'react';
import { CompanyBrandMark } from '@/components/company-brand-mark';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Separator } from '@/components/ui/separator';
import { useBrandTheme } from '@/hooks/use-brand-theme';
import { TAX_REGIME_LABELS } from '@/lib/labels';
import { cn } from '@/lib/utils';
import { dashboard, logout } from '@/routes';
import { edit as companyEdit } from '@/routes/settings/company';
import { edit as passwordEdit } from '@/routes/settings/password';
import { index as sessionsIndex } from '@/routes/settings/sessions';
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
    const { company, auth, flash } = page.props;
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
            label: 'Empresa y tributos',
            href: companyEdit.url(),
            icon: Building2,
            visible: auth.can.manage_company_settings,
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

    function handleLogout(): void {
        router.post(logout.url());
    }

    const visibleNavItems = navItems.filter((item) => item.visible);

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
                        className="flex flex-1 flex-col gap-1 p-3"
                    >
                        {visibleNavItems.map((item) => {
                            const Icon = item.icon;
                            const isActive =
                                currentUrl === item.href ||
                                currentUrl.startsWith(`${item.href}?`);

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
                            <div className="min-w-0 space-y-0.5">
                                <p className="truncate text-sm font-medium text-foreground">
                                    {auth.user.name}
                                </p>
                                <p className="truncate text-xs text-muted-foreground">
                                    {auth.user.email}
                                </p>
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
                                className="flex flex-1 flex-col gap-1 p-3"
                            >
                                {visibleNavItems.map((item) => {
                                    const Icon = item.icon;
                                    const isActive =
                                        currentUrl === item.href ||
                                        currentUrl.startsWith(`${item.href}?`);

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
                    <header className="sticky top-0 z-20 flex h-16 items-center justify-between gap-4 border-b bg-card/95 px-4 backdrop-blur-xs lg:px-8">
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

                        <div className="flex items-center gap-2">
                            <Badge variant="secondary">
                                {company.currency_code} (
                                {company.currency_symbol})
                            </Badge>
                            <Badge variant="outline">
                                {company.tax_regime}
                            </Badge>
                        </div>
                    </header>

                    <main className="mx-auto w-full max-w-6xl flex-1 space-y-6 p-4 lg:p-8">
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
