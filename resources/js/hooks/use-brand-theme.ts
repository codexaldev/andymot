import { useEffect } from 'react';
import type { CompanyBranding } from '@/types';

export function useBrandTheme(company: CompanyBranding): void {
    useEffect(() => {
        if (typeof document === 'undefined') {
            return;
        }

        const root = document.documentElement;
        root.style.setProperty('--brand-primary', company.primary_color);
        root.style.setProperty(
            '--brand-primary-foreground',
            company.primary_foreground,
        );
    }, [company.primary_color, company.primary_foreground]);
}
