import type { CSSProperties } from 'react';
import { useId } from 'react';
import { CHRISTMAS_THEME_ENABLED } from '@/config/theme';
import { cn } from '@/lib/utils';

type ChristmasBackdropProps = {
    variant: 'login' | 'dashboard';
    className?: string;
};

type CrystalSpec = {
    id: number;
    top: string;
    left?: string;
    right?: string;
    size: number;
    opacity: number;
    duration: string;
    delay: string;
};

const LOGIN_CRYSTALS: CrystalSpec[] = [
    {
        id: 1,
        top: '12%',
        right: '17%',
        size: 68,
        opacity: 0.85,
        duration: '11s',
        delay: '0s',
    },
    {
        id: 2,
        top: '14%',
        right: '3%',
        size: 58,
        opacity: 0.78,
        duration: '13s',
        delay: '-3s',
    },
    {
        id: 3,
        top: '44%',
        left: '18%',
        size: 62,
        opacity: 0.82,
        duration: '12s',
        delay: '-5s',
    },
    {
        id: 4,
        top: '34%',
        right: '24%',
        size: 34,
        opacity: 0.72,
        duration: '9s',
        delay: '-2s',
    },
    {
        id: 5,
        top: '76%',
        right: '22%',
        size: 48,
        opacity: 0.78,
        duration: '14s',
        delay: '-6s',
    },
    {
        id: 6,
        top: '84%',
        left: '23%',
        size: 28,
        opacity: 0.65,
        duration: '10s',
        delay: '-4s',
    },
    {
        id: 7,
        top: '53%',
        right: '14%',
        size: 26,
        opacity: 0.65,
        duration: '11s',
        delay: '-7s',
    },
];

const DASHBOARD_CRYSTALS: CrystalSpec[] = [
    {
        id: 1,
        top: '4%',
        right: '26%',
        size: 52,
        opacity: 0.75,
        duration: '12s',
        delay: '-1s',
    },
    {
        id: 2,
        top: '46%',
        right: '1.5%',
        size: 42,
        opacity: 0.7,
        duration: '10s',
        delay: '-4s',
    },
    {
        id: 3,
        top: '76%',
        left: '1.5%',
        size: 46,
        opacity: 0.72,
        duration: '13s',
        delay: '-6s',
    },
    {
        id: 4,
        top: '77%',
        right: '14%',
        size: 40,
        opacity: 0.68,
        duration: '11s',
        delay: '-3s',
    },
];

type ParticleSpec = {
    id: number;
    left: string;
    top: string;
    size: number;
    color: 'white' | 'gold' | 'slate';
    opacity: number;
    duration: string;
    delay: string;
};

const PARTICLES: ParticleSpec[] = [
    {
        id: 1,
        left: '6%',
        top: '18%',
        size: 6,
        color: 'white',
        opacity: 0.75,
        duration: '8s',
        delay: '0s',
    },
    {
        id: 2,
        left: '9%',
        top: '46%',
        size: 14,
        color: 'gold',
        opacity: 0.78,
        duration: '10s',
        delay: '-2s',
    },
    {
        id: 3,
        left: '14%',
        top: '63%',
        size: 12,
        color: 'gold',
        opacity: 0.75,
        duration: '9s',
        delay: '-4s',
    },
    {
        id: 4,
        left: '3%',
        top: '80%',
        size: 16,
        color: 'slate',
        opacity: 0.55,
        duration: '11s',
        delay: '-1s',
    },
    {
        id: 5,
        left: '19%',
        top: '91%',
        size: 11,
        color: 'gold',
        opacity: 0.7,
        duration: '9s',
        delay: '-5s',
    },
    {
        id: 6,
        left: '29%',
        top: '80%',
        size: 14,
        color: 'gold',
        opacity: 0.75,
        duration: '10s',
        delay: '-3s',
    },
    {
        id: 7,
        left: '31%',
        top: '94%',
        size: 10,
        color: 'gold',
        opacity: 0.65,
        duration: '8s',
        delay: '-6s',
    },
    {
        id: 8,
        left: '68%',
        top: '72%',
        size: 11,
        color: 'gold',
        opacity: 0.75,
        duration: '9s',
        delay: '-2s',
    },
    {
        id: 9,
        left: '72%',
        top: '52%',
        size: 15,
        color: 'slate',
        opacity: 0.55,
        duration: '12s',
        delay: '-4s',
    },
    {
        id: 10,
        left: '75%',
        top: '68%',
        size: 11,
        color: 'slate',
        opacity: 0.5,
        duration: '10s',
        delay: '-7s',
    },
    {
        id: 11,
        left: '84%',
        top: '22%',
        size: 14,
        color: 'gold',
        opacity: 0.78,
        duration: '9s',
        delay: '-1s',
    },
    {
        id: 12,
        left: '88%',
        top: '32%',
        size: 18,
        color: 'white',
        opacity: 0.85,
        duration: '11s',
        delay: '-5s',
    },
    {
        id: 13,
        left: '97%',
        top: '36%',
        size: 13,
        color: 'gold',
        opacity: 0.75,
        duration: '8s',
        delay: '-3s',
    },
    {
        id: 14,
        left: '82%',
        top: '90%',
        size: 12,
        color: 'gold',
        opacity: 0.72,
        duration: '10s',
        delay: '-6s',
    },
    {
        id: 15,
        left: '10%',
        top: '68%',
        size: 10,
        color: 'white',
        opacity: 0.8,
        duration: '9s',
        delay: '-2s',
    },
    {
        id: 16,
        left: '15%',
        top: '21%',
        size: 5,
        color: 'white',
        opacity: 0.75,
        duration: '7s',
        delay: '-1s',
    },
    {
        id: 17,
        left: '71%',
        top: '8%',
        size: 6,
        color: 'white',
        opacity: 0.8,
        duration: '8s',
        delay: '-3s',
    },
    {
        id: 18,
        left: '91%',
        top: '7%',
        size: 6,
        color: 'white',
        opacity: 0.75,
        duration: '9s',
        delay: '-4s',
    },
];

