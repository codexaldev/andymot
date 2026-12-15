import type { CSSProperties } from 'react';
import { CHRISTMAS_THEME_ENABLED } from '@/config/theme';
import { cn } from '@/lib/utils';

type SnowflakeSpec = {
    id: number;
    left: string;
    size: number;
    duration: string;
    delay: string;
    opacity: number;
    drift: string;
    crystal: boolean;
};

const SNOWFLAKES: SnowflakeSpec[] = [
    {
        id: 1,
        left: '4%',
        size: 22,
        duration: '18s',
        delay: '-2s',
        opacity: 0.72,
        drift: '18px',
        crystal: true,
    },
    {
        id: 2,
        left: '10%',
        size: 8,
        duration: '14s',
        delay: '-6s',
        opacity: 0.65,
        drift: '-14px',
        crystal: false,
    },
    {
        id: 3,
        left: '17%',
        size: 28,
        duration: '22s',
        delay: '-11s',
        opacity: 0.68,
        drift: '22px',
        crystal: true,
    },
    {
        id: 4,
        left: '23%',
        size: 7,
        duration: '16s',
        delay: '-3s',
        opacity: 0.55,
        drift: '-12px',
        crystal: false,
    },
    {
        id: 5,
        left: '30%',
        size: 16,
        duration: '19s',
        delay: '-14s',
        opacity: 0.6,
        drift: '15px',
        crystal: true,
    },
    {
        id: 6,
        left: '38%',
        size: 6,
        duration: '15s',
        delay: '-8s',
        opacity: 0.5,
        drift: '-10px',
        crystal: false,
    },
    {
        id: 7,
        left: '45%',
        size: 18,
        duration: '21s',
        delay: '-5s',
        opacity: 0.58,
        drift: '16px',
        crystal: true,
    },
    {
        id: 8,
        left: '53%',
        size: 7,
        duration: '13s',
        delay: '-9s',
        opacity: 0.55,
        drift: '-16px',
        crystal: false,
    },
    {
        id: 9,
        left: '61%',
        size: 20,
        duration: '20s',
        delay: '-15s',
        opacity: 0.62,
        drift: '14px',
        crystal: true,
    },
    {
        id: 10,
        left: '68%',
        size: 8,
        duration: '15s',
        delay: '-4s',
        opacity: 0.58,
        drift: '-18px',
        crystal: false,
    },
    {
        id: 11,
        left: '75%',
        size: 26,
        duration: '23s',
        delay: '-12s',
        opacity: 0.68,
        drift: '20px',
        crystal: true,
    },
    {
        id: 12,
        left: '82%',
        size: 7,
        duration: '16s',
        delay: '-7s',
        opacity: 0.52,
        drift: '-12px',
        crystal: false,
    },
    {
        id: 13,
        left: '89%',
        size: 30,
        duration: '24s',
        delay: '-1s',
        opacity: 0.72,
        drift: '-22px',
        crystal: true,
    },
    {
        id: 14,
        left: '95%',
        size: 9,
        duration: '17s',
        delay: '-10s',
        opacity: 0.6,
        drift: '12px',
        crystal: false,
    },
    {
        id: 15,
        left: '13%',
        size: 14,
        duration: '20s',
        delay: '-16s',
        opacity: 0.55,
        drift: '14px',
        crystal: true,
    },
    {
        id: 16,
        left: '49%',
        size: 12,
        duration: '18s',
        delay: '-13s',
        opacity: 0.5,
        drift: '-15px',
        crystal: true,
    },
    {
        id: 17,
        left: '72%',
        size: 14,
        duration: '19s',
        delay: '-2s',
        opacity: 0.54,
        drift: '16px',
        crystal: true,
    },
    {
        id: 18,
        left: '92%',
        size: 20,
        duration: '21s',
        delay: '-17s',
        opacity: 0.64,
        drift: '-14px',
        crystal: true,
    },
];

type SnowfallProps = {
    className?: string;
};

export function Snowfall({ className }: SnowfallProps) {
    if (!CHRISTMAS_THEME_ENABLED) {
        return null;
    }

    return (
        <div
            aria-hidden="true"
            className={cn(
                'pointer-events-none fixed inset-0 z-10 overflow-hidden select-none',
                className,
            )}
        >
            {SNOWFLAKES.map((flake) => {
                const style = {
                    left: flake.left,
                    width: `${flake.size}px`,
                    height: `${flake.size}px`,
                    opacity: flake.opacity,
                    '--snow-duration': flake.duration,
                    '--snow-delay': flake.delay,
                    '--snow-drift': flake.drift,
                } as CSSProperties;

                return (
                    <span
                        key={flake.id}
                        className="christmas-snowflake"
                        style={style}
                    >
                        {flake.crystal ? (
                            <svg
                                viewBox="0 0 24 24"
                                fill="none"
                                xmlns="http://www.w3.org/2000/svg"
                                className="h-full w-full text-white drop-shadow-[0_1px_2px_rgba(148,163,184,0.45)]"
                            >
                                <path
                                    d="M12 2v20M2 12h20M4.93 4.93l14.14 14.14M19.07 4.93L4.93 19.07M12 5l-2-1.5M12 5l2-1.5M12 19l-2 1.5M12 19l2 1.5M5 12l-1.5-2M5 12l-1.5 2M19 12l1.5-2M19 12l1.5 2"
                                    stroke="currentColor"
                                    strokeWidth="1.5"
                                    strokeLinecap="round"
                                />
                            </svg>
                        ) : (
                            <span className="block h-full w-full rounded-full bg-white shadow-[0_0_6px_rgba(255,255,255,0.9)]" />
                        )}
                    </span>
                );
            })}
        </div>
    );
}
