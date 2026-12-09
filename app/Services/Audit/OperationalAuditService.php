<?php

declare(strict_types=1);

namespace App\Services\Audit;

use App\Models\OperationalAuditLog;
use App\Models\User;
use Carbon\CarbonInterface;

/**
 * Centralized service for recording minimalist operational audit entries
 * (Stage 1: stock transfer receipts; Stage 2: sales & cash receipts).
 */
final readonly class OperationalAuditService
{
    public function record(
        User $actor,
        string $action,
        string $documentNumber,
        string $description,
        ?int $branchId = null,
        ?CarbonInterface $occurredAt = null,
    ): OperationalAuditLog {
        return OperationalAuditLog::query()->create([
            'user_id' => $actor->id,
            'branch_id' => $branchId,
            'action' => trim($action),
            'document_number' => trim($documentNumber),
            'description' => trim($description),
            'occurred_at' => $occurredAt ?? now(),
        ]);
    }
}