function GeometricSnowflake({ className }: { className?: string }) {
    return (
        <svg
            viewBox="0 0 64 64"
            fill="none"
            xmlns="http://www.w3.org/2000/svg"
            className={className}
        >
            <g
                stroke="#ffffff"
                strokeWidth="1.8"
                strokeLinecap="round"
                strokeLinejoin="round"
            >
                {/* 6 main axes */}
                <path d="M32 4V60M7.75 18L56.25 46M56.25 18L7.75 46" />
                {/* Inner hexagon */}
                <polygon points="32,20 42.4,26 42.4,38 32,44 21.6,38 21.6,26" />
                {/* Outer branches */}
                <path d="M32 12L27 8M32 12L37 8M32 52L27 56M32 52L37 56" />
                <path d="M14.7 22L13.5 16M14.7 22L9 23.5M49.3 42L50.5 48M49.3 42L55 40.5" />
                <path d="M49.3 22L50.5 16M49.3 22L55 23.5M14.7 42L13.5 48M14.7 42L9 40.5" />
                {/* Mid chevrons */}
                <path d="M32 17L28.5 14M32 17L35.5 14M32 47L28.5 50M32 47L35.5 50" />
            </g>
        </svg>
    );
}

function MinimalSnowman({ className }: { className?: string }) {
    return (
        <svg
            viewBox="0 0 180 230"
            fill="none"
            xmlns="http://www.w3.org/2000/svg"
            className={className}
        >
            <defs>
                <radialGradient id="snowman-ball" cx="38%" cy="32%" r="68%">
                    <stop offset="0%" stopColor="#ffffff" />
                    <stop offset="72%" stopColor="#f1f5f9" />
                    <stop offset="100%" stopColor="#cbd5e1" />
                </radialGradient>
            </defs>

            {/* Left twig arm */}
            <path
                d="M52 132 L14 102 M26 111 L20 96 M24 110 L10 112"
                stroke="#854d27"
                strokeWidth="4.2"
                strokeLinecap="round"
            />
            {/* Right twig arm */}
            <path
                d="M128 130 L166 104 M153 113 L158 98 M154 112 L169 113"
                stroke="#854d27"
                strokeWidth="4.2"
                strokeLinecap="round"
            />

            {/* Bottom snowball */}
            <circle cx="90" cy="186" r="48" fill="url(#snowman-ball)" />
            {/* Middle snowball */}
            <circle cx="90" cy="126" r="35" fill="url(#snowman-ball)" />
            {/* Head snowball */}
            <circle cx="90" cy="74" r="24" fill="url(#snowman-ball)" />

            {/* Flat red cylindrical hat */}
            <g transform="rotate(6 92 42)">
                <path d="M72 26 L112 25 L108 55 L75 56 Z" fill="#b91c1c" />
                <path
                    d="M75 26 L86 25.5 L84 55.5 L75 56 Z"
                    fill="#dc2626"
                    opacity="0.55"
                />
            </g>

            {/* Eyes */}
            <circle cx="82" cy="70" r="2.8" fill="#0f172a" />
            <circle cx="98" cy="70" r="2.8" fill="#0f172a" />

            {/* Dark buttons */}
            <circle cx="90" cy="112" r="4.3" fill="#0f172a" />
            <circle cx="90" cy="130" r="4.3" fill="#0f172a" />
            <circle cx="90" cy="150" r="4.5" fill="#0f172a" />
            <circle cx="90" cy="172" r="4.5" fill="#0f172a" />
        </svg>
    );
}

