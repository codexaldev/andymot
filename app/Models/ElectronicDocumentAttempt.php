<?php

declare(strict_types=1);

namespace App\Models;

use App\Exceptions\ElectronicInvoicingException;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Immutable branch-isolated log of electronic dispatch/retry attempts (zero secrets stored).
 *
 * @property int $id
 * @property int $branch_id
 * @property int $electronic_document_id
 * @property int $attempt_number
 * @property string $action
 * @property string $outcome
 * @property int|null $http_status
 * @property string|null $sunat_code
 * @property string|null $message
 * @property int $duration_ms
 * @property CarbonInterface|null $created_at
 * @property-read ElectronicDocument $electronicDocument
 */
#[Fillable([
    'branch_id',
    'electronic_document_id',
    'attempt_number',
    'action',
    'outcome',
    'http_status',
    'sunat_code',
    'message',
    'duration_ms',
])]
class ElectronicDocumentAttempt extends BranchScopedModel
{
    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw ElectronicInvoicingException::immutableLegalRecord('electronic_document_attempts');
        });

        static::deleting(static function (): never {
            throw ElectronicInvoicingException::immutableLegalRecord('electronic_document_attempts');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'attempt_number' => 'integer',
            'http_status' => 'integer',
            'duration_ms' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<ElectronicDocument, $this>
     */
    public function electronicDocument(): BelongsTo
    {
        return $this->belongsTo(ElectronicDocument::class);
    }
}
