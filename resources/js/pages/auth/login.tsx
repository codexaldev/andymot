import { useForm } from '@inertiajs/react';
import { Eye, EyeOff, Lock, LogIn, Mail } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { InputError } from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { CHRISTMAS_THEME_ENABLED } from '@/config/theme';
import { AuthLayout } from '@/layouts/auth-layout';
import { cn } from '@/lib/utils';
import { store as loginStore } from '@/routes/login';

export default function Login() {
    const [showPassword, setShowPassword] = useState(false);

    const { data, setData, post, processing, errors, reset } = useForm({
        email: '',
        password: '',
        remember: false,
    });

    function handleSubmit(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        post(loginStore.url(), {
            onFinish: () => reset('password'),
        });
    }

    return (
        <AuthLayout
            title="Iniciar sesión"
            description="Ingresa tus credenciales para acceder al sistema administrativo."
        >
            <Card
                className={cn(
                    CHRISTMAS_THEME_ENABLED &&
                        'w-full max-w-[430px] rounded-3xl border-0 bg-white p-7 shadow-2xl sm:p-8',
                )}
            >
                <CardContent className={cn(CHRISTMAS_THEME_ENABLED && 'p-0')}>
                    <form
                        onSubmit={handleSubmit}
                        className="space-y-5"
                        noValidate
                    >
                        <div className="space-y-1.5">
                            <Label
                                htmlFor="email"
                                className={cn(
                                    CHRISTMAS_THEME_ENABLED &&
                                        'font-semibold text-slate-800',
                                )}
                            >
                                Correo electrónico{' '}
                                <span
                                    aria-hidden="true"
                                    className="text-destructive"
                                >
                                    *
                                </span>
                            </Label>
                            <div className="relative">
                                {CHRISTMAS_THEME_ENABLED && (
                                    <Mail
                                        aria-hidden="true"
                                        className="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-slate-400"
                                    />
                                )}
                                <Input
                                    id="email"
                                    name="email"
                                    type="email"
                                    value={data.email}
                                    onChange={(e) =>
                                        setData('email', e.target.value)
                                    }
                                    autoComplete="username"
                                    autoCorrect="off"
                                    autoCapitalize="none"
                                    spellCheck={false}
                                    required
                                    autoFocus
                                    aria-invalid={Boolean(errors.email)}
                                    aria-describedby={
                                        errors.email ? 'email-error' : undefined
                                    }
                                    placeholder="usuario@empresa.pe"
                                    className={cn(
                                        CHRISTMAS_THEME_ENABLED &&
                                            'h-11 rounded-xl border-slate-200 bg-slate-50/70 pl-10 text-slate-900 placeholder:text-slate-400 focus-visible:border-[#d4a853] focus-visible:bg-white focus-visible:ring-[#d4a853]/35',
                                    )}
                                />
                            </div>
                            <InputError
                                id="email-error"
                                message={errors.email}
                            />
                        </div>

                        <div className="space-y-1.5">
                            <Label
                                htmlFor="password"
                                className={cn(
                                    CHRISTMAS_THEME_ENABLED &&
                                        'font-semibold text-slate-800',
                                )}
                            >
                                Contraseña{' '}
                                <span
                                    aria-hidden="true"
                                    className="text-destructive"
                                >
                                    *
                                </span>
                            </Label>
                            <div className="relative">
                                {CHRISTMAS_THEME_ENABLED && (
                                    <Lock
                                        aria-hidden="true"
                                        className="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-slate-400"
                                    />
                                )}
                                <Input
                                    id="password"
                                    name="password"
                                    type={showPassword ? 'text' : 'password'}
                                    value={data.password}
                                    onChange={(e) =>
                                        setData('password', e.target.value)
                                    }
                                    autoComplete="current-password"
                                    required
                                    aria-invalid={Boolean(errors.password)}
                                    aria-describedby={
                                        errors.password
                                            ? 'password-error'
                                            : undefined
                                    }
                                    className={cn(
                                        'pr-10',
                                        CHRISTMAS_THEME_ENABLED &&
                                            'h-11 rounded-xl border-slate-200 bg-slate-50/70 pl-10 text-slate-900 focus-visible:border-[#d4a853] focus-visible:bg-white focus-visible:ring-[#d4a853]/35',
                                    )}
                                />
                                <button
                                    type="button"
                                    aria-pressed={showPassword}
                                    aria-label={
                                        showPassword
                                            ? 'Ocultar contraseña'
                                            : 'Mostrar contraseña'
                                    }
                                    onClick={() =>
                                        setShowPassword((current) => !current)
                                    }
                                    className="absolute top-1/2 right-2.5 -translate-y-1/2 cursor-pointer rounded p-1 text-muted-foreground hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring"
                                >
                                    {showPassword ? (
                                        <EyeOff className="size-4" />
                                    ) : (
                                        <Eye className="size-4" />
                                    )}
                                </button>
                            </div>
                            <InputError
                                id="password-error"
                                message={errors.password}
                            />
                        </div>

                        <div className="flex items-center gap-2">
                            <input
                                id="remember"
                                name="remember"
                                type="checkbox"
                                checked={data.remember}
                                onChange={(e) =>
                                    setData('remember', e.target.checked)
                                }
                                className="size-4 cursor-pointer rounded border-input accent-[#0e5c3e]"
                            />
                            <Label
                                htmlFor="remember"
                                className={cn(
                                    'cursor-pointer font-normal',
                                    CHRISTMAS_THEME_ENABLED
                                        ? 'text-slate-600'
                                        : 'text-muted-foreground',
                                )}
                            >
                                Mantener sesión iniciada en este equipo
                            </Label>
                        </div>

                        <Button
                            type="submit"
                            className={cn(
                                'w-full',
                                CHRISTMAS_THEME_ENABLED &&
                                    'h-11 rounded-xl bg-[#b91c1c] font-bold text-white shadow-md hover:bg-[#991b1b] hover:opacity-100 focus-visible:border-[#d4a853] focus-visible:ring-[#d4a853]/40',
                            )}
                            disabled={processing}
                        >
                            {CHRISTMAS_THEME_ENABLED ? (
                                <LogIn className="size-4" />
                            ) : (
                                <Lock className="size-4" />
                            )}
                            {processing
                                ? 'Ingresando...'
                                : 'Ingresar al sistema'}
                        </Button>
                    </form>
                </CardContent>
            </Card>
        </AuthLayout>
    );
}
