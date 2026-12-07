import { router, useForm } from '@inertiajs/react';
import {
    AlertTriangle,
    Laptop,
    LogOut,
    MonitorSmartphone,
    Smartphone,
    Trash2,
} from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { InputError } from '@/components/input-error';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { AppLayout } from '@/layouts/app-layout';
import {
    destroy as sessionDestroy,
    destroyOthers as sessionsDestroyOthers,
} from '@/routes/settings/sessions';
import type { ActiveSession } from '@/types';

type ActiveSessionsProps = {
    sessions: ActiveSession[];
    sessionDriver: string;
};

export default function ActiveSessions({
    sessions,
    sessionDriver,
}: ActiveSessionsProps) {
    const [dialogOpen, setDialogOpen] = useState(false);
    const [revokingId, setRevokingId] = useState<string | null>(null);

    const revokeOthersForm = useForm({
        current_password: '',
    });

    const otherSessionsCount = sessions.filter(
        (session) => !session.is_current_device,
    ).length;

    function handleRevokeSingle(sessionId: string): void {
        setRevokingId(sessionId);
        router.delete(sessionDestroy.url(sessionId), {
            preserveScroll: true,
            onFinish: () => setRevokingId(null),
        });
    }

    function handleRevokeOthers(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        revokeOthersForm.delete(sessionsDestroyOthers.url(), {
            preserveScroll: true,
            onSuccess: () => {
                revokeOthersForm.reset();
                setDialogOpen(false);
            },
        });
    }

    return (
        <AppLayout
            title="Sesiones activas"
            subtitle="Supervisa y revoca los dispositivos donde tu cuenta ha iniciado sesión"
        >
            {sessionDriver !== 'database' && (
                <Alert variant="warning">
                    <AlertTriangle />
                    <AlertTitle>Driver de sesión no persistente</AlertTitle>
                    <AlertDescription>
                        El driver actual es <code>{sessionDriver}</code>. Para
                        listar y revocar sesiones activas debe usarse{' '}
                        <code>SESSION_DRIVER=database</code>.
                    </AlertDescription>
                </Alert>
            )}

            <Card>
                <CardHeader className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div className="space-y-1">
                        <CardTitle className="flex items-center gap-2">
                            <MonitorSmartphone className="size-5 text-primary" />
                            Dispositivos conectados
                        </CardTitle>
                        <CardDescription>
                            Si detectas un acceso no reconocido, revoca la
                            sesión de inmediato y actualiza tu contraseña.
                        </CardDescription>
                    </div>

                    <Dialog open={dialogOpen} onOpenChange={setDialogOpen}>
                        <DialogTrigger asChild>
                            <Button
                                type="button"
                                variant="destructive"
                                disabled={otherSessionsCount === 0}
                            >
                                <LogOut className="size-4" />
                                Cerrar las demás sesiones ({otherSessionsCount})
                            </Button>
                        </DialogTrigger>
                        <DialogContent>
                            <DialogHeader>
                                <DialogTitle>
                                    Cerrar todas las demás sesiones
                                </DialogTitle>
                                <DialogDescription>
                                    Por seguridad, confirma tu contraseña actual
                                    para cerrar la sesión en todos los demás
                                    navegadores y dispositivos.
                                </DialogDescription>
                            </DialogHeader>
                            <form
                                onSubmit={handleRevokeOthers}
                                className="space-y-4"
                                noValidate
                            >
                                <div className="space-y-1.5">
                                    <Label htmlFor="revoke_current_password">
                                        Contraseña actual{' '}
                                        <span
                                            aria-hidden="true"
                                            className="text-destructive"
                                        >
                                            *
                                        </span>
                                    </Label>
                                    <Input
                                        id="revoke_current_password"
                                        name="current_password"
                                        type="password"
                                        value={
                                            revokeOthersForm.data
                                                .current_password
                                        }
                                        onChange={(e) =>
                                            revokeOthersForm.setData(
                                                'current_password',
                                                e.target.value,
                                            )
                                        }
                                        autoComplete="current-password"
                                        required
                                        aria-invalid={Boolean(
                                            revokeOthersForm.errors
                                                .current_password,
                                        )}
                                    />
                                    <InputError
                                        message={
                                            revokeOthersForm.errors
                                                .current_password
                                        }
                                    />
                                </div>
                                <DialogFooter>
                                    <DialogClose asChild>
                                        <Button type="button" variant="outline">
                                            Cancelar
                                        </Button>
                                    </DialogClose>
                                    <Button
                                        type="submit"
                                        variant="destructive"
                                        disabled={revokeOthersForm.processing}
                                    >
                                        {revokeOthersForm.processing
                                            ? 'Cerrando sesiones...'
                                            : 'Confirmar y cerrar sesiones'}
                                    </Button>
                                </DialogFooter>
                            </form>
                        </DialogContent>
                    </Dialog>
                </CardHeader>

                <CardContent>
                    {sessions.length === 0 ? (
                        <p className="py-8 text-center text-sm text-muted-foreground">
                            No se encontraron sesiones registradas en la base de
                            datos.
                        </p>
                    ) : (
                        <ul className="divide-y divide-border rounded-lg border">
                            {sessions.map((session) => {
                                const isMobile =
                                    session.platform === 'Android' ||
                                    session.platform === 'iOS';

                                return (
                                    <li
                                        key={session.id}
                                        className="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between"
                                    >
                                        <div className="flex items-start gap-3">
                                            <div className="mt-0.5 flex size-9 shrink-0 items-center justify-center rounded-md bg-muted text-muted-foreground">
                                                {isMobile ? (
                                                    <Smartphone className="size-4" />
                                                ) : (
                                                    <Laptop className="size-4" />
                                                )}
                                            </div>
                                            <div className="space-y-1">
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <p className="text-sm font-medium text-foreground">
                                                        {session.platform} —{' '}
                                                        {session.browser}
                                                    </p>
                                                    {session.is_current_device && (
                                                        <Badge variant="success">
                                                            Este dispositivo
                                                        </Badge>
                                                    )}
                                                </div>
                                                <p className="text-xs text-muted-foreground">
                                                    IP:{' '}
                                                    {session.ip_address ??
                                                        'No registrada'}{' '}
                                                    · Última actividad:{' '}
                                                    {session.last_active_at} (
                                                    {session.last_active_human})
                                                </p>
                                            </div>
                                        </div>

                                        {!session.is_current_device && (
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                disabled={
                                                    revokingId === session.id
                                                }
                                                onClick={() =>
                                                    handleRevokeSingle(
                                                        session.id,
                                                    )
                                                }
                                            >
                                                <Trash2 className="size-3.5" />
                                                {revokingId === session.id
                                                    ? 'Revocando...'
                                                    : 'Revocar'}
                                            </Button>
                                        )}
                                    </li>
                                );
                            })}
                        </ul>
                    )}
                </CardContent>
            </Card>
        </AppLayout>
    );
}
