import { useForm } from '@inertiajs/react';
import { KeyRound } from 'lucide-react';
import type { FormEvent } from 'react';
import { InputError } from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { AppLayout } from '@/layouts/app-layout';
import { update as passwordUpdate } from '@/routes/settings/password';

export default function PasswordSettings() {
    const { data, setData, put, processing, errors, reset } = useForm({
        current_password: '',
        password: '',
        password_confirmation: '',
    });

    function handleSubmit(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        put(passwordUpdate.url(), {
            preserveScroll: true,
            onSuccess: () =>
                reset('current_password', 'password', 'password_confirmation'),
            onError: () => reset('password', 'password_confirmation'),
        });
    }

    return (
        <AppLayout
            title="Cambiar contraseña"
            subtitle="Mantén tu cuenta protegida utilizando una contraseña robusta y única"
        >
            <Card className="max-w-xl">
                <CardHeader>
                    <CardTitle className="flex items-center gap-2">
                        <KeyRound className="size-5 text-primary" />
                        Actualizar contraseña
                    </CardTitle>
                    <CardDescription>
                        Ingresa tu contraseña actual y define una nueva
                        contraseña diferente.
                    </CardDescription>
                </CardHeader>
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
                                        ? 'password-error'
                                        : undefined
                                }
                            />
                            <InputError
                                id="password-error"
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

                        <div className="pt-2">
                            <Button type="submit" disabled={processing}>
                                {processing
                                    ? 'Guardando...'
                                    : 'Actualizar contraseña'}
                            </Button>
                        </div>
                    </form>
                </CardContent>
            </Card>
        </AppLayout>
    );
}
