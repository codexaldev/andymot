<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\AuditLogFilterRequest;
use App\Models\Branch;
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

        return Inertia::render('settings/audit-log', [
            'logs' => $this->auditLogQueryService->paginate($filters),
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
