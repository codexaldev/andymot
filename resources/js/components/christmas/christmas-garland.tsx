import { useId } from 'react';
import { CHRISTMAS_THEME_ENABLED } from '@/config/theme';
import { cn } from '@/lib/utils';

type ChristmasGarlandProps = {
    variant?: 'login' | 'dashboard' | 'header';
    className?: string;
};

type PineClusterProps = {
    x: number;
    y: number;
    scale?: number;
    flip?: boolean;
};

function PineCluster({ x, y, scale = 1, flip = false }: PineClusterProps) {
    return (
        <g
            transform={`translate(${x}, ${y}) scale(${flip ? -scale : scale}, ${scale})`}
        >
            {/* Deep pine needles */}
            <path
                d="M0 0 C-18 8 -34 18 -46 32 C-30 26 -14 19 0 11 Z"
                fill="#14532d"
            />
            <path
                d="M0 0 C16 10 34 20 48 34 C31 27 15 19 0 11 Z"
                fill="#14532d"
            />
            <path
                d="M0 2 C-10 16 -22 30 -28 46 C-15 35 -5 22 4 10 Z"
                fill="#166534"
            />
            <path
                d="M0 2 C12 16 24 30 30 44 C17 34 7 22 -2 10 Z"
                fill="#166534"
            />
            {/* Lighter pine needle accents */}
            <path
                d="M-6 4 C-24 10 -44 14 -60 22 C-42 20 -24 15 -6 10 Z"
                fill="#15803d"
                opacity="0.9"
            />
            <path
                d="M6 4 C24 10 44 14 60 22 C42 20 24 15 6 10 Z"
                fill="#15803d"
                opacity="0.9"
            />
            <path
                d="M0 6 C-4 18 -6 30 -3 42 C2 31 5 19 5 8 Z"
                fill="#1e7b43"
                opacity="0.85"
            />
        </g>
    );
}

type PineconeProps = {
    x: number;
    y: number;
    rotate?: number;
    scale?: number;
};

function Pinecone({ x, y, rotate = 0, scale = 1 }: PineconeProps) {
    return (
        <g
            transform={`translate(${x}, ${y}) rotate(${rotate}) scale(${scale})`}
        >
            <ellipse cx="0" cy="0" rx="8.5" ry="11.5" fill="#78350f" />
            <path
                d="M-6 -5 L0 -1 L6 -5 M-7 0 L0 4 L7 0 M-5 5 L0 8.5 L5 5"
                stroke="#b45309"
                strokeWidth="1.6"
                strokeLinecap="round"
                fill="none"
            />
            <ellipse
                cx="-2.5"
                cy="-3"
                rx="2"
                ry="3"
                fill="#d97706"
                opacity="0.35"
            />
        </g>
    );
}

type BerryClusterProps = {
    x: number;
    y: number;
};

function BerryCluster({ x, y }: BerryClusterProps) {
    return (
        <g transform={`translate(${x}, ${y})`}>
            <circle cx="-4.5" cy="1" r="3.4" fill="#b91c1c" />
            <circle cx="3.5" cy="2" r="3.2" fill="#dc2626" />
            <circle cx="-0.5" cy="-3.5" r="3.3" fill="#b91c1c" />
            <circle cx="-5.3" cy="0" r="1" fill="#fca5a5" opacity="0.85" />
            <circle cx="2.7" cy="1" r="0.9" fill="#fca5a5" opacity="0.85" />
            <circle cx="-1.2" cy="-4.4" r="1" fill="#fca5a5" opacity="0.85" />
        </g>
    );
}

type WarmLightProps = {
    x: number;
    y: number;
    glowId: string;
    delayClass?: string;
};

function WarmLight({ x, y, glowId, delayClass }: WarmLightProps) {
    return (
        <g className={cn('christmas-light-bulb', delayClass)}>
            <circle cx={x} cy={y} r="13" fill={`url(#${glowId})`} />
            <circle cx={x} cy={y} r="3.4" fill="#fef08a" />
            <circle cx={x} cy={y} r="1.8" fill="#ffffff" />
        </g>
    );
}

