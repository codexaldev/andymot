import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    AlertCircle,
    CheckCircle2,
    ChevronDown,
    Eye,
    GitBranch,
    Globe,
    LogOut,
    Menu,
    X,
} from 'lucide-react';
import type { ReactNode } from 'react';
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
import {
    findActiveCollapsibleGroupSlug,
    getAuthorizedGroups,
    isModuleUrlActive,
} from '@/config/navigation';
import { useBrandTheme } from '@/hooks/use-brand-theme';
import {
    BRANCH_CONTEXT_MODE_LABELS,
    TAX_REGIME_LABELS,
    USER_ROLE_LABELS,
} from '@/lib/labels';
import { cn } from '@/lib/utils';
import { logout } from '@/routes';
import { update as branchContextUpdate } from '@/routes/branch-context';
import type { SharedPageProps } from '@/types';

type AppLayoutProps = {
    title: string;
    subtitle?: string;
    children: ReactNode;
};

export function AppLayout({ title, subtitle, children }: AppLayoutProps) {
    const page = usePage<SharedPageProps>();
    const { company, auth, branchContext, flash } = page.props;
    const currentUrl = page.url;
    const [mobileOpen, setMobileOpen] = useState(false);

    useBrandTheme(company);

    const authorizedGroups = getAuthorizedGroups(auth.can);
    const activeGroupSlug = findActiveCollapsibleGroupSlug(
        currentUrl,
        authorizedGroups,
    );
    const [openGroup, setOpenGroup] = useState<string | null>(activeGroupSlug);

    function toggleGroup(slug: string): void {
        setOpenGroup((prev) => (prev === slug ? null : slug));
    }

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

    function renderNavigationList(onNavigate?: () => void) {
        return (
            <nav
                aria-label="Navegación principal"
                className="flex flex-1 flex-col gap-1 overflow-y-auto p-3"
            >
                <p className="px-3 pt-1 pb-1.5 text-[11px] font-semibold tracking-wider text-muted-foreground uppercase">
                    Áreas de trabajo
                </p>

                {authorizedGroups.map((group) => {
                    const GroupIcon = group.icon;

                    // Group 1: Panel principal (direct link -> /dashboard, no submenu, no chevron)
                    if (group.directHref) {
                        const isDirectActive = isModuleUrlActive(
                            currentUrl,
                            group.modules[0],
                        );

                        return (
                            <Link
                                key={group.slug}
                                href={group.directHref}
                                onClick={onNavigate}
                                className={cn(
                                    'flex min-h-[44px] items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition-colors',
                                    isDirectActive
                                        ? 'bg-primary text-primary-foreground shadow-xs'
                                        : 'text-muted-foreground hover:bg-muted hover:text-foreground',
                                )}
                            >
                                <GroupIcon className="size-4 shrink-0" />
                                <span className="truncate">{group.title}</span>
                            </Link>
                        );
                    }

                    // Groups 2..7: Strict in-place accordion button (NEVER navigates)
                    const isOpen = openGroup === group.slug;
                    const containsActiveRoute = activeGroupSlug === group.slug;

                    return (
                        <div key={group.slug} className="flex flex-col">
                            <button
                                type="button"
                                aria-expanded={isOpen}
                                onClick={() => toggleGroup(group.slug)}
                                className={cn(
                                    'flex min-h-[44px] w-full items-center justify-between gap-2 rounded-lg px-3 py-2 text-left text-sm font-medium transition-colors',
                                    containsActiveRoute
                                        ? 'bg-accent text-accent-foreground'
                                        : 'text-muted-foreground hover:bg-muted hover:text-foreground',
                                )}
                            >
                                <span className="flex min-w-0 items-center gap-3">
                                    <GroupIcon className="size-4 shrink-0" />
                                    <span className="truncate">
                                        {group.title}
                                    </span>
                                </span>
                                <ChevronDown
                                    className={cn(
                                        'size-4 shrink-0 text-muted-foreground transition-transform duration-150',
                                        isOpen && 'rotate-180',
                                    )}
                                    aria-hidden="true"
                                />
                            </button>

                            {isOpen && (
                                <div className="mt-0.5 ml-4 flex flex-col gap-0.5 border-l pl-2.5">
                                    {group.modules.map((mod) => {
                                        const ModIcon = mod.icon;
                                        const isActive = isModuleUrlActive(
                                            currentUrl,
                                            mod,
                                        );

                                        return (
                                            <Link
                                                key={mod.id}
                                                href={mod.href}
                                                onClick={onNavigate}
                                                className={cn(
                                                    'flex min-h-[40px] items-center gap-2.5 rounded-md px-2.5 py-2 text-sm font-medium transition-colors',
                                                    isActive
                                                        ? 'bg-primary text-primary-foreground shadow-xs'
                                                        : 'text-muted-foreground hover:bg-muted hover:text-foreground',
                                                )}
                                            >
                                                <ModIcon className="size-4 shrink-0" />
                                                <span className="truncate">
                                                    {mod.title}
                                                </span>
                                            </Link>
                                        );
                                    })}
                                </div>
                            )}
                        </div>
                    );
                })}
            </nav>
        );
    }

    return (
        <>
            <Head title={`${title} | ${company.trade_name}`} />
            <div className="flex min-h-screen bg-background text-foreground">
                {/* Desktop sidebar */}
                <aside className="hidden w-64 shrink-0 flex-col border-r bg-card lg:flex">
                    <Link
                        href="/dashboard"
                        className="flex items-center gap-3 px-5 py-5 hover:bg-muted/40"
                    >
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
                    </Link>

                    <Separator />

                    {renderNavigationList()}

                    <Separator />

                    <div className="space-y-3 p-4">
                        {auth.user && (
                            <div className="space-y-1">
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
                            className="min-h-[44px] w-full justify-start"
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
                                <Link
                                    href="/dashboard"
                                    onClick={() => setMobileOpen(false)}
                                    className="flex items-center gap-2.5"
                                >
                                    <CompanyBrandMark
                                        tradeName={company.trade_name}
                                        logoUrl={company.logo_url}
                                        size="sm"
                                    />
                                    <span className="text-sm font-bold">
                                        {company.trade_name}
                                    </span>
                                </Link>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    className="min-h-[44px] min-w-[44px]"
                                    aria-label="Cerrar menú"
                                    onClick={() => setMobileOpen(false)}
                                >
                                    <X className="size-4" />
                                </Button>
                            </div>
                            <Separator />
                            {renderNavigationList(() => setMobileOpen(false))}
                            <Separator />
                            <div className="p-3">
                                <Button
                                    type="button"
                                    variant="outline"
                                    className="min-h-[44px] w-full justify-start"
                                    onClick={handleLogout}
                                >
                                    <LogOut className="size-4" />
                                    Cerrar sesión
                                </Button>
                            </div>
                        </div>
                    </div>
                )}

                {/* Main workspace */}
                <div className="flex min-w-0 flex-1 flex-col">
                    <header className="sticky top-0 z-30 flex flex-wrap items-center justify-between gap-3 border-b bg-card/95 px-4 py-3 backdrop-blur supports-[backdrop-filter]:bg-card/80 sm:px-6">
                        <div className="flex items-center gap-3">
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                className="min-h-[44px] min-w-[44px] lg:hidden"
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
                                            className="h-10 text-xs"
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
                        </div>
                    </header>

                    {/* Read-only global context banner */}
                    {branchContext?.is_global && (
                        <div className="border-b bg-amber-50 px-4 py-2 text-xs text-amber-900 sm:px-6">
                            <div className="mx-auto flex max-w-6xl items-center gap-2">
                                <Globe className="size-4 shrink-0" />
                                <span className="font-semibold">
                                    {
                                        BRANCH_CONTEXT_MODE_LABELS[
                                            branchContext.mode
                                        ]
                                    }
                                    :
                                </span>
                                <span className="flex items-center gap-1">
                                    <Eye className="size-3.5" />
                                    Modo solo lectura. Para operaciones de
                                    sucursal selecciona una sede concreta en el
                                    selector superior.
                                </span>
                            </div>
                        </div>
                    )}

                    <main className="mx-auto flex w-full max-w-6xl flex-1 flex-col gap-6 px-4 py-6 sm:px-6">
                        {flash.success && (
                            <Alert variant="success">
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
