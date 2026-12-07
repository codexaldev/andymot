import { Head, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { CompanyBrandMark } from '@/components/company-brand-mark';
import { useBrandTheme } from '@/hooks/use-brand-theme';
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
            <div className="flex min-h-screen flex-col items-center justify-center bg-background px-4 py-10">
                <div className="w-full max-w-md space-y-6">
                    <div className="flex flex-col items-center gap-3 text-center">
                        <CompanyBrandMark
                            tradeName={company.trade_name}
                            logoUrl={company.logo_url}
                            size="lg"
                        />
                        <div className="space-y-1">
                            <p className="text-xs font-semibold tracking-wider text-muted-foreground uppercase">
                                {company.trade_name}
                            </p>
                            <h1 className="text-2xl font-bold tracking-tight text-foreground">
                                {title}
                            </h1>
                            <p className="text-sm text-muted-foreground">
                                {description}
                            </p>
                        </div>
                    </div>

                    {children}

                    <p className="text-center text-xs text-muted-foreground">
                        Acceso restringido a personal autorizado.
                    </p>
                </div>
            </div>
        </>
    );
}