function TopRightPineBough({ className }: { className?: string }) {
    const uid = useId();
    const glowId = `pine-corner-glow-${uid.replace(/:/g, '')}`;

    return (
        <svg
            viewBox="0 0 380 220"
            fill="none"
            xmlns="http://www.w3.org/2000/svg"
            className={className}
        >
            <defs>
                <radialGradient id={glowId}>
                    <stop offset="0%" stopColor="#fef08a" stopOpacity="0.95" />
                    <stop offset="45%" stopColor="#d4a853" stopOpacity="0.4" />
                    <stop offset="100%" stopColor="#d4a853" stopOpacity="0" />
                </radialGradient>
            </defs>

            {/* Main draped pine branches from top-right corner */}
            <g strokeLinecap="round">
                <path
                    d="M380 0 C315 26 245 48 165 40"
                    stroke="#0d3b26"
                    strokeWidth="16"
                />
                <path
                    d="M380 18 C328 52 276 82 222 86"
                    stroke="#14532d"
                    strokeWidth="14"
                />
                <path
                    d="M376 32 C354 88 338 142 332 192"
                    stroke="#14532d"
                    strokeWidth="12"
                />
            </g>

            {/* Layered pine needle tufts */}
            {[
                { x: 188, y: 36, r: -18, s: 0.9 },
                { x: 235, y: 42, r: -10, s: 1.05 },
                { x: 282, y: 34, r: 4, s: 1.1 },
                { x: 330, y: 26, r: 12, s: 1.15 },
                { x: 248, y: 76, r: -24, s: 0.95 },
                { x: 298, y: 66, r: -8, s: 1.05 },
                { x: 342, y: 68, r: 22, s: 1.05 },
                { x: 346, y: 118, r: 58, s: 0.95 },
                { x: 342, y: 162, r: 74, s: 0.85 },
            ].map((tuft, idx) => (
                <g
                    key={idx}
                    transform={`translate(${tuft.x}, ${tuft.y}) rotate(${tuft.r}) scale(${tuft.s})`}
                >
                    <path
                        d="M0 0 C-18 -14 -34 -18 -46 -12 C-32 -4 -16 4 0 6 Z"
                        fill="#14532d"
                    />
                    <path
                        d="M0 0 C-14 14 -30 24 -44 28 C-28 20 -12 12 2 6 Z"
                        fill="#15803d"
                    />
                    <path
                        d="M-2 2 C14 -12 28 -20 42 -16 C28 -6 14 2 0 6 Z"
                        fill="#166534"
                    />
                    <path
                        d="M-2 2 C12 16 26 26 40 30 C24 22 10 14 -2 6 Z"
                        fill="#1e7b43"
                        opacity="0.9"
                    />
                </g>
            ))}

            {/* Red holly berry clusters */}
            <g>
                <circle cx="238" cy="24" r="5" fill="#b91c1c" />
                <circle cx="248" cy="28" r="4.8" fill="#dc2626" />
                <circle cx="242" cy="35" r="4.5" fill="#991b1b" />
                <circle cx="236.5" cy="22.5" r="1.4" fill="#fca5a5" />

                <circle cx="312" cy="52" r="5.2" fill="#dc2626" />
                <circle cx="322" cy="57" r="4.8" fill="#b91c1c" />
                <circle cx="314" cy="63" r="4.6" fill="#991b1b" />
                <circle cx="310.5" cy="50.5" r="1.4" fill="#fca5a5" />

                <circle cx="352" cy="112" r="5.5" fill="#dc2626" />
                <circle cx="362" cy="118" r="5" fill="#b91c1c" />
                <circle cx="353" cy="124" r="4.8" fill="#991b1b" />
                <circle cx="350.5" cy="110.5" r="1.5" fill="#fca5a5" />
            </g>

            {/* Warm glowing fairy lights */}
            {[
                { x: 208, y: 48, delay: '' },
                { x: 274, y: 54, delay: 'christmas-light-delay-1' },
                { x: 332, y: 40, delay: 'christmas-light-delay-2' },
                { x: 344, y: 88, delay: 'christmas-light-delay-1' },
                { x: 336, y: 148, delay: '' },
            ].map((light, idx) => (
                <g
                    key={idx}
                    className={cn('christmas-light-bulb', light.delay)}
                >
                    <circle
                        cx={light.x}
                        cy={light.y}
                        r="14"
                        fill={`url(#${glowId})`}
                    />
                    <circle cx={light.x} cy={light.y} r="3.2" fill="#fef08a" />
                    <circle cx={light.x} cy={light.y} r="1.6" fill="#ffffff" />
                </g>
            ))}
        </svg>
    );
}

