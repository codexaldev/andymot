<?php

declare(strict_types=1);

namespace App\Http\Responses;

use App\Models\User;
use App\Services\Navigation\BlockNavigationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse as TwoFactorLoginResponseContract;

final readonly class LoginResponse implements LoginResponseContract, TwoFactorLoginResponseContract
{
    public function __construct(
        private BlockNavigationService $navigationService,
    ) {}

    public function toResponse($request): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        $target = $user instanceof User
            ? $this->navigationService->resolveLandingUrl($user)
            : '/blocks';

        if ($request->wantsJson()) {
            return response()->json(['two_factor' => false, 'redirect' => $target]);
        }

        return redirect()->intended($target);
    }
}
