<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class UserSessionService
{
    /**
     * @return list<array{
     *     id: string,
     *     ip_address: ?string,
     *     is_current_device: bool,
     *     browser: string,
     *     platform: string,
     *     last_active_at: string,
     *     last_active_human: string
     * }>
     */
    public function listForUser(User $user, string $currentSessionId): array
    {
        if (config('session.driver') !== 'database') {
            return [];
        }

        $connection = config('session.connection');
        $table = (string) config('session.table', 'sessions');

        $rows = DB::connection(is_string($connection) ? $connection : null)
            ->table($table)
            ->where('user_id', $user->id)
            ->orderByDesc('last_activity')
            ->get(['id', 'ip_address', 'user_agent', 'last_activity']);

        $sessions = [];

        foreach ($rows as $row) {
            $id = (string) $row->id;
            $userAgent = is_string($row->user_agent) ? $row->user_agent : '';
            $lastActivity = Carbon::createFromTimestamp((int) $row->last_activity)
                ->timezone((string) config('app.timezone', 'America/Lima'));

            $sessions[] = [
                'id' => $id,
                'ip_address' => is_string($row->ip_address) ? $row->ip_address : null,
                'is_current_device' => hash_equals($currentSessionId, $id),
                'browser' => $this->detectBrowser($userAgent),
                'platform' => $this->detectPlatform($userAgent),
                'last_active_at' => $lastActivity->format('d/m/Y H:i'),
                'last_active_human' => $lastActivity->settings(['locale' => 'es'])->diffForHumans(),
            ];
        }

        return $sessions;
    }

    public function revokeSession(User $user, string $sessionId): bool
    {
        if (config('session.driver') !== 'database') {
            return false;
        }

        $connection = config('session.connection');
        $table = (string) config('session.table', 'sessions');

        $deleted = DB::connection(is_string($connection) ? $connection : null)
            ->table($table)
            ->where('user_id', $user->id)
            ->where('id', $sessionId)
            ->delete();

        return $deleted > 0;
    }

    public function revokeOtherSessions(User $user, string $currentSessionId): int
    {
        if (config('session.driver') !== 'database') {
            return 0;
        }

        $connection = config('session.connection');
        $table = (string) config('session.table', 'sessions');

        return DB::connection(is_string($connection) ? $connection : null)
            ->table($table)
            ->where('user_id', $user->id)
            ->where('id', '!=', $currentSessionId)
            ->delete();
    }

    public function revokeAllForUser(User $user): int
    {
        if (config('session.driver') !== 'database') {
            return 0;
        }

        $connection = config('session.connection');
        $table = (string) config('session.table', 'sessions');

        return DB::connection(is_string($connection) ? $connection : null)
            ->table($table)
            ->where('user_id', $user->id)
            ->delete();
    }

    private function detectBrowser(string $userAgent): string
    {
        if ($userAgent === '') {
            return 'Desconocido';
        }

        return match (true) {
            str_contains($userAgent, 'Edg/') => 'Microsoft Edge',
            str_contains($userAgent, 'OPR/') || str_contains($userAgent, 'Opera') => 'Opera',
            str_contains($userAgent, 'Firefox/') => 'Mozilla Firefox',
            str_contains($userAgent, 'Chrome/') => 'Google Chrome',
            str_contains($userAgent, 'Safari/') => 'Safari',
            default => 'Navegador web',
        };
    }

    private function detectPlatform(string $userAgent): string
    {
        if ($userAgent === '') {
            return 'Sistema desconocido';
        }

        return match (true) {
            str_contains($userAgent, 'Windows') => 'Windows',
            str_contains($userAgent, 'Android') => 'Android',
            str_contains($userAgent, 'iPhone') || str_contains($userAgent, 'iPad') => 'iOS',
            str_contains($userAgent, 'Macintosh') || str_contains($userAgent, 'Mac OS X') => 'macOS',
            str_contains($userAgent, 'Linux') => 'Linux',
            default => 'Otro dispositivo',
        };
    }
}
