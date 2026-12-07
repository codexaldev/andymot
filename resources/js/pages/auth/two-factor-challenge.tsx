import { useForm } from '@inertiajs/react';
import { KeyRound, ShieldCheck } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { InputError } from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { AuthLayout } from '@/layouts/auth-layout';
import { store as twoFactorLoginStore } from '@/routes/two-factor/login';

export default function TwoFactorChallenge() {
    const [useRecoveryCode, setUseRecoveryCode] = useState(false);

    const { data, setData, post, processing, errors, reset } = useForm({
        code: '',
        recovery_code: '',
    });

    function handleSubmit(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        post(twoFactorLoginStore.url(), {
            onFinish: () => reset('code', 'recovery_code'),
        });
    }

    function toggleMode(): void {
        setUseRecoveryCode((current) => !current);
        reset('code', 'recovery_code');
    }

    return (
        <AuthLayout
            title="Verificación en dos pasos (2FA)"
            description={
                useRecoveryCode
                    ? 'Ingresa uno de tus códigos de recuperación de emergencia.'
                    : 'Ingresa el código de 6 dígitos generado por tu aplicación autenticadora.'
            }
        >
            <Card>
                <CardContent>
                    <form
                        onSubmit={handleSubmit}
                        className="space-y-5"
                        noValidate
                    >
                        {useRecoveryCode ? (
                            <div className="space-y-1.5">
                                <Label htmlFor="recovery_code">
                                    Código de recuperación{' '}
                                    <span
                                        aria-hidden="true"
                                        className="text-destructive"
                                    >
                                        *
                                    </span>
                                </Label>
                                <Input
                                    id="recovery_code"
                                    name="recovery_code"
                                    type="text"
                                    value={data.recovery_code}
                                    onChange={(e) =>
                                        setData('recovery_code', e.target.value)
                                    }
                                    autoComplete="one-time-code"
                                    autoCorrect="off"
                                    spellCheck={false}
                                    autoFocus
                                    required
                                    aria-invalid={Boolean(errors.recovery_code)}
                                />
                                <InputError message={errors.recovery_code} />
                            </div>
                        ) : (
                            <div className="space-y-1.5">
                                <Label htmlFor="code">
                                    Código de autenticación (6 dígitos){' '}
                                    <span
                                        aria-hidden="true"
                                        className="text-destructive"
                                    >
                                        *
                                    </span>
                                </Label>
                                <Input
                                    id="code"
                                    name="code"
                                    type="text"
                                    inputMode="numeric"
                                    maxLength={6}
                                    value={data.code}
                                    onChange={(e) =>
                                        setData(
                                            'code',
                                            e.target.value.replace(/\D/g, ''),
                                        )
                                    }
                                    autoComplete="one-time-code"
                                    autoCorrect="off"
                                    spellCheck={false}
                                    autoFocus
                                    required
                                    aria-invalid={Boolean(errors.code)}
                                    placeholder="000000"
                                />
                                <InputError message={errors.code} />
                            </div>
                        )}

                        <div className="space-y-2">
                            <Button
                                type="submit"
                                className="w-full"
                                disabled={processing}
                            >
                                <ShieldCheck className="size-4" />
                                {processing ? 'Verificando...' : 'Verificar'}
                            </Button>

                            <Button
                                type="button"
                                variant="ghost"
                                className="w-full"
                                onClick={toggleMode}
                            >
                                <KeyRound className="size-4" />
                                {useRecoveryCode
                                    ? 'Usar código de la aplicación autenticadora'
                                    : 'Usar un código de recuperación'}
                            </Button>
                        </div>
                    </form>
                </CardContent>
            </Card>
        </AuthLayout>
    );
}
