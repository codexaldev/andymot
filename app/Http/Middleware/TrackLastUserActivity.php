<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces inactivity session timeout using `last_user_activity` while explicitly excluding
 * background alert polling routes so polling never keeps an idle session alive (R-TECH-05 / CA-10-02).
 */
final class TrackLastUserActivity
{
    public const string SESSION_KEY = 'last_user_activity';

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user instanceof User) {
            return $next($request);
        }

        $isPolling = $request->routeIs('alerts.poll') || $request->header('X-Codexal-Polling') === '1';
        $lifetimeSeconds = max(60, ((int) config('session.lifetime', 120)) * 60);
        $nowTimestamp = now()->getTimestamp();

        $lastActivity = $request->session()->get(self::SESSION_KEY);
        if (is_numeric($lastActivity)) {
            $idleSeconds = $nowTimestamp - (int) $lastActivity;
            if ($idleSeconds > $lifetimeSeconds) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                if ($isPolling || ($request->expectsJson() && ! $request->header('X-Inertia'))) {
                    return response()->json([
                        'message' => 'Tu sesión expiró por inactividad.',
                        'code' => 'session_expired',
                    ], 401);
                }

                return redirect()
                    ->route('login')
                    ->withErrors(['email' => 'Tu sesión expiró por inactividad. Vuelve a iniciar sesión.']);
            }
        } elseif (! $isPolling) {
            $request->session()->put(self::SESSION_KEY, $nowTimestamp);
        }

        $previousDbActivity = null;
        $sessionId = $request->session()->getId();
        $usesDatabaseSession = config('session.driver') === 'database' && $sessionId !== '';

        if ($isPolling && $usesDatabaseSession) {
            $connection = config('session.connection');
            $table = (string) config('session.table', 'sessions');
            $existing = DB::connection(is_string($connection) ? $connection : null)
                ->table($table)
                ->where('id', $sessionId)
                ->value('last_activity');
            if (is_numeric($existing)) {
                $previousDbActivity = (int) $existing;
            }
        }

        if (! $isPolling) {
            $request->session()->put(self::SESSION_KEY, $nowTimestamp);
        }

        $response = $next($request);

        // Preserve DB session last_activity untouched for polling requests as well.
        if ($isPolling && $usesDatabaseSession && $previousDbActivity !== null) {
            $connection = config('session.connection');
            $table = (string) config('session.table', 'sessions');
            DB::connection(is_string($connection) ? $connection : null)
                ->table($table)
                ->where('id', $sessionId)
                ->update(['last_activity' => $previousDbActivity]);
        }

        return $response;
    }
}
