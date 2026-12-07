import { createInertiaApp } from '@inertiajs/react';

const fallbackAppName = import.meta.env.VITE_APP_NAME || 'CODEXAL';

void createInertiaApp({
    title: (title) =>
        title ? `${title} - ${fallbackAppName}` : fallbackAppName,
    progress: {
        color: 'var(--brand-primary, #1D4ED8)',
    },
});
