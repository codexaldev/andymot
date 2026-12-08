<?php

declare(strict_types=1);

namespace App\Services\ElectronicInvoicing;

use App\Enums\BoletaDispatchMode;
use App\Enums\DocumentSeriesType;
use App\Enums\InvoiceElectronicStatus;
use App\Jobs\SendElectronicDocumentJob;
use App\Models\ElectronicDocument;
use App\Models\ElectronicDocumentAttempt;
use App\Models\Invoice;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Billing\InvoicePdfService;
use App\Services\CompanySettingsService;
use App\Services\ElectronicInvoicing\Data\ConnectionTestResult;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Orchestrates decoupled asynchronous SUNAT/PSE electronic dispatch, retries, controlled resend,
 * legal XML/CDR/PDF archiving, and connection tests (R-CONT-01 / R-BR-03 / CA-09-02 / CA-09-04).
 */
final readonly class ElectronicDispatchService
{
    public function __construct(
        private ElectronicInvoicingSettingsService $settingsService,
        private ElectronicInvoicingManager $manager,
        private CompanySettingsService $companySettingsService,
        private TaxDocumentCalculator $taxCalculator,
        private ElectronicArchiveService $archiveService,
        private InvoicePdfService $pdfService,
        private AuditLogger $auditLogger,
    ) {}

    /**
     * Registers the 1:1 pending ElectronicDocument inside the invoice transaction and queues async dispatch afterCommit.
     */
    public function registerPendingAndQueue(Invoice $invoice): ElectronicDocument
    {
        $settings = $this->settingsService->getSetting();
        $company = $this->companySettingsService->getSetting();

        $dispatchMode = $invoice->document_type === DocumentSeriesType::Boleta
            ? $settings->boleta_dispatch_mode
            : BoletaDispatchMode::Individual;

        $document = ElectronicDocument::query()->create([
            'branch_id' => $invoice->branch_id,
            'invoice_id' => $invoice->id,
            'provider' => $settings->provider,
            'environment' => $settings->environment,
            'dispatch_mode' => $dispatchMode,
            'status' => InvoiceElectronicStatus::Pending,
            'attempts' => 0,
            'qr_payload' => $this->taxCalculator->buildSunatQrPayload($company, $invoice),
        ]);

        SendElectronicDocumentJob::dispatch($invoice->branch_id, $invoice->id, 'send')->afterCommit();

        return $document;
    }

    /**
     * Executes a single provider dispatch attempt for a branch-scoped electronic invoice (idempotent if already accepted/voided).
     */
    public function dispatchDocument(
        int $branchId,
        int $invoiceId,
        string $action = 'send',
        ?User $actor = null,
    ): ElectronicDocument {
        $invoice = Invoice::query()
            ->withoutBranchScope()
            ->with(['branch', 'items', 'relatedInvoice', 'electronicDocument'])
            ->where('branch_id', $branchId)
            ->whereKey($invoiceId)
            ->firstOrFail();

        $document = $invoice->electronicDocument;
        if (! $document instanceof ElectronicDocument) {
            $settings = $this->settingsService->getSetting();
            $document = ElectronicDocument::query()->create([
                'branch_id' => $branchId,
                'invoice_id' => $invoice->id,
                'provider' => $settings->provider,
                'environment' => $settings->environment,
                'dispatch_mode' => $invoice->document_type === DocumentSeriesType::Boleta
                    ? $settings->boleta_dispatch_mode
                    : BoletaDispatchMode::Individual,
                'status' => InvoiceElectronicStatus::Pending,
                'attempts' => 0,
            ]);
        }

        if (in_array($document->status, [InvoiceElectronicStatus::Accepted, InvoiceElectronicStatus::Voided], true)) {
            return $document;
        }

        $settings = $this->settingsService->getSetting();
        $company = $this->companySettingsService->getSetting();
        $startedAt = hrtime(true);

        try {
            $provider = $this->manager->resolve($settings);
            $result = $provider->sendDocument($invoice, $company, $settings);
        } catch (Throwable $exception) {
            $durationMs = intdiv((int) (hrtime(true) - $startedAt), 1_000_000);

            return $this->recordTransientException($branchId, $invoice, $document, $action, $exception->getMessage(), $durationMs, $actor);
        }

        $durationMs = intdiv((int) (hrtime(true) - $startedAt), 1_000_000);

        return DB::transaction(function () use (
            $branchId,
            $invoice,
            $document,
            $company,
            $settings,
            $result,
            $action,
            $durationMs,
            $actor,
        ): ElectronicDocument {
            $lockedDoc = ElectronicDocument::query()
                ->withoutBranchScope()
                ->where('branch_id', $branchId)
                ->whereKey($document->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedInvoice = Invoice::query()
                ->withoutBranchScope()
                ->where('branch_id', $branchId)
                ->whereKey($invoice->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (in_array($lockedDoc->status, [InvoiceElectronicStatus::Accepted, InvoiceElectronicStatus::Voided], true)) {
                return $lockedDoc;
            }

            $attemptNumber = $lockedDoc->attempts + 1;
            $now = now();

            $xmlPath = $lockedDoc->xml_path;
            if (is_string($result->xmlContent) && $result->xmlContent !== '') {
                $xmlPath = $this->archiveService->storeXml($lockedInvoice, $result->xmlContent);
            }

            $cdrPath = $lockedDoc->cdr_path;
            if (is_string($result->cdrContent) && $result->cdrContent !== '') {
                $cdrPath = $this->archiveService->storeCdr($lockedInvoice, $result->cdrContent);
            }

            $digestHash = $result->digestHash ?? $lockedDoc->digest_hash;
            $qrPayload = $this->taxCalculator->buildSunatQrPayload($company, $lockedInvoice, $digestHash);

            $lockedDoc->provider = $settings->provider;
            $lockedDoc->environment = $settings->environment;
            $lockedDoc->attempts = $attemptNumber;
            $lockedDoc->last_attempt_at = $now;
            $lockedDoc->sunat_ticket = $result->ticket ?? $lockedDoc->sunat_ticket;
            $lockedDoc->sunat_response_code = $result->responseCode;
            $lockedDoc->sunat_response_description = $result->responseDescription;
            $lockedDoc->sunat_notes = $result->notes !== [] ? $result->notes : null;
            $lockedDoc->digest_hash = $digestHash;
            $lockedDoc->qr_payload = $qrPayload;
            $lockedDoc->xml_path = $xmlPath;
            $lockedDoc->cdr_path = $cdrPath;
            $lockedDoc->sent_at = $lockedDoc->sent_at ?? $now;

            if ($result->isTransientFailure || $result->status === InvoiceElectronicStatus::Pending) {
                $lockedDoc->status = InvoiceElectronicStatus::Pending;
                $lockedDoc->next_retry_at = $now->addMinutes(min(60, 2 ** min($attemptNumber, 5)));
                $lockedInvoice->electronic_status = InvoiceElectronicStatus::Pending;
                $outcome = 'transient_retry';
            } elseif ($result->status === InvoiceElectronicStatus::Accepted) {
                $lockedDoc->status = InvoiceElectronicStatus::Accepted;
                $lockedDoc->accepted_at = $now;
                $lockedDoc->rejected_at = null;
                $lockedDoc->next_retry_at = null;
                $lockedInvoice->electronic_status = InvoiceElectronicStatus::Accepted;
                $outcome = 'accepted';
            } else {
                $lockedDoc->status = InvoiceElectronicStatus::Rejected;
                $lockedDoc->rejected_at = $now;
                $lockedDoc->next_retry_at = null;
                $lockedInvoice->electronic_status = InvoiceElectronicStatus::Rejected;
                $outcome = 'rejected';
            }

            $lockedDoc->save();
            $lockedInvoice->save();

            // Persist legal A4 & 80mm PDF copies on private disk when accepted (included in daily backups — R-CONT-01).
            if ($lockedDoc->status === InvoiceElectronicStatus::Accepted) {
                $lockedInvoice->setRelation('electronicDocument', $lockedDoc);
                $pdfA4Bytes = $this->pdfService->buildA4($lockedInvoice)->output();
                $pdf80Bytes = $this->pdfService->build80mm($lockedInvoice)->output();
                $lockedDoc->legal_pdf_a4_path = $this->archiveService->storeLegalPdf($lockedInvoice, 'a4', $pdfA4Bytes);
                $lockedDoc->legal_pdf_80mm_path = $this->archiveService->storeLegalPdf($lockedInvoice, '80mm', $pdf80Bytes);
                $lockedDoc->save();
            }

            ElectronicDocumentAttempt::query()->create([
                'branch_id' => $branchId,
                'electronic_document_id' => $lockedDoc->id,
                'attempt_number' => $attemptNumber,
                'action' => $action,
                'outcome' => $outcome,
                'http_status' => $result->httpStatus,
                'sunat_code' => $result->responseCode,
                'message' => $result->responseDescription,
                'duration_ms' => max(0, $durationMs),
            ]);

            $this->auditLogger->log(
                logName: 'electronic_invoicing',
                event: 'electronic_document_'.$outcome,
                description: sprintf(
                    'Comprobante %s (%s): estado electrónico %s (código %s).',
                    $lockedInvoice->full_number,
                    $action,
                    $lockedDoc->status->value,
                    $result->responseCode ?? '—',
                ),
                subject: $lockedInvoice,
                causer: $actor,
                properties: [
                    'full_number' => $lockedInvoice->full_number,
                    'provider' => $settings->provider->value,
                    'environment' => $settings->environment->value,
                    'status' => $lockedDoc->status->value,
                    'sunat_code' => $result->responseCode,
                    'attempt' => $attemptNumber,
                ],
                branchId: $branchId,
            );

            return $lockedDoc->refresh();
        });
    }

    /**
     * Controlled manual resend allowed only for pending or rejected electronic documents (CA-09-04).
     */
    public function resend(User $actor, Invoice $invoice): ElectronicDocument
    {
        if (! $invoice->document_type->isElectronicSunat()) {
            throw ValidationException::withMessages([
                'invoice' => 'Los documentos internos no se envían a SUNAT.',
            ]);
        }

        if (! in_array($invoice->electronic_status, [InvoiceElectronicStatus::Pending, InvoiceElectronicStatus::Rejected], true)) {
            throw ValidationException::withMessages([
                'invoice' => "El comprobante {$invoice->full_number} está en estado '{$invoice->electronic_status->value}' y no admite reenvío.",
            ]);
        }

        return $this->dispatchDocument($invoice->branch_id, $invoice->id, 'manual_resend', $actor);
    }

    public function testConnection(User $actor): ConnectionTestResult
    {
        $settings = $this->settingsService->getSetting();
        $company = $this->companySettingsService->getSetting();

        try {
            $provider = $this->manager->resolve($settings);
            $result = $provider->testConnection($company, $settings);
        } catch (Throwable $exception) {
            $result = new ConnectionTestResult(
                ok: false,
                provider: $settings->provider->value,
                environment: $settings->environment->value,
                message: $exception->getMessage(),
            );
        }

        $settings->last_connection_tested_at = now();
        $settings->last_connection_status = $result->ok ? 'ok' : 'failed';
        $settings->last_connection_message = $result->message;
        $settings->save();

        $this->auditLogger->log(
            logName: 'electronic_invoicing',
            event: 'electronic_connection_tested',
            description: sprintf(
                'Prueba de conexión de facturación electrónica (%s / %s): %s.',
                $result->provider,
                $result->environment,
                $result->ok ? 'EXITOSA' : 'FALLIDA',
            ),
            subject: $settings,
            causer: $actor,
            properties: [
                'provider' => $result->provider,
                'environment' => $result->environment,
                'ok' => $result->ok,
                'http_status' => $result->httpStatus,
                'message' => $result->message,
            ],
        );

        return $result;
    }

    private function recordTransientException(
        int $branchId,
        Invoice $invoice,
        ElectronicDocument $document,
        string $action,
        string $errorMessage,
        int $durationMs,
        ?User $actor,
    ): ElectronicDocument {
        return DB::transaction(function () use ($branchId, $invoice, $document, $action, $errorMessage, $durationMs, $actor): ElectronicDocument {
            $lockedDoc = ElectronicDocument::query()
                ->withoutBranchScope()
                ->where('branch_id', $branchId)
                ->whereKey($document->id)
                ->lockForUpdate()
                ->firstOrFail();

            $attemptNumber = $lockedDoc->attempts + 1;
            $now = now();

            $lockedDoc->status = InvoiceElectronicStatus::Pending;
            $lockedDoc->attempts = $attemptNumber;
            $lockedDoc->last_attempt_at = $now;
            $lockedDoc->next_retry_at = $now->addMinutes(5);
            $lockedDoc->sunat_response_code = 'PROVIDER_EXCEPTION';
            $lockedDoc->sunat_response_description = $errorMessage;
            $lockedDoc->save();

            ElectronicDocumentAttempt::query()->create([
                'branch_id' => $branchId,
                'electronic_document_id' => $lockedDoc->id,
                'attempt_number' => $attemptNumber,
                'action' => $action,
                'outcome' => 'transient_retry',
                'http_status' => null,
                'sunat_code' => 'PROVIDER_EXCEPTION',
                'message' => $errorMessage,
                'duration_ms' => max(0, $durationMs),
            ]);

            $this->auditLogger->log(
                logName: 'electronic_invoicing',
                event: 'electronic_document_transient_retry',
                description: "Error temporal al enviar {$invoice->full_number}; encolado para reintento automático.",
                subject: $invoice,
                causer: $actor,
                properties: [
                    'full_number' => $invoice->full_number,
                    'attempt' => $attemptNumber,
                    'error' => $errorMessage,
                ],
                branchId: $branchId,
            );

            return $lockedDoc->refresh();
        });
    }
}
