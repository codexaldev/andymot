<?php

declare(strict_types=1);

namespace App\Services\ElectronicInvoicing;

use App\Enums\CurrencyCode;
use App\Enums\DocumentSeriesType;
use App\Enums\InvoiceElectronicStatus;
use App\Enums\InvoicePaymentStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentCondition;
use App\Enums\ServiceOrderItemType;
use App\Enums\SunatCreditNoteReason;
use App\Enums\SunatDebitNoteReason;
use App\Enums\SunatUnitCode;
use App\Enums\TaxAffectation;
use App\Exceptions\InventoryException;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Product;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Billing\InvoiceBalanceService;
use App\Services\Billing\PaymentService;
use App\Services\CompanySettingsService;
use App\Services\DocumentNumberGenerator;
use App\Services\InventoryService;
use App\Services\Workshop\MechanicCommissionService;
use App\Support\Branch\BranchContext;
use App\Support\Math\DecimalCalculator;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Issues SUNAT Electronic Credit Notes (FC01/BC01) and Debit Notes (FD01/BD01)
 * integrated with Kardex customerReturnIn, derived AR balances, refunds, and async dispatch (CA-09-04).
 */
final readonly class ElectronicNoteService
{
    public function __construct(
        private BranchContext $branchContext,
        private CompanySettingsService $companySettingsService,
        private DocumentNumberGenerator $documentNumberGenerator,
        private TaxDocumentCalculator $taxCalculator,
        private InventoryService $inventoryService,
        private InvoiceBalanceService $balanceService,
        private PaymentService $paymentService,
        private ElectronicDispatchService $dispatchService,
        private MechanicCommissionService $mechanicCommissionService,
        private DecimalCalculator $calculator,
        private AuditLogger $auditLogger,
    ) {}

    /**
     * Issues an Electronic Credit Note (`FC01` for Factura, `BC01` for Boleta) linked to an accepted electronic invoice.
     *
     * @param  array<string, mixed>  $data
     */
    public function issueCreditNote(
        User $actor,
        Invoice $originInvoice,
        array $data,
        ?int $explicitBranchId = null,
    ): Invoice {
        $branchId = $explicitBranchId ?? ($this->branchContext->isGlobal()
            ? $originInvoice->branch_id
            : $this->branchContext->requireBranchId());

        if ($originInvoice->branch_id !== $branchId) {
            throw new AuthorizationException('No puedes emitir notas de crédito sobre comprobantes de otra sucursal.');
        }

        if (! in_array($originInvoice->document_type, [DocumentSeriesType::Factura, DocumentSeriesType::Boleta], true)) {
            throw ValidationException::withMessages([
                'invoice' => 'Las Notas de Crédito electrónicas solo aplican sobre Facturas o Boletas electrónicas.',
            ]);
        }

        if ($originInvoice->status !== InvoiceStatus::Issued || $originInvoice->electronic_status !== InvoiceElectronicStatus::Accepted) {
            throw ValidationException::withMessages([
                'invoice' => 'El comprobante origen debe estar emitido y aceptado por SUNAT para emitir una Nota de Crédito.',
            ]);
        }

        $reasonCode = SunatCreditNoteReason::from((string) ($data['reason_code'] ?? ''));
        $reasonDescription = trim((string) ($data['reason_description'] ?? ''));
        if (mb_strlen($reasonDescription) < 5) {
            throw ValidationException::withMessages([
                'reason_description' => 'Debes detallar el motivo de la Nota de Crédito (mínimo 5 caracteres).',
            ]);
        }

        $idempotencyKey = isset($data['idempotency_key']) && is_string($data['idempotency_key']) && trim($data['idempotency_key']) !== ''
            ? trim($data['idempotency_key'])
            : null;

        $noteType = $originInvoice->document_type === DocumentSeriesType::Factura
            ? DocumentSeriesType::CreditNoteFactura
            : DocumentSeriesType::CreditNoteBoleta;

        $company = $this->companySettingsService->getSetting();
        if ($noteType->requiresFacturaEligibility() && ! $company->tax_regime->allowsFacturas()) {
            throw ValidationException::withMessages([
                'document_type' => 'El régimen NRUS no permite emitir Notas de Crédito de Factura.',
            ]);
        }

        return DB::transaction(function () use (
            $actor,
            $originInvoice,
            $branchId,
            $reasonCode,
            $reasonDescription,
            $idempotencyKey,
            $noteType,
            $data,
        ): Invoice {
            if ($idempotencyKey !== null) {
                $existing = Invoice::query()
                    ->withoutBranchScope()
                    ->where('branch_id', $branchId)
                    ->where('idempotency_key', $idempotencyKey)
                    ->lockForUpdate()
                    ->first();

                if ($existing instanceof Invoice) {
                    return $existing->load(['items', 'electronicDocument', 'relatedInvoice']);
                }
            }

            $lockedOrigin = Invoice::query()
                ->withoutBranchScope()
                ->with(['items.product'])
                ->whereKey($originInvoice->id)
                ->lockForUpdate()
                ->firstOrFail();

            $existingCreditedTotal = Invoice::query()
                ->withoutBranchScope()
                ->where('related_invoice_id', $lockedOrigin->id)
                ->whereIn('document_type', [
                    DocumentSeriesType::CreditNoteFactura->value,
                    DocumentSeriesType::CreditNoteBoleta->value,
                ])
                ->where('status', '!=', InvoiceStatus::Cancelled->value)
                ->pluck('total');

            $alreadyCredited = $this->calculator->sum($existingCreditedTotal->all(), DecimalCalculator::SCALE_TOTAL);
            $maxCreditable = $this->calculator->subtract($lockedOrigin->total, $alreadyCredited, DecimalCalculator::SCALE_TOTAL);

            if (! $this->calculator->isPositive($maxCreditable)) {
                throw ValidationException::withMessages([
                    'invoice' => "El comprobante {$lockedOrigin->full_number} ya fue acreditado al 100% por Notas de Crédito previas.",
                ]);
            }

            $discriminatesIgv = $lockedOrigin->tax_regime_snapshot->discriminatesIgv();
            $igvRate = $lockedOrigin->tax_rate_percent;
            $now = now();

            $rawItems = is_array($data['items'] ?? null) ? array_values($data['items']) : [];
            $originItemsById = $lockedOrigin->items->keyBy('id');

            // If no explicit items passed and reason is full annulment/return, clone all origin items.
            if ($rawItems === [] && in_array($reasonCode, [SunatCreditNoteReason::OperationAnnulment, SunatCreditNoteReason::RucErrorAnnulment, SunatCreditNoteReason::FullReturn], true)) {
                foreach ($lockedOrigin->items as $item) {
                    $rawItems[] = [
                        'invoice_item_id' => $item->id,
                        'quantity' => $item->quantity,
                    ];
                }
            }

            if ($rawItems === []) {
                throw ValidationException::withMessages([
                    'items' => 'Debes seleccionar al menos un ítem o monto para la Nota de Crédito.',
                ]);
            }

            $generated = $this->documentNumberGenerator->next(
                branchId: $branchId,
                documentType: $noteType,
                actor: $actor,
                context: [
                    'related_invoice_id' => $lockedOrigin->id,
                    'reason_code' => $reasonCode->value,
                ],
            );

            $noteItems = [];
            $taxableParts = [];
            $exemptParts = [];
            $unaffectedParts = [];
            $subtotalParts = [];
            $taxParts = [];
            $totalParts = [];

            foreach ($rawItems as $idx => $rawLine) {
                if (! is_array($rawLine)) {
                    continue;
                }

                $originItemId = isset($rawLine['invoice_item_id']) && is_numeric($rawLine['invoice_item_id'])
                    ? (int) $rawLine['invoice_item_id']
                    : 0;
                $originItem = $originItemsById->get($originItemId);

                if (! $originItem instanceof InvoiceItem) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.invoice_item_id" => 'El ítem indicado no pertenece al comprobante origen.',
                    ]);
                }

                $qty = $this->calculator->roundUnit((string) ($rawLine['quantity'] ?? '0'));
                if (! $this->calculator->isPositive($qty) || $this->calculator->isGreaterThan($qty, $originItem->quantity)) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.quantity" => "La cantidad debe ser mayor a cero y no superar {$originItem->quantity}.",
                    ]);
                }

                $lineGross = $this->calculator->compare($qty, $originItem->quantity) === 0
                    ? $originItem->line_total
                    : $this->calculator->multiply($qty, $originItem->unit_price, DecimalCalculator::SCALE_TOTAL);

                $breakdown = $this->taxCalculator->calculateLineBreakdown(
                    effectiveUnitPrice: $originItem->unit_price,
                    lineTotal: $lineGross,
                    taxAffectation: $originItem->tax_affectation,
                    discriminatesIgv: $discriminatesIgv,
                    igvRatePercent: $igvRate,
                );

                if ($discriminatesIgv && $originItem->tax_affectation === TaxAffectation::Taxed) {
                    $taxableParts[] = $breakdown['line_subtotal'];
                } elseif ($originItem->tax_affectation === TaxAffectation::Exempt) {
                    $exemptParts[] = $breakdown['line_subtotal'];
                } else {
                    $unaffectedParts[] = $breakdown['line_subtotal'];
                }

                $subtotalParts[] = $breakdown['line_subtotal'];
                $taxParts[] = $breakdown['line_tax'];
                $totalParts[] = $breakdown['line_total'];

                // Re-enter part_stock into Kardex at original cost_price_snapshot for annulment/return reasons (R-INV-04 #3).
                if ($reasonCode->restoresInventory() && $originItem->item_type === ServiceOrderItemType::PartStock && $originItem->product_id !== null) {
                    $snapshotCost = $originItem->cost_price_snapshot
                        ?? ($originItem->product instanceof Product ? $originItem->product->cost_price : '0.0000');

                    try {
                        $this->inventoryService->customerReturnIn(
                            branchId: $branchId,
                            productId: $originItem->product_id,
                            quantity: $qty,
                            originalCostSnapshot: $snapshotCost,
                            actor: $actor,
                            referenceType: 'credit_note',
                            referenceId: $lockedOrigin->id,
                            movementDate: $now,
                            documentDate: $now,
                            notes: "Reingreso por Nota de Crédito {$generated->formattedNumber} sobre {$lockedOrigin->full_number}.",
                        );
                    } catch (InventoryException $exception) {
                        throw ValidationException::withMessages([
                            "items.{$idx}.quantity" => $exception->getMessage(),
                        ]);
                    }
                }

                $noteItems[] = [
                    'branch_id' => $branchId,
                    'service_order_item_id' => $originItem->service_order_item_id,
                    'item_type' => $originItem->item_type,
                    'product_id' => $originItem->product_id,
                    'service_id' => $originItem->service_id,
                    'employee_id' => $originItem->employee_id,
                    'code' => $originItem->code,
                    'description' => $originItem->description,
                    'sunat_unit_code' => $originItem->sunat_unit_code,
                    'tax_affectation' => $originItem->tax_affectation,
                    'quantity' => $qty,
                    'unit_price' => $originItem->unit_price,
                    'unit_base' => $breakdown['unit_base'],
                    'discount_percent' => '0.0000',
                    'discount_amount' => '0.00',
                    'line_subtotal' => $breakdown['line_subtotal'],
                    'line_tax' => $breakdown['line_tax'],
                    'line_total' => $breakdown['line_total'],
                    'cost_price_snapshot' => $originItem->cost_price_snapshot,
                    'internal_cost' => '0.0000',
                    'is_warranty_covered' => false,
                    'sort_order' => $idx + 1,
                ];
            }

            $total = $this->calculator->sum($totalParts, DecimalCalculator::SCALE_TOTAL);
            if ($this->calculator->isGreaterThan($total, $maxCreditable)) {
                throw ValidationException::withMessages([
                    'items' => "El importe de la Nota de Crédito (S/ {$total}) supera el saldo acreditable (S/ {$maxCreditable}) de {$lockedOrigin->full_number}.",
                ]);
            }

            $balanceBefore = $this->balanceService->summarizeInvoice($lockedOrigin)['balance_due'];
            $refundAmount = $this->calculator->isGreaterThan($total, $balanceBefore)
                ? $this->calculator->subtract($total, $balanceBefore, DecimalCalculator::SCALE_TOTAL)
                : '0.00';

            $creditNote = Invoice::query()->create([
                'branch_id' => $branchId,
                'service_order_id' => null,
                'related_invoice_id' => $lockedOrigin->id,
                'sunat_note_reason_code' => $reasonCode->value,
                'sunat_note_reason_description' => $reasonDescription,
                'origin' => $lockedOrigin->origin,
                'document_series_id' => $generated->documentSeriesId,
                'document_type' => $noteType,
                'series' => $generated->series,
                'correlative' => $generated->correlative,
                'full_number' => $generated->formattedNumber,
                'idempotency_key' => $idempotencyKey,
                'client_id' => $lockedOrigin->client_id,
                'client_document_type' => $lockedOrigin->client_document_type,
                'client_document_number' => $lockedOrigin->client_document_number,
                'client_name' => $lockedOrigin->client_name,
                'client_address' => $lockedOrigin->client_address,
                'status' => InvoiceStatus::Issued,
                'payment_status' => InvoicePaymentStatus::Paid,
                'electronic_status' => InvoiceElectronicStatus::Pending,
                'payment_condition' => PaymentCondition::Cash,
                'payment_term_id' => null,
                'due_date' => null,
                'tax_regime_snapshot' => $lockedOrigin->tax_regime_snapshot,
                'currency_code' => $lockedOrigin->currency_code,
                'exchange_rate' => $lockedOrigin->exchange_rate,
                'tax_rate_percent' => $igvRate,
                'taxable_amount' => $this->calculator->sum($taxableParts, DecimalCalculator::SCALE_TOTAL),
                'exempt_amount' => $this->calculator->sum($exemptParts, DecimalCalculator::SCALE_TOTAL),
                'unaffected_amount' => $this->calculator->sum($unaffectedParts, DecimalCalculator::SCALE_TOTAL),
                'discount_total' => '0.00',
                'subtotal' => $this->calculator->sum($subtotalParts, DecimalCalculator::SCALE_TOTAL),
                'tax_amount' => $this->calculator->sum($taxParts, DecimalCalculator::SCALE_TOTAL),
                'total' => $total,
                'internal_cost_total' => '0.00',
                'paid_amount' => '0.00',
                'balance_due' => '0.00',
                'issued_by' => $actor->id,
                'issued_at' => $now,
                'notes' => "Nota de Crédito ({$reasonCode->label()}) sobre {$lockedOrigin->full_number}: {$reasonDescription}",
            ]);

            foreach ($noteItems as $itemPayload) {
                InvoiceItem::query()->create([
                    ...$itemPayload,
                    'invoice_id' => $creditNote->id,
                ]);
            }

            if ($this->calculator->isPositive($refundAmount) && (bool) ($data['issue_refund'] ?? false) && $lockedOrigin->client_id !== null) {
                $this->paymentService->recordCustomerRefund(
                    actor: $actor,
                    branchId: $branchId,
                    clientId: $lockedOrigin->client_id,
                    refundAmountPen: $refundAmount,
                    methodInput: [
                        'payment_method' => $data['refund_method'] ?? 'cash',
                        'bank_id' => $data['refund_bank_id'] ?? null,
                        'yape_account_id' => $data['refund_yape_account_id'] ?? null,
                        'reference_number' => $data['refund_reference_number'] ?? null,
                    ],
                    notes: "Reembolso asociado a Nota de Crédito {$creditNote->full_number}.",
                );
            }

            $this->dispatchService->registerPendingAndQueue($creditNote);

            // Re-evaluate mechanic commissions inserting immutable negative reversal if labor was credited (CA-10-03).
            $this->mechanicCommissionService->syncForInvoice(
                $lockedOrigin,
                $actor,
                "Reversa por Nota de Crédito {$creditNote->full_number}: {$reasonDescription}",
            );

            $this->auditLogger->log(
                logName: 'electronic_invoicing',
                event: 'electronic_credit_note_issued',
                description: "Nota de Crédito {$creditNote->full_number} emitida por S/ {$creditNote->total} sobre {$lockedOrigin->full_number}.",
                subject: $creditNote,
                causer: $actor,
                properties: [
                    'full_number' => $creditNote->full_number,
                    'related_invoice_id' => $lockedOrigin->id,
                    'related_full_number' => $lockedOrigin->full_number,
                    'reason_code' => $reasonCode->value,
                    'total' => $creditNote->total,
                ],
                branchId: $branchId,
            );

            return $creditNote->load(['items', 'electronicDocument', 'relatedInvoice']);
        });
    }

    /**
     * Issues an Electronic Debit Note (`FD01` for Factura, `BD01` for Boleta) linked to an accepted electronic invoice.
     *
     * @param  array<string, mixed>  $data
     */
    public function issueDebitNote(
        User $actor,
        Invoice $originInvoice,
        array $data,
        ?int $explicitBranchId = null,
    ): Invoice {
        $branchId = $explicitBranchId ?? ($this->branchContext->isGlobal()
            ? $originInvoice->branch_id
            : $this->branchContext->requireBranchId());

        if ($originInvoice->branch_id !== $branchId) {
            throw new AuthorizationException('No puedes emitir notas de débito sobre comprobantes de otra sucursal.');
        }

        if (! in_array($originInvoice->document_type, [DocumentSeriesType::Factura, DocumentSeriesType::Boleta], true)) {
            throw ValidationException::withMessages([
                'invoice' => 'Las Notas de Débito electrónicas solo aplican sobre Facturas o Boletas electrónicas.',
            ]);
        }

        if ($originInvoice->status !== InvoiceStatus::Issued || $originInvoice->electronic_status !== InvoiceElectronicStatus::Accepted) {
            throw ValidationException::withMessages([
                'invoice' => 'El comprobante origen debe estar emitido y aceptado por SUNAT para emitir una Nota de Débito.',
            ]);
        }

        $reasonCode = SunatDebitNoteReason::from((string) ($data['reason_code'] ?? ''));
        $reasonDescription = trim((string) ($data['reason_description'] ?? ''));
        if (mb_strlen($reasonDescription) < 5) {
            throw ValidationException::withMessages([
                'reason_description' => 'Debes detallar el motivo de la Nota de Débito (mínimo 5 caracteres).',
            ]);
        }

        $amount = $this->calculator->roundTotal((string) ($data['amount'] ?? '0'));
        if (! $this->calculator->isPositive($amount)) {
            throw ValidationException::withMessages([
                'amount' => 'El monto de la Nota de Débito debe ser mayor a cero.',
            ]);
        }

        $idempotencyKey = isset($data['idempotency_key']) && is_string($data['idempotency_key']) && trim($data['idempotency_key']) !== ''
            ? trim($data['idempotency_key'])
            : null;

        $noteType = $originInvoice->document_type === DocumentSeriesType::Factura
            ? DocumentSeriesType::DebitNoteFactura
            : DocumentSeriesType::DebitNoteBoleta;

        $company = $this->companySettingsService->getSetting();
        if ($noteType->requiresFacturaEligibility() && ! $company->tax_regime->allowsFacturas()) {
            throw ValidationException::withMessages([
                'document_type' => 'El régimen NRUS no permite emitir Notas de Débito de Factura.',
            ]);
        }

        return DB::transaction(function () use (
            $actor,
            $originInvoice,
            $branchId,
            $reasonCode,
            $reasonDescription,
            $amount,
            $idempotencyKey,
            $noteType,
            $data,
        ): Invoice {
            if ($idempotencyKey !== null) {
                $existing = Invoice::query()
                    ->withoutBranchScope()
                    ->where('branch_id', $branchId)
                    ->where('idempotency_key', $idempotencyKey)
                    ->lockForUpdate()
                    ->first();

                if ($existing instanceof Invoice) {
                    return $existing->load(['items', 'electronicDocument', 'relatedInvoice']);
                }
            }

            $lockedOrigin = Invoice::query()
                ->withoutBranchScope()
                ->whereKey($originInvoice->id)
                ->lockForUpdate()
                ->firstOrFail();

            $generated = $this->documentNumberGenerator->next(
                branchId: $branchId,
                documentType: $noteType,
                actor: $actor,
                context: [
                    'related_invoice_id' => $lockedOrigin->id,
                    'reason_code' => $reasonCode->value,
                ],
            );

            $discriminatesIgv = $lockedOrigin->tax_regime_snapshot->discriminatesIgv();
            $igvRate = $lockedOrigin->tax_rate_percent;
            $affectation = TaxAffectation::tryFrom((string) ($data['tax_affectation'] ?? TaxAffectation::Taxed->value)) ?? TaxAffectation::Taxed;

            $breakdown = $this->taxCalculator->calculateLineBreakdown(
                effectiveUnitPrice: $this->calculator->roundUnit($amount),
                lineTotal: $amount,
                taxAffectation: $affectation,
                discriminatesIgv: $discriminatesIgv,
                igvRatePercent: $igvRate,
            );

            $now = now();

            $debitNote = Invoice::query()->create([
                'branch_id' => $branchId,
                'service_order_id' => null,
                'related_invoice_id' => $lockedOrigin->id,
                'sunat_note_reason_code' => $reasonCode->value,
                'sunat_note_reason_description' => $reasonDescription,
                'origin' => $lockedOrigin->origin,
                'document_series_id' => $generated->documentSeriesId,
                'document_type' => $noteType,
                'series' => $generated->series,
                'correlative' => $generated->correlative,
                'full_number' => $generated->formattedNumber,
                'idempotency_key' => $idempotencyKey,
                'client_id' => $lockedOrigin->client_id,
                'client_document_type' => $lockedOrigin->client_document_type,
                'client_document_number' => $lockedOrigin->client_document_number,
                'client_name' => $lockedOrigin->client_name,
                'client_address' => $lockedOrigin->client_address,
                'status' => InvoiceStatus::Issued,
                'payment_status' => InvoicePaymentStatus::Unpaid,
                'electronic_status' => InvoiceElectronicStatus::Pending,
                'payment_condition' => PaymentCondition::Cash,
                'payment_term_id' => null,
                'due_date' => null,
                'tax_regime_snapshot' => $lockedOrigin->tax_regime_snapshot,
                'currency_code' => CurrencyCode::Pen,
                'exchange_rate' => '1.0000',
                'tax_rate_percent' => $igvRate,
                'taxable_amount' => ($discriminatesIgv && $affectation === TaxAffectation::Taxed) ? $breakdown['line_subtotal'] : '0.00',
                'exempt_amount' => $affectation === TaxAffectation::Exempt ? $breakdown['line_subtotal'] : '0.00',
                'unaffected_amount' => (! $discriminatesIgv || $affectation === TaxAffectation::Unaffected) ? $breakdown['line_subtotal'] : '0.00',
                'discount_total' => '0.00',
                'subtotal' => $breakdown['line_subtotal'],
                'tax_amount' => $breakdown['line_tax'],
                'total' => $breakdown['line_total'],
                'internal_cost_total' => '0.00',
                'paid_amount' => '0.00',
                'balance_due' => $breakdown['line_total'],
                'issued_by' => $actor->id,
                'issued_at' => $now,
                'notes' => "Nota de Débito ({$reasonCode->label()}) sobre {$lockedOrigin->full_number}: {$reasonDescription}",
            ]);

            InvoiceItem::query()->create([
                'branch_id' => $branchId,
                'invoice_id' => $debitNote->id,
                'service_order_item_id' => null,
                'item_type' => ServiceOrderItemType::Labor,
                'product_id' => null,
                'service_id' => null,
                'employee_id' => null,
                'code' => 'ND-'.$reasonCode->value,
                'description' => $reasonDescription,
                'sunat_unit_code' => SunatUnitCode::Zz,
                'tax_affectation' => $affectation,
                'quantity' => '1.0000',
                'unit_price' => $this->calculator->roundUnit($amount),
                'unit_base' => $breakdown['unit_base'],
                'discount_percent' => '0.0000',
                'discount_amount' => '0.00',
                'line_subtotal' => $breakdown['line_subtotal'],
                'line_tax' => $breakdown['line_tax'],
                'line_total' => $breakdown['line_total'],
                'cost_price_snapshot' => null,
                'internal_cost' => '0.0000',
                'is_warranty_covered' => false,
                'sort_order' => 1,
            ]);

            $this->dispatchService->registerPendingAndQueue($debitNote);

            $this->auditLogger->log(
                logName: 'electronic_invoicing',
                event: 'electronic_debit_note_issued',
                description: "Nota de Débito {$debitNote->full_number} emitida por S/ {$debitNote->total} sobre {$lockedOrigin->full_number}.",
                subject: $debitNote,
                causer: $actor,
                properties: [
                    'full_number' => $debitNote->full_number,
                    'related_invoice_id' => $lockedOrigin->id,
                    'related_full_number' => $lockedOrigin->full_number,
                    'reason_code' => $reasonCode->value,
                    'total' => $debitNote->total,
                ],
                branchId: $branchId,
            );

            return $debitNote->load(['items', 'electronicDocument', 'relatedInvoice']);
        });
    }
}
