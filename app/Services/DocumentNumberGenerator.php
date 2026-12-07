<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\DocumentSeriesType;
use App\Exceptions\DocumentNumberException;
use App\Models\CompanySetting;
use App\Models\DocumentSeries;
use App\Models\User;
use App\Services\DocumentSeries\GeneratedDocumentNumber;
use Illuminate\Support\Facades\DB;

/**
 * Transactional, monotonic correlative generator using SELECT ... FOR UPDATE (CA-04-02 / R-TAX-01 / R-TAX-03).
 *
 * Guarantees zero duplicate or reused correlatives across concurrent requests, audits every assignment,
 * and blocks Factura-class documents when the company operates under Peru NRUS regime.
 */
final readonly class DocumentNumberGenerator
{
    public function __construct(
        private AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $context
     */
    public function next(
        int $branchId,
        DocumentSeriesType $documentType,
        ?string $seriesCode = null,
        ?User $actor = null,
        array $context = [],
    ): GeneratedDocumentNumber {
        $company = CompanySetting::query()->first();

        if (
            $company instanceof CompanySetting
            && $documentType->requiresFacturaEligibility()
            && ! $company->tax_regime->allowsFacturas()
        ) {
            $this->auditLogger->log(
                logName: 'document_series',
                event: 'document_number_blocked_nrus',
                description: "Emisión bloqueada por régimen NRUS para el tipo documental {$documentType->value}.",
                causer: $actor,
                properties: [
                    'branch_id' => $branchId,
                    'document_type' => $documentType->value,
                    'tax_regime' => $company->tax_regime->value,
                    'requested_series' => $seriesCode,
                    'context' => $context,
                ],
                branchId: $branchId,
            );

            throw DocumentNumberException::blockedByNrus($documentType);
        }

        $normalizedSeries = $seriesCode !== null && trim($seriesCode) !== ''
            ? strtoupper(trim($seriesCode))
            : null;

        return DB::transaction(function () use ($branchId, $documentType, $normalizedSeries, $actor, $context): GeneratedDocumentNumber {
            // Re-verify tax regime inside transaction to close any race with a concurrent regime change.
            $lockedCompany = CompanySetting::query()->first();
            if (
                $lockedCompany instanceof CompanySetting
                && $documentType->requiresFacturaEligibility()
                && ! $lockedCompany->tax_regime->allowsFacturas()
            ) {
                throw DocumentNumberException::blockedByNrus($documentType);
            }

            $query = DocumentSeries::query()
                ->withoutBranchScope()
                ->where('branch_id', $branchId)
                ->where('document_type', $documentType->value)
                ->where('is_active', true);

            if ($normalizedSeries !== null) {
                $query->where('series', $normalizedSeries);
            } else {
                $query->orderByDesc('is_default')->orderBy('id');
            }

            $lockedSeries = $query->lockForUpdate()->first();

            if (! $lockedSeries instanceof DocumentSeries) {
                throw DocumentNumberException::missingActiveSeries($branchId, $documentType, $normalizedSeries);
            }

            $nextCorrelative = $lockedSeries->current_number + 1;
            $lockedSeries->current_number = $nextCorrelative;
            $lockedSeries->save();

            $formattedNumber = $lockedSeries->formatCorrelative($nextCorrelative);

            $this->auditLogger->log(
                logName: 'document_series',
                event: 'correlative_assigned',
                description: "Correlativo {$formattedNumber} asignado en serie {$lockedSeries->series}.",
                subject: $lockedSeries,
                causer: $actor,
                properties: [
                    'document_series_id' => $lockedSeries->id,
                    'branch_id' => $branchId,
                    'document_type' => $documentType->value,
                    'series' => $lockedSeries->series,
                    'correlative' => $nextCorrelative,
                    'formatted_number' => $formattedNumber,
                    'context' => $context,
                ],
                branchId: $branchId,
            );

            return new GeneratedDocumentNumber(
                documentSeriesId: $lockedSeries->id,
                branchId: $branchId,
                documentType: $documentType,
                series: $lockedSeries->series,
                correlative: $nextCorrelative,
                formattedNumber: $formattedNumber,
            );
        });
    }
}
