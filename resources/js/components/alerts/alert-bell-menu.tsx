import { Link, usePage } from '@inertiajs/react';
import { Bell, Check, RefreshCw } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { CHRISTMAS_THEME_ENABLED } from '@/config/theme';
import { ALERT_CATEGORY_LABELS, ALERT_SEVERITY_LABELS } from '@/lib/labels';
import { cn } from '@/lib/utils';
import {
    acknowledge as alertsAcknowledge,
    poll as alertsPoll,
    refresh as alertsRefresh,
} from '@/routes/alerts';
import type {
    AlertBellPayload,
    SharedPageProps,
    SystemAlertItem,
} from '@/types';

const POLL_INTERVAL_MS = 50_000;

function getCsrfToken(): string {
    const match = document.cookie.match(/XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : '';
}

export function AlertBellMenu() {
    const { auth, branchContext } = usePage<SharedPageProps>().props;
    const [open, setOpen] = useState(false);
    const [loading, setLoading] = useState(false);
    const [payload, setPayload] = useState<AlertBellPayload>({
        unread_count: 0,
        critical_count: 0,
        alerts: [],
    });
    const containerRef = useRef<HTMLDivElement>(null);

    const canPoll =
        auth.can.view_alerts && branchContext?.current_branch !== null;
    const currentBranchId = branchContext?.current_branch?.id ?? null;

    const fetchAlerts = useCallback(async () => {
        if (!canPoll) {
            setPayload({ unread_count: 0, critical_count: 0, alerts: [] });
            return;
        }

        try {
            const response = await fetch(alertsPoll.url(), {
                method: 'GET',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-Codexal-Polling': '1',
                },
                credentials: 'same-origin',
            });

            if (response.status === 401) {
                window.location.href = '/login';
                return;
            }

            if (response.ok) {
                const data = (await response.json()) as AlertBellPayload;
                setPayload(data);
            }
        } catch {
            // Silently ignore transient offline network errors during background polling
        }
    }, [canPoll]);

    useEffect(() => {
        void fetchAlerts();
        if (!canPoll) {
            return;
        }

        const timer = window.setInterval(() => {
            void fetchAlerts();
        }, POLL_INTERVAL_MS);

        return () => window.clearInterval(timer);
    }, [canPoll, currentBranchId, fetchAlerts]);

    useEffect(() => {
        function handleOutsideClick(event: MouseEvent): void {
            if (
                containerRef.current &&
                !containerRef.current.contains(event.target as Node)
            ) {
                setOpen(false);
            }
        }
        document.addEventListener('mousedown', handleOutsideClick);
        return () =>
            document.removeEventListener('mousedown', handleOutsideClick);
    }, []);

    async function handleRefresh(): Promise<void> {
        if (!auth.can.manage_alerts || !canPoll) {
            return;
        }
        setLoading(true);
        try {
            const response = await fetch(alertsRefresh.url(), {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-XSRF-TOKEN': getCsrfToken(),
                },
                credentials: 'same-origin',
            });
            if (response.ok) {
                const data = (await response.json()) as AlertBellPayload;
                setPayload(data);
            }
        } finally {
            setLoading(false);
        }
    }

    async function handleAcknowledge(
        alertItem: SystemAlertItem,
    ): Promise<void> {
        try {
            const response = await fetch(
                alertsAcknowledge.url({ systemAlert: alertItem.id }),
                {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-XSRF-TOKEN': getCsrfToken(),
                    },
                    credentials: 'same-origin',
                },
            );
            if (response.ok) {
                const data = (await response.json()) as AlertBellPayload;
                setPayload(data);
            }
        } catch {
            // Ignore transient error
        }
    }

    if (!auth.can.view_alerts) {
        return null;
    }

    return (
        <div className="relative" ref={containerRef}>
            <Button
                type="button"
                variant="outline"
                size="icon"
                className={cn(
                    'relative',
                    CHRISTMAS_THEME_ENABLED &&
                        'size-10 rounded-xl border-0 bg-white text-slate-800 shadow-md hover:bg-slate-50 hover:text-slate-900',
                )}
                onClick={() => setOpen((prev) => !prev)}
                aria-label="Alertas del sistema"
                title="Alertas del sistema"
            >
                <Bell className="size-4" />
                {payload.unread_count > 0 && (
                    <span
                        className={`absolute -top-1.5 -right-1.5 flex min-w-5 items-center justify-center rounded-full px-1 text-[10px] font-bold text-white ${
                            payload.critical_count > 0
                                ? 'bg-destructive'
                                : 'bg-amber-600'
                        }`}
                    >
                        {payload.unread_count > 99
                            ? '99+'
                            : payload.unread_count}
                    </span>
                )}
            </Button>

            {open && (
                <div className="absolute right-0 z-50 mt-2 w-80 rounded-lg border bg-popover p-3 text-popover-foreground shadow-lg sm:w-96">
                    <div className="mb-2 flex items-center justify-between border-b pb-2">
                        <div>
                            <p className="text-sm font-semibold">
                                Alertas de sucursal
                            </p>
                            <p className="text-xs text-muted-foreground">
                                {branchContext?.current_branch
                                    ? `${branchContext.current_branch.code} — ${payload.unread_count} pendientes`
                                    : 'Selecciona una sucursal para ver alertas'}
                            </p>
                        </div>
                        {auth.can.manage_alerts && canPoll && (
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                onClick={() => void handleRefresh()}
                                disabled={loading}
                            >
                                <RefreshCw
                                    className={`size-3.5 ${loading ? 'animate-spin' : ''}`}
                                />
                                Actualizar
                            </Button>
                        )}
                    </div>

                    {payload.alerts.length === 0 ? (
                        <p className="py-6 text-center text-xs text-muted-foreground">
                            No hay alertas activas en esta sucursal.
                        </p>
                    ) : (
                        <div className="max-h-80 space-y-2 overflow-y-auto pr-1">
                            {payload.alerts.map((alert) => (
                                <div
                                    key={alert.id}
                                    className={`rounded-md border p-2.5 text-xs ${
                                        alert.status === 'active'
                                            ? 'bg-card'
                                            : 'bg-muted/40 opacity-75'
                                    }`}
                                >
                                    <div className="mb-1 flex items-center justify-between gap-2">
                                        <Badge
                                            variant={
                                                alert.severity === 'critical'
                                                    ? 'destructive'
                                                    : alert.severity ===
                                                        'warning'
                                                      ? 'warning'
                                                      : 'secondary'
                                            }
                                            className="text-[10px]"
                                        >
                                            {ALERT_SEVERITY_LABELS[
                                                alert.severity
                                            ] ?? alert.severity}
                                        </Badge>
                                        <span className="text-[10px] text-muted-foreground">
                                            {ALERT_CATEGORY_LABELS[
                                                alert.category
                                            ] ?? alert.category}
                                        </span>
                                    </div>
                                    <p className="font-medium text-foreground">
                                        {alert.title}
                                    </p>
                                    <p className="mt-0.5 text-muted-foreground">
                                        {alert.message}
                                    </p>
                                    <div className="mt-2 flex items-center justify-between gap-2">
                                        {alert.action_url ? (
                                            <Link
                                                href={alert.action_url}
                                                onClick={() => setOpen(false)}
                                                className="font-medium text-primary hover:underline"
                                            >
                                                Ver detalle
                                            </Link>
                                        ) : (
                                            <span />
                                        )}
                                        {alert.status === 'active' && (
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="sm"
                                                className="h-6 px-2 text-[11px]"
                                                onClick={() =>
                                                    void handleAcknowledge(
                                                        alert,
                                                    )
                                                }
                                            >
                                                <Check className="size-3" />
                                                Marcar vista
                                            </Button>
                                        )}
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}
                </div>
            )}
        </div>
    );
}
