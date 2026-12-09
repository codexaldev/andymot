<?php

declare(strict_types=1);

namespace App\Services\ElectronicInvoicing;

use App\Enums\DocumentSeriesType;
use App\Enums\ElectronicVoidType;
use App\Enums\InvoiceElectronicStatus;
use App\Enums\InvoiceStatus;
use App\Exceptions\ElectronicInvoicingException;
use App\Jobs\SendElectronicVoidJob;
use App\Models\ElectronicDocument;
use App\Models\ElectronicVoidRequest;
use App\Models\Invoice;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\CompanySettingsService;
use App\Services\Workshop\MechanicCommissionService;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Differentiated SUNAT electronic void workflow:
 * - Facturas (and FC/FD notes): Comunicación de Baja (`RA-YYYYMMDD-NNNNN`).
 * - Boletas (and BC/BD notes): Resumen Diario de Bajas (`RC-YYYYMMDD-NNNNN`).
 * Enforces configurable `void_deadline_days` and requires Credit Note once expired (CA-09-04).
 */
final readonly class ElectronicVoidService
{
    public function __construct(
        private ElectronicInvoicingSettingsService $settingsService,
        private ElectronicInvoicingManager $manager,
        private CompanySettingsService $companySettingsService,
        private ElectronicArchiveService $archiveService,
        private MechanicCommissionService $mechanicCommissionService,
        private AuditLogger $auditLogger,
    ) {}

    public function requestVoid(
        User $actor,
        Invoice $invoice,
        string $reason,
        int $branchId,
    ): ElectronicVoidRequest {
        if ($invoice->branch_id !== $branchId) {
            throw new AuthorizationException('No puedes solicitar la baja de comprobantes de otra sucursal.');
        }

        if (! $invoice->document_type->isElectronicSunat()) {
            throw ValidationException::withMessages([
                'invoice' => 'Los comprobantes internos no admiten Comunicación de Baja ni Resumen Diario SUNAT.',
            ]);
        }

        if ($invoice->status !== InvoiceStatus::Issued || $invoice->electronic_status !== InvoiceElectronicStatus::Accepted) {
            throw ValidationException::withMessages([
                'invoice' => "Solo se pueden dar de baja comprobantes electrónicos aceptados por SUNAT (estado actual: {$invoice->electronic_status->value}).",
            ]);
        }

        $cleanReason = trim($reason);
        if (mb_strlen($cleanReason) < 5) {
            throw ValidationException::withMessages([
                'reason' => 'Debes ingresar el motivo de baja (mínimo 5 caracteres).',
            ]);
        }

        $settings = $this->settingsService->getSetting();
        $timezone = (string) config('app.timezone', 'America/Lima');
        $issuedDate = CarbonImmutable::parse($invoice->issued_at)->timezone($timezone)->startOfDay();
        $today = CarbonImmutable::now($timezone)->startOfDay();
        $elapsedDays = (int) $issuedDate->diffInDays($today, false);

        if ($elapsedDays > $settings->void_deadline_days) {
            throw ValidationException::withMessages([
                'invoice' => ElectronicInvoicingException::voidDeadlineExceeded(
                    $settings->void_deadline_days,
                    $invoice->full_number,
                )->getMessage(),
            ]);
        }

        $voidType = $invoice->document_type->requiresFacturaEligibility()
            ? ElectronicVoidType::CommunicationVoidFactura
            : ElectronicVoidType::DailySummaryVoidBoleta;

        return DB::transaction(function () use ($actor, $invoice, $branchId, $cleanReason, $voidType): ElectronicVoidRequest {
            $lockedInvoice = Invoice::query()
                ->withoutBranchScope()
                ->whereKey($invoice->id)
                ->lockForUpdate()
                ->firstOrFail();

            $hasActiveCreditNotes = Invoice::query()
                ->withoutBranchScope()
                ->where('related_invoice_id', $lockedInvoice->id)
                ->whereIn('document_type', [
                    DocumentSeriesType::CreditNoteFactura->value,
                    DocumentSeriesType::CreditNoteBoleta->value,
                ])
                ->where('status', '!=', InvoiceStatus::Cancelled->value)
                ->exists();

            if ($hasActiveCreditNotes) {
                throw ValidationException::withMessages([
                    'invoice' => "El comprobante {$lockedInvoice->full_number} ya tiene Notas de Crédito vinculadas y no puede darse de baja directa.",
                ]);
            }

            $existingPendingOrAccepted = ElectronicVoidRequest::query()
                ->withoutBranchScope()
                ->where('invoice_id', $lockedInvoice->id)
                ->whereIn('status', ['pending', 'accepted'])
                ->exists();

            if ($existingPendingOrAccepted) {
                throw ValidationException::withMessages([
                    'invoice' => "Ya existe una solicitud de baja vigente o aceptada para {$lockedInvoice->full_number}.",
                ]);
            }

            $batchCode = sprintf(
                '%s-%s-%s',
                $voidType->batchPrefix(),
                now((string) config('app.timezone', 'America/Lima'))->format('Ymd'),
                strtoupper(substr(Str::ulid()->toBase32(), -5)),
            );

            $voidRequest = ElectronicVoidRequest::query()->create([
                'branch_id' => $branchId,
                'invoice_id' => $lockedInvoice->id,
                'void_type' => $voidType,
                'batch_code' => $batchCode,
                'reason' => $cleanReason,
                'status' => 'pending',
                'requested_by' => $actor->id,
                'requested_at' => now(),
            ]);

            SendElectronicVoidJob::dispatch($branchId, $voidRequest->id)->afterCommit();

            $this->auditLogger->log(
                logName: 'electronic_invoicing',
                event: 'electronic_void_requested',
                description: sprintf(
                    'Solicitud de %s (%s) registrada para %s.',
                    $voidType === ElectronicVoidType::CommunicationVoidFactura ? 'Comunicación de Baja' : 'Resumen Diario de Baja',
                    $batchCode,
                    $lockedInvoice->full_number,
                ),
                subject: $lockedInvoice,
                causer: $actor,
                properties: [
                    'full_number' => $lockedInvoice->full_number,
                    'void_type' => $voidType->value,
                    'batch_code' => $batchCode,
                    'reason' => $cleanReason,
                ],
                branchId: $branchId,
            );

            return $voidRequest;
        });
    }

    public function processVoid(int $branchId, int $voidRequestId): ElectronicVoidRequest
    {
        $voidRequest = ElectronicVoidRequest::query()
            ->withoutBranchScope()
            ->with(['invoice.electronicDocument'])
            ->where('branch_id', $branchId)
            ->whereKey($voidRequestId)
            ->firstOrFail();

        if ($voidRequest->status === 'accepted') {
            return $voidRequest;
        }

        $settings = $this->settingsService->getSetting();
        $company = $this->companySettingsService->getSetting();
        $invoice = $voidRequest->invoice;

        try {
            $provider = $this->manager->resolve($settings);
            $result = $voidRequest->void_type === ElectronicVoidType::CommunicationVoidFactura
                ? $provider->sendVoidCommunication($voidRequest, $invoice, $company, $settings)
                : $provider->sendDailySummaryVoid($voidRequest, $invoice, $company, $settings);
        } catch (Throwable $exception) {
            $voidRequest->sunat_response_code = 'PROVIDER_EXCEPTION';
            $voidRequest->sunat_response_description = $exception->getMessage();
            $voidRequest->save();

            return $voidRequest;
        }

        return DB::transaction(function () use ($branchId, $voidRequest, $invoice, $result): ElectronicVoidRequest {
            $lockedVoid = ElectronicVoidRequest::query()
                ->withoutBranchScope()
                ->where('branch_id', $branchId)
                ->whereKey($voidRequest->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedInvoice = Invoice::query()
                ->withoutBranchScope()
                ->where('branch_id', $branchId)
                ->whereKey($invoice->id)
                ->lockForUpdate()
                ->firstOrFail();

            $now = now();

            if (is_string($result->xmlContent) && $result->xmlContent !== '') {
                $lockedVoid->xml_path = $this->archiveService->storeVoidArtifact($lockedVoid, 'xml', $result->xmlContent);
            }

            if (is_string($result->cdrContent) && $result->cdrContent !== '') {
                $lockedVoid->cdr_path = $this->archiveService->storeVoidArtifact($lockedVoid, 'cdr', $result->cdrContent);
            }

            $lockedVoid->sunat_ticket = $result->ticket ?? $lockedVoid->sunat_ticket;
            $lockedVoid->sunat_response_code = $result->responseCode;
            $lockedVoid->sunat_response_description = $result->responseDescription;

            if ($result->isTransientFailure || $result->status === InvoiceElectronicStatus::Pending) {
                $lockedVoid->status = 'pending';
                $lockedVoid->save();

                return $lockedVoid;
            }

            if ($result->status === InvoiceElectronicStatus::Voided || $result->status === InvoiceElectronicStatus::Accepted) {
                $lockedVoid->status = 'accepted';
                $lockedVoid->resolved_at = $now;
                $lockedVoid->save();

                $lockedInvoice->electronic_status = InvoiceElectronicStatus::Voided;
                $lockedInvoice->status = InvoiceStatus::Cancelled;
                $lockedInvoice->cancelled_at = $now;
                $lockedInvoice->cancellation_reason = "Baja SUNAT ({$lockedVoid->batch_code}): {$lockedVoid->reason}";
                $lockedInvoice->save();

                $doc = ElectronicDocument::query()
                    ->withoutBranchScope()
                    ->where('invoice_id', $lockedInvoice->id)
                    ->first();

                if ($doc instanceof ElectronicDocument) {
                    $doc->status = InvoiceElectronicStatus::Voided;
                    $doc->voided_at = $now;
                    $doc->save();
                }

                $voidActor = User::query()->find($lockedVoid->requested_by) ?? User::query()->find($lockedInvoice->issued_by);
                if ($voidActor instanceof User) {
                    $this->mechanicCommissionService->syncForInvoice(
                        $lockedInvoice,
                        $voidActor,
                        "Reversa por Baja SUNAT {$lockedVoid->batch_code}: {$lockedVoid->reason}",
                    );
                }

                $this->auditLogger->log(
                    logName: 'electronic_invoicing',
                    event: 'electronic_invoice_voided',
                    description: "Comprobante {$lockedInvoice->full_number} dado de baja en SUNAT ({$lockedVoid->batch_code}).",
                    subject: $lockedInvoice,
                    properties: [
                        'full_number' => $lockedInvoice->full_number,
                        'void_type' => $lockedVoid->void_type->value,
                        'batch_code' => $lockedVoid->batch_code,
                        'sunat_ticket' => $lockedVoid->sunat_ticket,
                    ],
                    branchId: $branchId,
                );
            } else {
                $lockedVoid->status = 'rejected';
                $lockedVoid->resolved_at = $now;
                $lockedVoid->save();
            }

            return $lockedVoid->refresh();
        });
    }
}
