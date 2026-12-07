import { router, useForm } from '@inertiajs/react';
import { LogOut, ShieldAlert } from 'lucide-react';
import type { FormEvent } from 'react';
import { InputError } from '@/components/input-error';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { AuthLayout } from '@/layouts/auth-layout';
import { logout } from '@/routes';
import { update as forcePasswordUpdate } from '@/routes/password/force';

export default function ForcePasswordChange() {
    const { data, setData, put, processing, errors, reset } = useForm({
        current_password: '',
        password: '',
        password_confirmation: '',
    });

    function handleSubmit(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        put(forcePasswordUpdate.url(), {
            onFinish: () =>
                reset('current_password', 'password', 'password_confirmation'),
        });
    }

    return (
        <AuthLayout
            title="Cambio obligatorio de contraseña"
            description="Por seguridad, debes actualizar tu contraseña temporal antes de continuar."
        >
            <Alert variant="warning">
                <ShieldAlert />
                <AlertTitle>Acción requerida</AlertTitle>
                <AlertDescription>
                    Tu cuenta tiene una contraseña inicial. Define una nueva
                    contraseña segura de al menos 8 caracteres (12 con
                    mayúsculas, números y símbolos en producción).
                </AlertDescription>
            </Alert>

            <Card>
                <CardContent>
                    <form
                        onSubmit={handleSubmit}
                        className="space-y-4"
                        noValidate
                    >
                        <div className="space-y-1.5">
                            <Label htmlFor="current_password">
                                Contraseña actual{' '}
                                <span
                                    aria-hidden="true"
                                    className="text-destructive"
                                >
                                    *
                                </span>
                            </Label>
                            <Input
                                id="current_password"
                                name="current_password"
                                type="password"
                                value={data.current_password}
                                onChange={(e) =>
                                    setData('current_password', e.target.value)
                                }
                                autoComplete="current-password"
                                required
                                autoFocus
                                aria-invalid={Boolean(errors.current_password)}
                                aria-describedby={
                                    errors.current_password
                                        ? 'current-password-error'
                                        : undefined
                                }
                            />
                            <InputError
                                id="current-password-error"
                                message={errors.current_password}
                            />
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="password">
                                Nueva contraseña{' '}
                                <span
                                    aria-hidden="true"
                                    className="text-destructive"
                                >
                                    *
                                </span>
                            </Label>
                            <Input
                                id="password"
                                name="password"
                                type="password"
                                value={data.password}
                                onChange={(e) =>
                                    setData('password', e.target.value)
                                }
                                autoComplete="new-password"
                                required
                                aria-invalid={Boolean(errors.password)}
                                aria-describedby={
                                    errors.password
                                        ? 'new-password-error'
                                        : undefined
                                }
                            />
                            <InputError
                                id="new-password-error"
                                message={errors.password}
                            />
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="password_confirmation">
                                Confirmar nueva contraseña{' '}
                                <span
                                    aria-hidden="true"
                                    className="text-destructive"
                                >
                                    *
                                </span>
                            </Label>
                            <Input
                                id="password_confirmation"
                                name="password_confirmation"
                                type="password"
                                value={data.password_confirmation}
                                onChange={(e) =>
                                    setData(
                                        'password_confirmation',
                                        e.target.value,
                                    )
                                }
                                autoComplete="new-password"
                                required
                            />
                        </div>

                        <div className="flex flex-col gap-2 pt-2">
                            <Button
                                type="submit"
                                className="w-full"
                                disabled={processing}
                            >
                                {processing
                                    ? 'Actualizando contraseña...'
                                    : 'Guardar nueva contraseña'}
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                className="w-full"
                                onClick={() => router.post(logout.url())}
                            >
                                <LogOut className="size-4" />
                                Cerrar sesión
                            </Button>
                        </div>
                    </form>
                </CardContent>
            </Card>
        </AuthLayout>
    );
}
