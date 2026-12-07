<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\RevokeOtherSessionsRequest;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\UserSessionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

final class ActiveSessionController extends Controller
{
    public function __construct(
        private readonly UserSessionService $userSessionService,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('settings/sessions', [
            'sessions' => $this->userSessionService->listForUser($user, $request->session()->getId()),
            'sessionDriver' => (string) config('session.driver'),
        ]);
    }

    public function destroy(Request $request, string $sessionId): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (hash_equals($request->session()->getId(), $sessionId)) {
            return redirect()
                ->route('settings.sessions.index')
                ->with('error', 'No puedes revocar tu sesión actual desde esta lista. Usa "Cerrar sesión".');
        }

        $revoked = $this->userSessionService->revokeSession($user, $sessionId);

        if (! $revoked) {
            return redirect()
                ->route('settings.sessions.index')
                ->with('error', 'La sesión indicada no existe o no pertenece a tu cuenta.');
        }

        return redirect()
            ->route('settings.sessions.index')
            ->with('success', 'Sesión revocada correctamente.');
    }

    public function destroyOthers(RevokeOtherSessionsRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $password = $request->string('current_password')->toString();

        Auth::logoutOtherDevices($password);
        $revoked = $this->userSessionService->revokeOtherSessions($user, $request->session()->getId());

        $this->auditLogger->log(
            logName: 'security',
            event: 'sessions_revoked',
            description: "Se revocaron otras sesiones activas de {$user->email}.",
            subject: $user,
            causer: $user,
            properties: ['revoked_count' => $revoked],
            branchId: $user->branch_id,
        );

        return redirect()
            ->route('settings.sessions.index')
            ->with('success', 'Se cerraron todas las demás sesiones activas.');
    }
}
