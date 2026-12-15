import { Head, usePage } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';
import type { ReactNode } from 'react';
import { BrandLogo, ChristmasBackdrop } from '@/components/christmas';
import { CHRISTMAS_THEME_ENABLED } from '@/config/theme';
import { useBrandTheme } from '@/hooks/use-brand-theme';
import { cn } from '@/lib/utils';
import type { SharedPageProps } from '@/types';

type AuthLayoutProps = {
    title: string;
    description: string;
    children: ReactNode;
};

export function AuthLayout({ title, description, children }: AuthLayoutProps) {
    const { company } = usePage<SharedPageProps>().props;
    useBrandTheme(company);

    return (
        <>
            <Head title={`${title} | ${company.trade_name}`} />
            <div
                className={cn(
                    'relative flex min-h-screen flex-col items-center justify-center overflow-hidden bg-background px-4 py-10',
                    CHRISTMAS_THEME_ENABLED && 'christmas-forest-login-bg',
                )}
            >
                <ChristmasBackdrop variant="login" />

                <div
                    className={cn(
                        'relative z-10 w-full space-y-6',
                        CHRISTMAS_THEME_ENABLED ? 'max-w-[430px]' : 'max-w-md',
                    )}
                >
                    <div className="flex flex-col items-center gap-3 text-center">
                        <BrandLogo
                            tradeName={company.trade_name}
                            logoUrl={company.logo_url}
                            size="lg"
                        />
                        <div className="space-y-1">
                            <p
                                className={cn(
                                    'text-xs font-semibold tracking-wider uppercase',
                                    CHRISTMAS_THEME_ENABLED
                                        ? 'text-emerald-100/80'
                                        : 'text-muted-foreground',
                                )}
                            >
                                {company.trade_name}
                            </p>
                            <h1
                                className={cn(
                                    'text-2xl font-bold tracking-tight',
                                    CHRISTMAS_THEME_ENABLED
                                        ? 'text-white'
                                        : 'text-foreground',
                                )}
                            >
                                {title}
                            </h1>
                            <p
                                className={cn(
                                    'text-sm',
                                    CHRISTMAS_THEME_ENABLED
                                        ? 'text-emerald-100/80'
                                        : 'text-muted-foreground',
                                )}
                            >
                                {description}
                            </p>
                        </div>
                    </div>

                    {children}

                    <p
                        className={cn(
                            'flex items-center justify-center gap-1.5 text-center text-xs',
                            CHRISTMAS_THEME_ENABLED
                                ? 'text-emerald-100/75'
                                : 'text-muted-foreground',
                        )}
                    >
                        {CHRISTMAS_THEME_ENABLED && (
                            <ShieldCheck
                                aria-hidden="true"
                                className="size-3.5 shrink-0 text-[#d4a853]"
                            />
                        )}
                        <span>Acceso restringido a personal autorizado.</span>
                    </p>
                </div>
            </div>
        </>
    );
}
