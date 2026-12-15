import { useEffect } from 'react';
import { CHRISTMAS_COLORS, CHRISTMAS_THEME_ENABLED } from '@/config/theme';
import type { CompanyBranding } from '@/types';

export function useBrandTheme(company: CompanyBranding): void {
    useEffect(() => {
        if (typeof document === 'undefined') {
            return;
        }

        const root = document.documentElement;

        if (CHRISTMAS_THEME_ENABLED) {
            root.dataset.theme = 'christmas';
            root.style.setProperty(
                '--brand-primary',
                CHRISTMAS_COLORS.brandEmerald,
            );
            root.style.setProperty('--brand-primary-foreground', '#ffffff');
            root.style.setProperty('--ring', CHRISTMAS_COLORS.softGold);
            return;
        }

        delete root.dataset.theme;
        root.style.setProperty('--brand-primary', company.primary_color);
        root.style.setProperty(
            '--brand-primary-foreground',
            company.primary_foreground,
        );
        root.style.removeProperty('--ring');
    }, [company.primary_color, company.primary_foreground]);
}
