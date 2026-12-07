<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Branch;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

final class EnsureUserIsActive
{
    /**
     * Verifies against the database on every request that both the user and
     * their assigned branch (when applicable) remain active (R-RBAC-04 / CA-02-03).
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return $next($request);
        }

        $freshUser = User::query()
            ->select(['id', 'branch_id', 'is_active'])
            ->find($user->id);

        if (! $freshUser instanceof User || ! $freshUser->is_active) {
            return $this->terminateSession($request, __('auth.inactive'));
        }

        if ($freshUser->branch_id !== null) {
            $branchActive = Branch::query()
                ->whereKey($freshUser->branch_id)
                ->where('is_active', true)
                ->exists();

            if (! $branchActive) {
                return $this->terminateSession($request, __('auth.branch_inactive'));
            }
        }

        return $next($request);
    }

    private function terminateSession(Request $request, string $message): Response
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            abort(403, $message);
        }

        return redirect()
            ->route('login')
            ->withErrors(['email' => $message]);
    }
}
