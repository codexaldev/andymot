import { CompanyBrandMark } from '@/components/company-brand-mark';
import { CHRISTMAS_THEME_ENABLED } from '@/config/theme';
import { cn } from '@/lib/utils';

type BrandLogoProps = {
    tradeName: string;
    logoUrl: string | null;
    size?: 'sm' | 'md' | 'lg';
    className?: string;
};

const HAT_SIZE_CLASSES: Record<'sm' | 'md' | 'lg', string> = {
    sm: '-top-2.5 -right-2.5 h-5 w-6',
    md: '-top-3 -right-3 h-6 w-7',
    lg: '-top-4 -right-4 h-10 w-12',
};

const RADIUS_CLASSES: Record<'sm' | 'md' | 'lg', string> = {
    sm: 'rounded-lg',
    md: 'rounded-xl',
    lg: 'rounded-2xl',
};

export function BrandLogo({
    tradeName,
    logoUrl,
    size = 'md',
    className,
}: BrandLogoProps) {
    if (!CHRISTMAS_THEME_ENABLED) {
        return (
            <CompanyBrandMark
                tradeName={tradeName}
                logoUrl={logoUrl}
                size={size}
                className={className}
            />
        );
    }

    return (
        <div className="relative inline-flex shrink-0">
            <CompanyBrandMark
                tradeName={tradeName}
                logoUrl={logoUrl}
                size={size}
                className={cn(
                    RADIUS_CLASSES[size],
                    !logoUrl &&
                        'bg-[#0e5c3e] text-white shadow-lg ring-1 ring-emerald-400/20',
                    logoUrl && 'border-emerald-500/30',
                    className,
                )}
            />

            {/* Minimalist tilted red Santa hat SVG on top-right corner */}
            <svg
                viewBox="0 0 64 52"
                fill="none"
                xmlns="http://www.w3.org/2000/svg"
                aria-hidden="true"
                className={cn(
                    'pointer-events-none absolute z-10 rotate-[16deg] drop-shadow-sm select-none',
                    HAT_SIZE_CLASSES[size],
                )}
            >
                <path
                    d="M11 32C13 18 24 7 39 8C49 8.7 54.5 16 56 26.5C50 23.5 44.5 23 39.5 24.5C33.5 26.5 24 29.5 11 32Z"
                    fill="#b91c1c"
                />
                <path
                    d="M16 27C19 17 28 11 39 11.5C44.5 11.8 49 14.5 51.5 19C46 16.5 40 16.5 34.5 18.5C27.5 21 21.5 24 16 27Z"
                    fill="#dc2626"
                    opacity="0.75"
                />
                <rect
                    x="5"
                    y="27"
                    width="38"
                    height="10.5"
                    rx="5.25"
                    transform="rotate(-8 5 27)"
                    fill="#ffffff"
                />
                <circle cx="55.5" cy="29.5" r="5.5" fill="#ffffff" />
            </svg>
        </div>
    );
}
