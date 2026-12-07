<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Fortify;

final class TwoFactorController extends Controller
{
    public function edit(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        $confirmedAt = $request->session()->get('auth.password_confirmed_at', 0);
        $timeout = (int) config('auth.password_timeout', 10800);
        $passwordConfirmed = is_numeric($confirmedAt) && (time() - (int) $confirmedAt) < $timeout;

        $twoFactorEnabled = $user->hasEnabledTwoFactorAuthentication();
        $twoFactorPending = $user->two_factor_secret !== null && $user->two_factor_confirmed_at === null;
        $requiresTwoFactor = app()->isProduction() && $user->isGeneralAdmin();

        $qrCodeSvg = null;
        $setupKey = null;
        $recoveryCodes = [];

        $secret = $user->two_factor_secret;

        if ($twoFactorPending && $passwordConfirmed && $secret !== null) {
            $qrCodeSvg = $user->twoFactorQrCodeSvg();
            $setupKey = (string) Fortify::currentEncrypter()->decrypt($secret);
        }

        if ($twoFactorEnabled && $passwordConfirmed) {
            /** @var list<string> $codes */
            $codes = array_values(array_filter(
                $user->recoveryCodes(),
                static fn (mixed $code): bool => is_string($code),
            ));
            $recoveryCodes = $codes;
        }

        return Inertia::render('settings/two-factor', [
            'twoFactorEnabled' => $twoFactorEnabled,
            'twoFactorPending' => $twoFactorPending,
            'requiresTwoFactor' => $requiresTwoFactor,
            'passwordConfirmed' => $passwordConfirmed,
            'qrCodeSvg' => $qrCodeSvg,
            'setupKey' => $setupKey,
            'recoveryCodes' => $recoveryCodes,
        ]);
    }
}
