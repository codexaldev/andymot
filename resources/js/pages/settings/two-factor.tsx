import { Link, router, useForm } from '@inertiajs/react';
import {
    AlertTriangle,
    KeyRound,
    RefreshCw,
    ShieldCheck,
    ShieldOff,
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
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { AppLayout } from '@/layouts/app-layout';
import { confirm as passwordConfirm } from '@/routes/password';
import {
    confirm as twoFactorConfirm,
    disable as twoFactorDisable,
    enable as twoFactorEnable,
    regenerateRecoveryCodes,
} from '@/routes/two-factor';

type TwoFactorPageProps = {
    twoFactorEnabled: boolean;
    twoFactorPending: boolean;
    requiresTwoFactor: boolean;
    passwordConfirmed: boolean;
    qrCodeSvg: string | null;
    setupKey: string | null;
    recoveryCodes: string[];
};

export default function TwoFactorSettings({
    twoFactorEnabled,
    twoFactorPending,
    requiresTwoFactor,
    passwordConfirmed,
    qrCodeSvg,
    setupKey,
    recoveryCodes,
}: TwoFactorPageProps) {
    const [processingAction, setProcessingAction] = useState(false);

    const confirmForm = useForm({
        code: '',
    });

    function handleEnable(): void {
        setProcessingAction(true);
        router.post(
            twoFactorEnable.url(),
            {},
            {
                preserveScroll: true,
                onFinish: () => setProcessingAction(false),
            },
        );
    }

    function handleConfirm(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        confirmForm.post(twoFactorConfirm.url(), {
            errorBag: 'confirmTwoFactorAuthentication',
            preserveScroll: true,
            onSuccess: () => confirmForm.reset(),
        });
    }

    function handleDisable(): void {
        setProcessingAction(true);
        router.delete(twoFactorDisable.url(), {
            preserveScroll: true,
            onFinish: () => setProcessingAction(false),
        });
    }

    function handleRegenerateCodes(): void {
        setProcessingAction(true);
        router.post(
            regenerateRecoveryCodes.url(),
            {},
            {
                preserveScroll: true,
                onFinish: () => setProcessingAction(false),
            },
        );
    }

    const qrImageSrc = qrCodeSvg
        ? `data:image/svg+xml;charset=utf-8,${encodeURIComponent(qrCodeSvg)}`
        : null;

    return (
        <AppLayout
            title="Autenticación en dos pasos (2FA)"
            subtitle="Protege tu cuenta con códigos temporales TOTP (Google Authenticator, Authy o Microsoft Authenticator)"
        >
            {requiresTwoFactor && !twoFactorEnabled && (
                <Alert variant="warning">
                    <AlertTriangle />
                    <AlertTitle>2FA obligatorio en producción</AlertTitle>
                    <AlertDescription>
                        Como Administrador General en entorno de producción,
                        debes activar y confirmar la autenticación en dos pasos
                        para operar el sistema.
                    </AlertDescription>
                </Alert>
            )}

            <Card className="max-w-2xl">
                <CardHeader>
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <CardTitle className="flex items-center gap-2">
                            <ShieldCheck className="size-5 text-primary" />
                            Estado de seguridad 2FA
                        </CardTitle>
                        <Badge
                            variant={
                                twoFactorEnabled
                                    ? 'success'
                                    : twoFactorPending
                                      ? 'warning'
                                      : 'secondary'
                            }
                        >
                            {twoFactorEnabled
                                ? 'Activo y confirmado'
                                : twoFactorPending
                                  ? 'Pendiente de confirmación'
                                  : 'Desactivado'}
                        </Badge>
                    </div>
                    <CardDescription>
                        En caso de pérdida del dispositivo de un Administrador
                        General, el rescate se ejecuta en el servidor mediante{' '}
                        <code>
                            php artisan admin:reset-2fa &#123;email&#125;
                        </code>
                        .
                    </CardDescription>
                </CardHeader>

                <CardContent className="space-y-6">
                    {!passwordConfirmed && (
                        <Alert>
                            <KeyRound />
                            <AlertTitle>Confirmación requerida</AlertTitle>
                            <AlertDescription className="space-y-3">
                                <p>
                                    Para activar, desactivar o consultar códigos
                                    2FA primero debes confirmar tu contraseña
                                    actual.
                                </p>
                                <Button size="sm" variant="outline" asChild>
                                    <Link href={passwordConfirm.url()}>
                                        Confirmar contraseña
                                    </Link>
                                </Button>
                            </AlertDescription>
                        </Alert>
                    )}

                    {!twoFactorEnabled && !twoFactorPending && (
                        <Button
                            type="button"
                            disabled={processingAction}
                            onClick={handleEnable}
                        >
                            <ShieldCheck className="size-4" />
                            {processingAction
                                ? 'Iniciando...'
                                : 'Activar autenticación 2FA'}
                        </Button>
                    )}

                    {twoFactorPending && (
                        <div className="space-y-4 rounded-lg border bg-muted/30 p-4">
                            <p className="text-sm font-medium">
                                Escanea este código QR con tu aplicación
                                autenticadora e ingresa el código de 6 dígitos
                                para confirmar la activación.
                            </p>

                            {qrImageSrc && (
                                <div className="flex flex-col items-start gap-4 sm:flex-row sm:items-center">
                                    <div className="rounded-lg border bg-white p-3">
                                        <img
                                            src={qrImageSrc}
                                            alt="Código QR para configurar 2FA"
                                            className="size-44"
                                        />
                                    </div>
                                    {setupKey && (
                                        <div className="space-y-1">
                                            <p className="text-xs font-medium text-muted-foreground">
                                                Clave de configuración manual
                                            </p>
                                            <code className="block rounded bg-card px-3 py-2 font-mono text-xs break-all">
                                                {setupKey}
                                            </code>
                                        </div>
                                    )}
                                </div>
                            )}

                            <form
                                onSubmit={handleConfirm}
                                className="max-w-xs space-y-3"
                                noValidate
                            >
                                <div className="space-y-1.5">
                                    <Label htmlFor="two_factor_code">
                                        Código de verificación (6 dígitos){' '}
                                        <span
                                            aria-hidden="true"
                                            className="text-destructive"
                                        >
                                            *
                                        </span>
                                    </Label>
                                    <Input
                                        id="two_factor_code"
                                        name="code"
                                        type="text"
                                        inputMode="numeric"
                                        maxLength={6}
                                        autoComplete="one-time-code"
                                        value={confirmForm.data.code}
                                        onChange={(e) =>
                                            confirmForm.setData(
                                                'code',
                                                e.target.value.replace(
                                                    /\D/g,
                                                    '',
                                                ),
                                            )
                                        }
                                        placeholder="000000"
                                        required
                                        aria-invalid={Boolean(
                                            confirmForm.errors.code,
                                        )}
                                    />
                                    <InputError
                                        message={confirmForm.errors.code}
                                    />
                                </div>
                                <div className="flex gap-2">
                                    <Button
                                        type="submit"
                                        disabled={confirmForm.processing}
                                    >
                                        {confirmForm.processing
                                            ? 'Confirmando...'
                                            : 'Confirmar 2FA'}
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        disabled={processingAction}
                                        onClick={handleDisable}
                                    >
                                        Cancelar
                                    </Button>
                                </div>
                            </form>
                        </div>
                    )}

                    {twoFactorEnabled && (
                        <div className="space-y-4">
                            {recoveryCodes.length > 0 && (
                                <div className="space-y-2 rounded-lg border bg-muted/30 p-4">
                                    <p className="text-sm font-semibold">
                                        Códigos de recuperación de emergencia
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        Guarda estos códigos en un lugar seguro.
                                        Cada código puede usarse una sola vez si
                                        pierdes acceso a tu teléfono.
                                    </p>
                                    <div className="grid grid-cols-2 gap-2 pt-2 font-mono text-xs">
                                        {recoveryCodes.map((code) => (
                                            <div
                                                key={code}
                                                className="rounded border bg-card px-2.5 py-1.5"
                                            >
                                                {code}
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            )}

                            <div className="flex flex-wrap gap-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    disabled={processingAction}
                                    onClick={handleRegenerateCodes}
                                >
                                    <RefreshCw className="size-4" />
                                    Regenerar códigos de recuperación
                                </Button>

                                {!requiresTwoFactor && (
                                    <Button
                                        type="button"
                                        variant="destructive"
                                        disabled={processingAction}
                                        onClick={handleDisable}
                                    >
                                        <ShieldOff className="size-4" />
                                        Desactivar 2FA
                                    </Button>
                                )}
                            </div>
                        </div>
                    )}
                </CardContent>
            </Card>
        </AppLayout>
    );
}