export function ChristmasBackdrop({
    variant,
    className,
}: ChristmasBackdropProps) {
    if (!CHRISTMAS_THEME_ENABLED) {
        return null;
    }

    const crystals = variant === 'login' ? LOGIN_CRYSTALS : DASHBOARD_CRYSTALS;

    return (
        <div
            aria-hidden="true"
            className={cn(
                'pointer-events-none absolute inset-0 z-0 overflow-hidden select-none',
                className,
            )}
        >
            {/* Blurred ambient bokeh circles */}
            <div className="absolute top-[6%] left-[1%] size-36 rounded-full bg-emerald-400/12 blur-2xl" />
            <div className="absolute top-[22%] left-[5%] size-20 rounded-full bg-emerald-300/10 blur-xl" />
            <div className="absolute bottom-[6%] left-[2%] size-32 rounded-full bg-emerald-500/15 blur-2xl" />
            <div className="absolute right-[18%] bottom-[8%] size-36 rounded-full bg-emerald-400/12 blur-2xl" />
            <div className="absolute top-[14%] right-[8%] size-28 rounded-full bg-[#d4a853]/10 blur-2xl" />

            {/* Geometric white snowflakes */}
            {crystals.map((crystal) => {
                const style = {
                    top: crystal.top,
                    left: crystal.left,
                    right: crystal.right,
                    width: `${crystal.size}px`,
                    height: `${crystal.size}px`,
                    opacity: crystal.opacity,
                    '--float-duration': crystal.duration,
                    '--float-delay': crystal.delay,
                } as CSSProperties;

                return (
                    <span
                        key={crystal.id}
                        style={style}
                        className="christmas-float-flake absolute"
                    >
                        <GeometricSnowflake className="h-full w-full drop-shadow-[0_0_8px_rgba(255,255,255,0.28)]" />
                    </span>
                );
            })}

            {/* Soft white, gold, and frosty bokeh particles */}
            {PARTICLES.map((particle) => {
                const colorClass =
                    particle.color === 'gold'
                        ? 'bg-[#d4a853] shadow-[0_0_12px_rgba(212,168,83,0.45)]'
                        : particle.color === 'white'
                          ? 'bg-white shadow-[0_0_10px_rgba(255,255,255,0.55)]'
                          : 'bg-slate-300/60 blur-[0.5px]';

                const style = {
                    left: particle.left,
                    top: particle.top,
                    width: `${particle.size}px`,
                    height: `${particle.size}px`,
                    opacity: particle.opacity,
                    '--float-duration': particle.duration,
                    '--float-delay': particle.delay,
                } as CSSProperties;

                return (
                    <span
                        key={particle.id}
                        style={style}
                        className={cn(
                            'christmas-float-particle absolute rounded-full',
                            colorClass,
                        )}
                    />
                );
            })}

            {/* Dashboard top-right pine branch with berries and warm lights */}
            {variant === 'dashboard' && (
                <TopRightPineBough className="absolute top-12 right-0 hidden w-[320px] opacity-95 md:block xl:w-[370px]" />
            )}

            {/* Login bottom-right snow hill & minimalist snowman */}
            {variant === 'login' && (
                <div className="absolute right-0 bottom-0 hidden md:block">
                    <svg
                        viewBox="0 0 380 88"
                        fill="none"
                        xmlns="http://www.w3.org/2000/svg"
                        className="block h-[64px] w-[340px]"
                    >
                        <path
                            d="M0 88 C95 44 235 28 380 46 L380 88 Z"
                            fill="#f8fafc"
                        />
                        <path
                            d="M28 88 C125 56 248 44 380 58 L380 88 Z"
                            fill="#ffffff"
                        />
                    </svg>
                    <MinimalSnowman className="absolute right-5 bottom-4 h-56 w-44 drop-shadow-[0_10px_20px_rgba(0,0,0,0.35)]" />
                </div>
            )}

            {/* Dashboard wavy bottom snow ground & minimalist snowman */}
            {variant === 'dashboard' && (
                <>
                    <svg
                        viewBox="0 0 1440 110"
                        fill="none"
                        xmlns="http://www.w3.org/2000/svg"
                        preserveAspectRatio="none"
                        className="absolute right-0 bottom-0 left-0 block h-[54px] w-full sm:h-[72px]"
                    >
                        <path
                            d="M0 54 C210 18 420 82 690 66 C940 52 1190 14 1440 42 L1440 110 L0 110 Z"
                            fill="#e2e8f0"
                            opacity="0.92"
                        />
                        <path
                            d="M0 68 C240 34 490 92 780 74 C1040 58 1260 28 1440 56 L1440 110 L0 110 Z"
                            fill="#ffffff"
                        />
                    </svg>
                    <MinimalSnowman className="absolute right-3 bottom-3 hidden h-52 w-40 drop-shadow-[0_10px_20px_rgba(0,0,0,0.35)] lg:block" />
                </>
            )}
        </div>
    );
}
