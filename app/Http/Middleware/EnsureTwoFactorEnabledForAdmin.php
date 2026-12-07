<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces confirmed Two-Factor Authentication for general_admin in production (R-RBAC-04 / CA-02-03).
 */
final class EnsureTwoFactorEnabledForAdmin
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return $next($request);
        }

        if (! app()->isProduction()) {
            return $next($request);
        }

        if (! $user->isGeneralAdmin() || $user->hasEnabledTwoFactorAuthentication()) {
            return $next($request);
        }

        if ($request->routeIs(
            'settings.two-factor.edit',
            'two-factor.*',
            'password.confirm',
            'password.confirm.store',
            'password.confirmation',
            'password.force.edit',
            'password.force.update',
            'logout',
        )) {
            return $next($request);
        }

        return redirect()
            ->route('settings.two-factor.edit')
            ->with('error', 'Por seguridad en producción, debes activar y confirmar la autenticación en dos pasos (2FA) antes de continuar.');
    }
}
