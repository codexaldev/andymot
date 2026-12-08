<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\BoletaDispatchMode;
use App\Enums\ElectronicEnvironment;
use App\Enums\ElectronicProviderType;
use App\Enums\InvoiceElectronicStatus;
use App\Exceptions\ElectronicInvoicingException;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Branch-isolated SUNAT electronic document state & archived legal artifacts (R-TAX-03..04 / R-CONT-01).
 *
 * @property int $id
 * @property int $branch_id
 * @property int $invoice_id
 * @property ElectronicProviderType $provider
 * @property ElectronicEnvironment $environment
 * @property BoletaDispatchMode $dispatch_mode
 * @property InvoiceElectronicStatus $status
 * @property int $attempts
 * @property CarbonInterface|null $last_attempt_at
 * @property CarbonInterface|null $next_retry_at
 * @property string|null $sunat_ticket
 * @property string|null $sunat_response_code
 * @property string|null $sunat_response_description
 * @property list<string>|null $sunat_notes
 * @property string|null $digest_hash
 * @property string|null $qr_payload
 * @property string|null $xml_path
 * @property string|null $cdr_path
 * @property string|null $legal_pdf_a4_path
 * @property string|null $legal_pdf_80mm_path
 * @property CarbonInterface|null $sent_at
 * @property CarbonInterface|null $accepted_at
 * @property CarbonInterface|null $rejected_at
 * @property CarbonInterface|null $voided_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Invoice $invoice
 * @property-read Collection<int, ElectronicDocumentAttempt> $attemptLogs
 */
#[Fillable([
    'branch_id',
    'invoice_id',
    'provider',
    'environment',
    'dispatch_mode',
    'status',
    'attempts',
    'last_attempt_at',
    'next_retry_at',
    'sunat_ticket',
    'sunat_response_code',
    'sunat_response_description',
    'sunat_notes',
    'digest_hash',
    'qr_payload',
    'xml_path',
    'cdr_path',
    'legal_pdf_a4_path',
    'legal_pdf_80mm_path',
    'sent_at',
    'accepted_at',
    'rejected_at',
    'voided_at',
])]
class ElectronicDocument extends BranchScopedModel
{
    protected static function booted(): void
    {
        static::deleting(static function (): never {
            throw ElectronicInvoicingException::immutableLegalRecord('electronic_documents');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'provider' => ElectronicProviderType::class,
            'environment' => ElectronicEnvironment::class,
            'dispatch_mode' => BoletaDispatchMode::class,
            'status' => InvoiceElectronicStatus::class,
            'attempts' => 'integer',
            'last_attempt_at' => 'datetime',
            'next_retry_at' => 'datetime',
            'sunat_notes' => 'array',
            'sent_at' => 'datetime',
            'accepted_at' => 'datetime',
            'rejected_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /**
     * @return HasMany<ElectronicDocumentAttempt, $this>
     */
    public function attemptLogs(): HasMany
    {
        return $this->hasMany(ElectronicDocumentAttempt::class)->orderByDesc('id');
    }
}
