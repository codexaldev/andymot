<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForcePasswordChangeRequest;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;
use Inertia\Response;

final class ForcePasswordChangeController extends Controller
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function edit(Request $request): Response|RedirectResponse
    {
        $user = $request->user();

        if ($user instanceof User && ! $user->must_change_password) {
            return redirect()->route('dashboard');
        }

        return Inertia::render('auth/force-password-change');
    }

    public function update(ForcePasswordChangeRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $user->forceFill([
            'password' => Hash::make($request->string('password')->toString()),
            'must_change_password' => false,
            'password_changed_at' => now(),
        ])->save();

        $request->session()->regenerate();

        $this->auditLogger->log(
            logName: 'security',
            event: 'password_changed',
            description: "Contraseña inicial actualizada obligatoriamente por {$user->email}.",
            subject: $user,
            causer: $user,
            properties: ['forced' => true],
            branchId: $user->branch_id,
        );

        return redirect()
            ->route('dashboard')
            ->with('success', 'Contraseña actualizada correctamente. Ya puedes acceder al sistema.');
    }
}
