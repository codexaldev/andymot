import type { ReactNode } from 'react';
import { ResponsiveContainer } from 'recharts';
import { cn } from '@/lib/utils';

export type ChartConfig = Record<
    string,
    {
        label: string;
        color: string;
    }
>;

type ChartContainerProps = {
    config: ChartConfig;
    className?: string;
    children: ReactNode;
};

export function ChartContainer({
    className,
    children,
}: ChartContainerProps) {
    return (
        <div className={cn('h-[260px] w-full text-xs', className)}>
            <ResponsiveContainer width="100%" height="100%">
                {children as React.ReactElement}
            </ResponsiveContainer>
        </div>
    );
}
