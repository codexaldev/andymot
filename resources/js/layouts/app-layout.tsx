import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    AlertCircle,
    CheckCircle2,
    ChevronDown,
    GitBranch,
    LogOut,
    Menu,
    X,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import { AlertBellMenu } from '@/components/alerts/alert-bell-menu';
import { BrandLogo, ChristmasBackdrop } from '@/components/christmas';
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
import { CHRISTMAS_THEME_ENABLED } from '@/config/theme';
import { useBrandTheme } from '@/hooks/use-brand-theme';
import { TAX_REGIME_LABELS, USER_ROLE_LABELS } from '@/lib/labels';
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
                <p
                    className={cn(
                        'px-3 pt-1 pb-1.5 text-[11px] font-semibold tracking-wider uppercase',
                        CHRISTMAS_THEME_ENABLED
                            ? 'text-emerald-200/60'
                            : 'text-muted-foreground',
                    )}
                >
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
                                    'flex min-h-[44px] items-center gap-3 px-3 py-2 text-sm font-medium transition-colors',
                                    CHRISTMAS_THEME_ENABLED
                                        ? 'rounded-xl'
                                        : 'rounded-lg',
                                    isDirectActive
                                        ? CHRISTMAS_THEME_ENABLED
                                            ? 'bg-[#116140] text-white shadow-sm'
                                            : 'bg-primary text-primary-foreground shadow-xs'
                                        : CHRISTMAS_THEME_ENABLED
                                          ? 'text-emerald-50/80 hover:bg-white/5 hover:text-white'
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
                                    'flex min-h-[44px] w-full items-center justify-between gap-2 px-3 py-2 text-left text-sm font-medium transition-colors',
                                    CHRISTMAS_THEME_ENABLED
                                        ? 'rounded-xl'
                                        : 'rounded-lg',
                                    containsActiveRoute
                                        ? CHRISTMAS_THEME_ENABLED
                                            ? 'bg-white/10 text-white'
                                            : 'bg-accent text-accent-foreground'
                                        : CHRISTMAS_THEME_ENABLED
                                          ? 'text-emerald-50/80 hover:bg-white/5 hover:text-white'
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
                                        'size-4 shrink-0 transition-transform duration-150',
                                        CHRISTMAS_THEME_ENABLED
                                            ? 'text-emerald-200/60'
                                            : 'text-muted-foreground',
                                        isOpen && 'rotate-180',
                                    )}
                                    aria-hidden="true"
                                />
                            </button>

                            {isOpen && (
                                <div
                                    className={cn(
                                        'mt-0.5 ml-4 flex flex-col gap-0.5 border-l pl-2.5',
                                        CHRISTMAS_THEME_ENABLED &&
                                            'border-white/15',
                                    )}
                                >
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
                                                    'flex min-h-[40px] items-center gap-2.5 px-2.5 py-2 text-sm font-medium transition-colors',
                                                    CHRISTMAS_THEME_ENABLED
                                                        ? 'rounded-xl'
                                                        : 'rounded-md',
                                                    isActive
                                                        ? CHRISTMAS_THEME_ENABLED
                                                            ? 'bg-[#116140] text-white shadow-sm'
                                                            : 'bg-primary text-primary-foreground shadow-xs'
                                                        : CHRISTMAS_THEME_ENABLED
                                                          ? 'text-emerald-50/75 hover:bg-white/5 hover:text-white'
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
                <aside
                    className={cn(
                        'hidden w-64 shrink-0 flex-col border-r lg:flex',
                        CHRISTMAS_THEME_ENABLED
                            ? 'border-white/10 bg-[#041810] text-white'
                            : 'bg-card',
                    )}
                >
                    <Link
                        href="/dashboard"
                        className={cn(
                            'flex items-center gap-3 px-5 py-5 transition-colors',
                            CHRISTMAS_THEME_ENABLED
                                ? 'hover:bg-white/5'
                                : 'hover:bg-muted/40',
                        )}
                    >
                        <BrandLogo
                            tradeName={company.trade_name}
                            logoUrl={company.logo_url}
                            size="md"
                        />
                        <div className="min-w-0">
                            <p
                                className={cn(
                                    'truncate text-sm font-bold',
                                    CHRISTMAS_THEME_ENABLED
                                        ? 'text-white'
                                        : 'text-foreground',
                                )}
                            >
                                {company.trade_name}
                            </p>
                            <p
                                className={cn(
                                    'truncate text-xs',
                                    CHRISTMAS_THEME_ENABLED
                                        ? 'text-emerald-200/70'
                                        : 'text-muted-foreground',
                                )}
                            >
                                {TAX_REGIME_LABELS[company.tax_regime]}
                            </p>
                        </div>
                    </Link>

                    <Separator
                        className={cn(CHRISTMAS_THEME_ENABLED && 'bg-white/10')}
                    />

                    {renderNavigationList()}

                    <Separator
                        className={cn(CHRISTMAS_THEME_ENABLED && 'bg-white/10')}
                    />

                    <div className="space-y-3 p-4">
                        {auth.user && (
                            <div className="space-y-1">
                                <p
                                    className={cn(
                                        'truncate text-sm font-medium',
                                        CHRISTMAS_THEME_ENABLED
                                            ? 'text-white'
                                            : 'text-foreground',
                                    )}
                                >
                                    {auth.user.name}
                                </p>
                                <p
                                    className={cn(
                                        'truncate text-xs',
                                        CHRISTMAS_THEME_ENABLED
                                            ? 'text-emerald-200/70'
                                            : 'text-muted-foreground',
                                    )}
                                >
                                    {auth.user.email}
                                </p>
                                {auth.user.role && (
                                    <Badge
                                        variant="secondary"
                                        className={cn(
                                            CHRISTMAS_THEME_ENABLED &&
                                                'border border-emerald-500/25 bg-emerald-900/70 text-emerald-100',
                                        )}
                                    >
                                        {USER_ROLE_LABELS[auth.user.role]}
                                    </Badge>
                                )}
                            </div>
                        )}
                        <Button
                            type="button"
                            variant="outline"
                            className={cn(
                                'min-h-[44px] w-full justify-start',
                                CHRISTMAS_THEME_ENABLED &&
                                    'rounded-xl border-white/15 bg-white/5 text-emerald-50 hover:bg-white/10 hover:text-white',
                            )}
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
                            className="fixed inset-0 bg-slate-950/60"
                            onClick={() => setMobileOpen(false)}
                            aria-hidden="true"
                        />
                        <div
                            className={cn(
                                'relative z-10 flex w-72 max-w-[85vw] flex-col shadow-xl',
                                CHRISTMAS_THEME_ENABLED
                                    ? 'border-r border-white/10 bg-[#041810] text-white'
                                    : 'bg-card',
                            )}
                        >
                            <div className="flex items-center justify-between px-4 py-4">
                                <Link
                                    href="/dashboard"
                                    onClick={() => setMobileOpen(false)}
                                    className="flex items-center gap-2.5"
                                >
                                    <BrandLogo
                                        tradeName={company.trade_name}
                                        logoUrl={company.logo_url}
                                        size="sm"
                                    />
                                    <span
                                        className={cn(
                                            'text-sm font-bold',
                                            CHRISTMAS_THEME_ENABLED &&
                                                'text-white',
                                        )}
                                    >
                                        {company.trade_name}
                                    </span>
                                </Link>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    className={cn(
                                        'min-h-[44px] min-w-[44px]',
                                        CHRISTMAS_THEME_ENABLED &&
                                            'text-emerald-100 hover:bg-white/10 hover:text-white',
                                    )}
                                    aria-label="Cerrar menú"
                                    onClick={() => setMobileOpen(false)}
                                >
                                    <X className="size-4" />
                                </Button>
                            </div>
                            <Separator
                                className={cn(
                                    CHRISTMAS_THEME_ENABLED && 'bg-white/10',
                                )}
                            />
                            {renderNavigationList(() => setMobileOpen(false))}
                            <Separator
                                className={cn(
                                    CHRISTMAS_THEME_ENABLED && 'bg-white/10',
                                )}
                            />
                            <div className="p-3">
                                <Button
                                    type="button"
                                    variant="outline"
                                    className={cn(
                                        'min-h-[44px] w-full justify-start',
                                        CHRISTMAS_THEME_ENABLED &&
                                            'rounded-xl border-white/15 bg-white/5 text-emerald-50 hover:bg-white/10 hover:text-white',
                                    )}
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
                <div
                    className={cn(
                        'relative flex min-w-0 flex-1 flex-col overflow-x-hidden',
                        CHRISTMAS_THEME_ENABLED &&
                            'christmas-forest-dashboard-bg',
                    )}
                >
                    <ChristmasBackdrop variant="dashboard" />

                    <header
                        className={cn(
                            'sticky top-0 z-20 flex flex-wrap items-center justify-between gap-3 px-4 py-3.5 sm:px-6',
                            CHRISTMAS_THEME_ENABLED
                                ? 'border-b border-white/10 bg-[#051d13]/80 backdrop-blur-md'
                                : 'border-b bg-card/95 backdrop-blur supports-[backdrop-filter]:bg-card/80',
                        )}
                    >
                        <div className="relative z-10 flex items-center gap-3">
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                className={cn(
                                    'min-h-[44px] min-w-[44px] lg:hidden',
                                    CHRISTMAS_THEME_ENABLED &&
                                        'text-white hover:bg-white/10 hover:text-white',
                                )}
                                aria-label="Abrir menú"
                                onClick={() => setMobileOpen(true)}
                            >
                                <Menu className="size-5" />
                            </Button>
                            <div>
                                <div className="flex flex-wrap items-center gap-2.5">
                                    <h1
                                        className={cn(
                                            'text-lg font-semibold tracking-tight sm:text-xl',
                                            CHRISTMAS_THEME_ENABLED
                                                ? 'text-white'
                                                : 'text-foreground',
                                        )}
                                    >
                                        {title}
                                    </h1>
                                    {CHRISTMAS_THEME_ENABLED &&
                                        title === 'Panel principal' && (
                                            <span className="inline-flex items-center gap-1.5 rounded-full border border-emerald-500/30 bg-emerald-900/80 px-3 py-0.5 text-xs font-medium text-emerald-100">
                                                <span
                                                    aria-hidden="true"
                                                    className="size-1.5 rounded-full bg-emerald-400"
                                                />
                                                ¡Felices Fiestas!{' '}
                                                <span aria-hidden="true">
                                                    🎄
                                                </span>
                                            </span>
                                        )}
                                </div>
                                {subtitle && (
                                    <p
                                        className={cn(
                                            'hidden text-xs sm:block',
                                            CHRISTMAS_THEME_ENABLED
                                                ? 'text-emerald-100/75'
                                                : 'text-muted-foreground',
                                        )}
                                    >
                                        {subtitle}
                                    </p>
                                )}
                            </div>
                        </div>

                        <div className="relative z-10 flex flex-wrap items-center gap-2.5">
                            <AlertBellMenu />
                            {branchContext && branchContext.can_switch ? (
                                <div className="w-60 sm:w-64">
                                    <Select
                                        value={currentContextValue}
                                        onValueChange={handleContextChange}
                                    >
                                        <SelectTrigger
                                            aria-label="Selector de sucursal y contexto"
                                            className={cn(
                                                'h-10 text-xs',
                                                CHRISTMAS_THEME_ENABLED &&
                                                    'rounded-xl border-0 bg-white font-medium text-slate-800 shadow-md',
                                            )}
                                        >
                                            <SelectValue placeholder="Seleccionar sucursal" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="all">
                                                Todo
                                            </SelectItem>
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
                                    className={cn(
                                        'gap-1.5 py-1',
                                        CHRISTMAS_THEME_ENABLED &&
                                            'rounded-xl border-0 bg-white px-3 py-2 text-slate-800 shadow-md',
                                    )}
                                >
                                    <GitBranch className="size-3.5" />
                                    {branchContext.current_branch.code} —{' '}
                                    {branchContext.current_branch.name}
                                </Badge>
                            ) : null}
                        </div>
                    </header>

                    <main className="relative z-10 mx-auto flex w-full max-w-6xl flex-1 flex-col gap-6 px-4 py-6 pb-16 sm:px-6">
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
