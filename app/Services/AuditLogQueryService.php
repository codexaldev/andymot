<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;

final class AuditLogQueryService
{
    /** @var list<string> */
    private const array REDACTED_KEYS = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, array{
     *     id: int,
     *     log_name: string,
     *     event: string,
     *     description: string,
     *     subject_type: ?string,
     *     subject_id: ?int,
     *     causer_name: string,
     *     causer_email: ?string,
     *     branch_name: ?string,
     *     properties: array<string, mixed>,
     *     created_at: string
     * }>
     */
    public function paginate(array $filters, int $perPage = 20): LengthAwarePaginator
    {
        $query = ActivityLog::query()
            ->with(['causer', 'branch'])
            ->orderByDesc('id');

        if (is_string($filters['log_name'] ?? null) && $filters['log_name'] !== '' && $filters['log_name'] !== 'all') {
            $query->where('log_name', $filters['log_name']);
        }

        if (is_string($filters['event'] ?? null) && $filters['event'] !== '' && $filters['event'] !== 'all') {
            $query->where('event', $filters['event']);
        }

        if (is_numeric($filters['causer_id'] ?? null)) {
            $query->where('causer_type', User::class)
                ->where('causer_id', (int) $filters['causer_id']);
        }

        if (is_numeric($filters['branch_id'] ?? null)) {
            $query->where('branch_id', (int) $filters['branch_id']);
        }

        if (is_string($filters['date_from'] ?? null) && $filters['date_from'] !== '') {
            $from = Carbon::parse($filters['date_from'], (string) config('app.timezone', 'America/Lima'))->startOfDay();
            $query->where('created_at', '>=', $from);
        }

        if (is_string($filters['date_to'] ?? null) && $filters['date_to'] !== '') {
            $to = Carbon::parse($filters['date_to'], (string) config('app.timezone', 'America/Lima'))->endOfDay();
            $query->where('created_at', '<=', $to);
        }

        if (is_string($filters['search'] ?? null) && trim($filters['search']) !== '') {
            $term = '%'.trim($filters['search']).'%';
            $query->where(static function ($searchQuery) use ($term): void {
                $searchQuery->where('description', 'like', $term)
                    ->orWhere('event', 'like', $term)
                    ->orWhere('log_name', 'like', $term);
            });
        }

        $timezone = (string) config('app.timezone', 'America/Lima');

        /** @var LengthAwarePaginator<int, array{
         *     id: int,
         *     log_name: string,
         *     event: string,
         *     description: string,
         *     subject_type: ?string,
         *     subject_id: ?int,
         *     causer_name: string,
         *     causer_email: ?string,
         *     branch_name: ?string,
         *     properties: array<string, mixed>,
         *     created_at: string
         * }> $paginator
         */
        $paginator = $query->paginate($perPage)->withQueryString()->through(function (ActivityLog $entry) use ($timezone): array {
            $causer = $entry->causer;
            $causerName = $causer instanceof User ? $causer->name : 'Sistema / CLI';
            $causerEmail = $causer instanceof User ? $causer->email : null;
            $rawProperties = $entry->properties?->toArray() ?? [];

            return [
                'id' => $entry->id,
                'log_name' => $entry->log_name ?? 'default',
                'event' => $entry->event ?? 'activity',
                'description' => $entry->description,
                'subject_type' => $entry->subject_type !== null ? class_basename($entry->subject_type) : null,
                'subject_id' => $entry->subject_id,
                'causer_name' => $causerName,
                'causer_email' => $causerEmail,
                'branch_name' => $entry->branch?->name,
                'properties' => $this->stripSecrets($rawProperties),
                'created_at' => $entry->created_at?->copy()->timezone($timezone)->format('d/m/Y H:i:s') ?? '',
            ];
        });

        return $paginator;
    }

    /**
     * @param  array<string|int, mixed>  $data
     * @return array<string, mixed>
     */
    private function stripSecrets(array $data): array
    {
        $sanitized = [];

        foreach ($data as $key => $value) {
            $keyStr = (string) $key;
            if (in_array(strtolower($keyStr), self::REDACTED_KEYS, true)) {
                continue;
            }

            $sanitized[$keyStr] = is_array($value) ? $this->stripSecrets($value) : $value;
        }

        return $sanitized;
    }
}
