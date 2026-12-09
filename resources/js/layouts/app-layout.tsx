import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    AlertCircle,
    ArrowLeft,
    CheckCircle2,
    ChevronRight,
    Eye,
    GitBranch,
    Globe,
    LayoutGrid,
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
    ACCOUNT_MODULES,
    findActiveBlockForUrl,
    getAuthorizedBlocks,
    isAccountUrl,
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

    const authorizedBlocks = getAuthorizedBlocks(auth.can);
    const activeBlock = findActiveBlockForUrl(currentUrl, authorizedBlocks);
    const inAccountSection = isAccountUrl(currentUrl);
    const isBlocksHome = currentUrl.split('?')[0] === '/blocks';
    const isBlockLanding = currentUrl.split('?')[0].startsWith('/blocks/');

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

    function renderNavigationContent(onNavigate?: () => void) {
        return (
            <nav
                aria-label="Navegación por bloques"
                className="flex flex-1 flex-col gap-3 overflow-y-auto p-3"
            >
                {/* Blocks Home Link */}
                <Link
                    href="/blocks"
                    onClick={onNavigate}
                    className={cn(
                        'flex min-h-[44px] items-center gap-3 rounded-lg px-3 py-2 text-sm font-semibold transition-colors',
                        isBlocksHome
                            ? 'bg-primary text-primary-foreground shadow-xs'
                            : 'text-foreground hover:bg-muted',
                    )}
                >
                    <LayoutGrid className="size-4 shrink-0" />
                    <span className="truncate">Bloques del sistema</span>
                </Link>

                {/* Active block modules when inside a module */}
                {activeBlock && !isBlocksHome && (
                    <div className="space-y-1 rounded-lg border bg-muted/30 p-2">
                        <Link
                            href={`/blocks/${activeBlock.slug}`}
                            onClick={onNavigate}
                            className="flex min-h-[36px] items-center justify-between gap-2 rounded-md px-2 py-1 text-xs font-semibold text-primary hover:bg-muted"
                        >
                            <span className="truncate">
                                {activeBlock.title}
                            </span>
                            <ArrowLeft className="size-3.5 shrink-0" />
                        </Link>
                        {activeBlock.modules.map((mod) => {
                            const ModIcon = mod.icon;
                            const isActive = isModuleUrlActive(currentUrl, mod);

                            return (
                                <Link
                                    key={mod.id}
                                    href={mod.href}
                                    onClick={onNavigate}
                                    className={cn(
                                        'flex min-h-[44px] items-center gap-2.5 rounded-md px-2.5 py-2 text-sm font-medium transition-colors',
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

                {/* Other authorized blocks */}
                <div className="space-y-1">
                    <p className="px-2 text-[11px] font-semibold tracking-wider text-muted-foreground uppercase">
                        Áreas de trabajo
                    </p>
                    {authorizedBlocks.map((block) => {
                        const BlockIcon = block.icon;
                        const isCurrentBlock = activeBlock?.slug === block.slug;
                        const href =
                            block.modules.length === 1
                                ? block.modules[0].href
                                : `/blocks/${block.slug}`;

                        return (
                            <Link
                                key={block.slug}
                                href={href}
                                onClick={onNavigate}
                                className={cn(
                                    'flex min-h-[44px] items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition-colors',
                                    isCurrentBlock
                                        ? 'bg-accent text-accent-foreground'
                                        : 'text-muted-foreground hover:bg-muted hover:text-foreground',
                                )}
                            >
                                <BlockIcon className="size-4 shrink-0" />
                                <span className="truncate">{block.title}</span>
                            </Link>
                        );
                    })}
                </div>

                <Separator />

                {/* Mi cuenta — Always accessible to all authenticated users */}
                <div className="space-y-1">
                    <p className="px-2 text-[11px] font-semibold tracking-wider text-muted-foreground uppercase">
                        Mi cuenta
                    </p>
                    {ACCOUNT_MODULES.map((mod) => {
                        const ModIcon = mod.icon;
                        const isActive = isModuleUrlActive(currentUrl, mod);

                        return (
                            <Link
                                key={mod.id}
                                href={mod.href}
                                onClick={onNavigate}
                                className={cn(
                                    'flex min-h-[44px] items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition-colors',
                                    isActive
                                        ? 'bg-primary text-primary-foreground shadow-xs'
                                        : 'text-muted-foreground hover:bg-muted hover:text-foreground',
                                )}
                            >
                                <ModIcon className="size-4 shrink-0" />
                                <span className="truncate">{mod.title}</span>
                            </Link>
                        );
                    })}
                </div>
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
                        href="/blocks"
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

                    {renderNavigationContent()}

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
                                    href="/blocks"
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
                            {renderNavigationContent(() =>
                                setMobileOpen(false),
                            )}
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
                                {/* Block breadcrumb inside modules */}
                                {!isBlocksHome &&
                                    !isBlockLanding &&
                                    (activeBlock || inAccountSection) && (
                                        <div className="mb-0.5 flex items-center gap-1 text-[11px] text-muted-foreground">
                                            <Link
                                                href="/blocks"
                                                className="hover:text-foreground hover:underline"
                                            >
                                                Bloques
                                            </Link>
                                            <ChevronRight
                                                className="size-3"
                                                aria-hidden="true"
                                            />
                                            {activeBlock ? (
                                                <Link
                                                    href={`/blocks/${activeBlock.slug}`}
                                                    className="font-medium text-primary hover:underline"
                                                >
                                                    {activeBlock.title}
                                                </Link>
                                            ) : (
                                                <span className="font-medium text-foreground">
                                                    Mi cuenta
                                                </span>
                                            )}
                                        </div>
                                    )}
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
