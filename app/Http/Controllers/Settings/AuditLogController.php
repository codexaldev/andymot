<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\AuditLogFilterRequest;
use App\Models\Branch;
use App\Models\OperationalAuditLog;
use App\Models\User;
use App\Services\AuditLogQueryService;
use Inertia\Inertia;
use Inertia\Response;

final class AuditLogController extends Controller
{
    public function __construct(
        private readonly AuditLogQueryService $auditLogQueryService,
    ) {}

    public function index(AuditLogFilterRequest $request): Response
    {
        $filters = $request->validated();
        $timezone = (string) config('app.timezone', 'America/Lima');

        $operationalQuery = OperationalAuditLog::query()
            ->with('user:id,name,email')
            ->orderByDesc('occurred_at')
            ->orderByDesc('id');

        if (isset($filters['causer_id']) && is_numeric($filters['causer_id']) && (int) $filters['causer_id'] > 0) {
            $operationalQuery->where('user_id', (int) $filters['causer_id']);
        }

        if (isset($filters['search']) && is_string($filters['search']) && trim($filters['search']) !== '') {
            $term = '%'.trim($filters['search']).'%';
            $operationalQuery->where(static function ($q) use ($term): void {
                $q->where('description', 'like', $term)
                    ->orWhere('document_number', 'like', $term)
                    ->orWhereHas('user', static function ($uq) use ($term): void {
                        $uq->where('name', 'like', $term)
                            ->orWhere('email', 'like', $term);
                    });
            });
        }

        $operationalLogs = $operationalQuery
            ->paginate(25)
            ->withQueryString()
            ->through(static fn (OperationalAuditLog $entry): array => [
                'id' => $entry->id,
                'user_name' => $entry->user->name,
                'user_email' => $entry->user->email,
                'action' => $entry->action,
                'document_number' => $entry->document_number,
                'description' => $entry->description,
                'occurred_at' => $entry->occurred_at->copy()->timezone($timezone)->format('d/m/Y H:i:s'),
            ]);

        return Inertia::render('settings/audit-log', [
            'logs' => $this->auditLogQueryService->paginate($filters),
            'operationalLogs' => $operationalLogs,
            'filters' => [
                'log_name' => is_string($filters['log_name'] ?? null) ? $filters['log_name'] : 'all',
                'event' => is_string($filters['event'] ?? null) ? $filters['event'] : 'all',
                'causer_id' => isset($filters['causer_id']) ? (string) $filters['causer_id'] : '',
                'branch_id' => isset($filters['branch_id']) ? (string) $filters['branch_id'] : '',
                'date_from' => is_string($filters['date_from'] ?? null) ? $filters['date_from'] : '',
                'date_to' => is_string($filters['date_to'] ?? null) ? $filters['date_to'] : '',
                'search' => is_string($filters['search'] ?? null) ? $filters['search'] : '',
            ],
            'users' => User::query()
                ->orderBy('name')
                ->get(['id', 'name', 'email'])
                ->map(static fn (User $u): array => [
                    'id' => $u->id,
                    'name' => $u->name,
                    'email' => $u->email,
                ])
                ->values()
                ->all(),
            'branches' => Branch::query()
                ->orderByDesc('is_main')
                ->orderBy('code')
                ->get(['id', 'code', 'name'])
                ->map(static fn (Branch $b): array => [
                    'id' => $b->id,
                    'code' => $b->code,
                    'name' => $b->name,
                ])
                ->values()
                ->all(),
        ]);
    }
}
