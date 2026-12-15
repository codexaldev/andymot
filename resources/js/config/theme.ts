export const CHRISTMAS_THEME_ENABLED =
    import.meta.env.VITE_CHRISTMAS_THEME === 'true';

export const CHRISTMAS_COLORS = {
    forestCenter: '#0a2e1f',
    forestEdge: '#04160e',
    sidebarBg: '#041810',
    brandEmerald: '#0e5c3e',
    activePill: '#116140',
    festiveRed: '#b91c1c',
    festiveRedHover: '#991b1b',
    softGold: '#d4a853',
} as const;