export function ChristmasGarland({
    variant = 'login',
    className,
}: ChristmasGarlandProps) {
    const uid = useId();
    const glowId = `christmas-light-glow-${uid.replace(/:/g, '')}`;

    if (!CHRISTMAS_THEME_ENABLED) {
        return null;
    }

    if (variant === 'header') {
        return (
            <div
                aria-hidden="true"
                className={cn(
                    'pointer-events-none absolute top-0 left-1/2 z-20 hidden w-[360px] -translate-x-1/2 overflow-visible select-none md:block',
                    className,
                )}
            >
                <svg
                    viewBox="0 0 360 66"
                    fill="none"
                    xmlns="http://www.w3.org/2000/svg"
                    className="h-auto w-full"
                    preserveAspectRatio="xMidYMin meet"
                >
                    <defs>
                        <radialGradient id={glowId}>
                            <stop
                                offset="0%"
                                stopColor="#fef08a"
                                stopOpacity="0.9"
                            />
                            <stop
                                offset="50%"
                                stopColor="#f59e0b"
                                stopOpacity="0.35"
                            />
                            <stop
                                offset="100%"
                                stopColor="#f59e0b"
                                stopOpacity="0"
                            />
                        </radialGradient>
                    </defs>

                    {/* Draped pine swag */}
                    <path
                        d="M15 -2 Q95 44 180 8 Q265 44 345 -2"
                        stroke="#14532d"
                        strokeWidth="12"
                        strokeLinecap="round"
                        fill="none"
                    />
                    <PineCluster x={55} y={8} scale={0.75} />
                    <PineCluster x={115} y={16} scale={0.85} flip />
                    <PineCluster x={180} y={4} scale={0.8} />
                    <PineCluster x={245} y={16} scale={0.85} />
                    <PineCluster x={305} y={8} scale={0.75} flip />

                    <Pinecone x={112} y={32} rotate={-14} scale={0.78} />
                    <Pinecone x={248} y={32} rotate={14} scale={0.78} />

                    <BerryCluster x={78} y={24} />
                    <BerryCluster x={180} y={17} />
                    <BerryCluster x={282} y={24} />

                    <WarmLight x={46} y={18} glowId={glowId} />
                    <WarmLight
                        x={142}
                        y={28}
                        glowId={glowId}
                        delayClass="christmas-light-delay-1"
                    />
                    <WarmLight
                        x={218}
                        y={28}
                        glowId={glowId}
                        delayClass="christmas-light-delay-2"
                    />
                    <WarmLight
                        x={314}
                        y={18}
                        glowId={glowId}
                        delayClass="christmas-light-delay-1"
                    />
                </svg>
            </div>
        );
    }

    const isLogin = variant === 'login';

    return (
        <div
            aria-hidden="true"
            className={cn(
                'pointer-events-none w-full overflow-hidden select-none',
                isLogin
                    ? 'fixed top-0 right-0 left-0 z-20'
                    : 'relative z-10 -mb-6 sm:-mb-7',
                className,
            )}
        >
            <svg
                viewBox="0 0 1200 92"
                fill="none"
                xmlns="http://www.w3.org/2000/svg"
                className={cn(
                    'block w-full',
                    isLogin ? 'h-[68px] sm:h-[86px]' : 'h-[48px] sm:h-[60px]',
                )}
                preserveAspectRatio="xMidYMin slice"
            >
                <defs>
                    <radialGradient id={glowId}>
                        <stop
                            offset="0%"
                            stopColor="#fef08a"
                            stopOpacity="0.95"
                        />
                        <stop
                            offset="45%"
                            stopColor="#f59e0b"
                            stopOpacity="0.4"
                        />
                        <stop
                            offset="100%"
                            stopColor="#f59e0b"
                            stopOpacity="0"
                        />
                    </radialGradient>
                </defs>

                {/* Base draped garland vine */}
                <path
                    d="M-20 4 Q100 58 220 12 Q350 62 490 10 Q600 56 710 10 Q850 62 980 12 Q1100 58 1220 4"
                    stroke="#14532d"
                    strokeWidth="18"
                    strokeLinecap="round"
                    fill="none"
                />
                <path
                    d="M-20 2 Q100 52 220 8 Q350 56 490 6 Q600 50 710 6 Q850 56 980 8 Q1100 52 1220 2"
                    stroke="#166534"
                    strokeWidth="10"
                    strokeLinecap="round"
                    fill="none"
                />

                {/* Pine needle clusters */}
                <PineCluster x={45} y={14} scale={0.95} />
                <PineCluster x={125} y={24} scale={1.05} flip />
                <PineCluster x={215} y={10} scale={0.95} />
                <PineCluster x={315} y={24} scale={1.05} flip />
                <PineCluster x={410} y={22} scale={1.0} />
                <PineCluster x={500} y={8} scale={0.92} flip />
                <PineCluster x={600} y={24} scale={1.05} />
                <PineCluster x={700} y={8} scale={0.92} flip />
                <PineCluster x={790} y={22} scale={1.0} />
                <PineCluster x={885} y={24} scale={1.05} flip />
                <PineCluster x={985} y={10} scale={0.95} />
                <PineCluster x={1075} y={24} scale={1.05} flip />
                <PineCluster x={1155} y={14} scale={0.95} />

                {/* Pinecones */}
                <Pinecone x={118} y={44} rotate={-16} scale={0.95} />
                <Pinecone x={358} y={42} rotate={14} scale={0.9} />
                <Pinecone x={600} y={44} rotate={-6} scale={0.95} />
                <Pinecone x={842} y={42} rotate={-14} scale={0.9} />
                <Pinecone x={1082} y={44} rotate={16} scale={0.95} />

                {/* Red holly berries */}
                <BerryCluster x={54} y={32} />
                <BerryCluster x={232} y={24} />
                <BerryCluster x={455} y={26} />
                <BerryCluster x={745} y={26} />
                <BerryCluster x={968} y={24} />
                <BerryCluster x={1146} y={32} />

                {/* Warm glowing fairy lights */}
                <WarmLight x={82} y={36} glowId={glowId} />
                <WarmLight
                    x={172}
                    y={30}
                    glowId={glowId}
                    delayClass="christmas-light-delay-1"
                />
                <WarmLight
                    x={286}
                    y={34}
                    glowId={glowId}
                    delayClass="christmas-light-delay-2"
                />
                <WarmLight x={410} y={38} glowId={glowId} />
                <WarmLight
                    x={538}
                    y={28}
                    glowId={glowId}
                    delayClass="christmas-light-delay-1"
                />
                <WarmLight
                    x={662}
                    y={28}
                    glowId={glowId}
                    delayClass="christmas-light-delay-2"
                />
                <WarmLight x={790} y={38} glowId={glowId} />
                <WarmLight
                    x={914}
                    y={34}
                    glowId={glowId}
                    delayClass="christmas-light-delay-1"
                />
                <WarmLight
                    x={1028}
                    y={30}
                    glowId={glowId}
                    delayClass="christmas-light-delay-2"
                />
                <WarmLight x={1118} y={36} glowId={glowId} />
            </svg>
        </div>
    );
}
