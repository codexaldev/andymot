import { cn } from '@/lib/utils';

type CompanyBrandMarkProps = {
    tradeName: string;
    logoUrl: string | null;
    size?: 'sm' | 'md' | 'lg';
    className?: string;
};

function extractInitials(name: string): string {
    const words = name
        .trim()
        .split(/\s+/)
        .filter((word) => word.length > 0);

    if (words.length === 0) {
        return 'CX';
    }

    if (words.length === 1) {
        return words[0].slice(0, 2).toUpperCase();
    }

    return `${words[0][0]}${words[1][0]}`.toUpperCase();
}

export function CompanyBrandMark({
    tradeName,
    logoUrl,
    size = 'md',
    className,
}: CompanyBrandMarkProps) {
    const sizeClasses = {
        sm: 'size-8 text-xs',
        md: 'size-10 text-sm',
        lg: 'size-14 text-lg',
    }[size];

    if (logoUrl) {
        return (
            <div
                className={cn(
                    'flex shrink-0 items-center justify-center overflow-hidden rounded-lg border bg-white p-1',
                    sizeClasses,
                    className,
                )}
            >
                <img
                    src={logoUrl}
                    alt={`Logotipo de ${tradeName}`}
                    className="h-full w-full object-contain"
                />
            </div>
        );
    }

    return (
        <div
            aria-hidden="true"
            className={cn(
                'flex shrink-0 items-center justify-center rounded-lg bg-primary font-bold tracking-wide text-primary-foreground shadow-xs',
                sizeClasses,
                className,
            )}
        >
            {extractInitials(tradeName)}
        </div>
    );
}
