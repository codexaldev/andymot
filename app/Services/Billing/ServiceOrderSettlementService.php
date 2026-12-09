<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Enums\CurrencyCode;
use App\Enums\DocumentSeriesType;
use App\Enums\InvoiceElectronicStatus;
use App\Enums\InvoiceOrigin;
use App\Enums\InvoicePaymentStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentCondition;
use App\Enums\ServiceOrderItemApprovalStatus;
use App\Enums\ServiceOrderItemType;
use App\Enums\ServiceOrderPayerType;
use App\Enums\ServiceOrderStatus;
use App\Enums\StockMovementType;
use App\Enums\TaxAffectation;
use App\Exceptions\InventoryException;
use App\Exceptions\InvoiceException;
use App\Exceptions\ServiceOrderConflictException;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\PaymentTerm;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderItem;
use App\Models\ServiceOrderStatusLog;
use App\Models\TaxRate;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\CompanySettingsService;
use App\Services\DocumentNumberGenerator;
use App\Services\ElectronicInvoicing\ElectronicDispatchService;
use App\Services\ElectronicInvoicing\TaxDocumentCalculator;
use App\Services\InventoryService;
use App\Services\Workshop\MechanicCommissionService;
use App\Support\Math\DecimalCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Atomic workshop order settlement service (CA-07-02 / CA-07-03 / R-FIN-01..02 / R-TAX-03..04).
 *
 * Inside one DB::transaction():
 * 1. Verifies optimistic lock_version (409 Conflict if stale) and strict 1:1 active invoice per order.
 * 2. Commits all approved part_stock reservations to immutable Kardex movements (reservation_commit_out or warranty_out)
 *    recording exact cost_price_snapshot & internal_cost.
 * 3. Emits an immutable Invoice (internal_sale_note NV01-... in Phase 07; boleta/factura in Phase 09)
 *    with 6-decimal unit_base and regime-aware IGV totals.
 * 4. Advances the service order to delivered with immutable ServiceOrderStatusLog entries.
 */
final readonly class ServiceOrderSettlementService
{
    public function __construct(
        private InventoryService $inventoryService,
        private DocumentNumberGenerator $documentNumberGenerator,
        private CompanySettingsService $companySettingsService,
        private PaymentService $paymentService,
        private TaxDocumentCalculator $taxCalculator,
        private ElectronicDispatchService $electronicDispatchService,
        private MechanicCommissionService $mechanicCommissionService,
        private DecimalCalculator $calculator,
        private AuditLogger $auditLogger,
    ) {}

    public function settle(
        User $actor,
        ServiceOrder $serviceOrder,
        DocumentSeriesType $documentType,
        int $expectedLockVersion,
        ?string $notes = null,
        PaymentCondition $paymentCondition = PaymentCondition::Cash,
        ?int $paymentTermId = null,
        ?string $dueDate = null,
        ?string $idempotencyKey = null,
        bool $genericConsumer = false,
    ): Invoice {
        if (! in_array($documentType, [DocumentSeriesType::InternalSaleNote, DocumentSeriesType::Boleta, DocumentSeriesType::Factura], true)) {
            throw ValidationException::withMessages([
                'document_type' => InvoiceException::unsupportedSettlementDocumentType($documentType->value)->getMessage(),
            ]);
        }

        $cleanIdempotencyKey = is_string($idempotencyKey) && trim($idempotencyKey) !== '' ? trim($idempotencyKey) : null;

        $company = $this->companySettingsService->getSetting();
        $discriminatesIgv = $company->tax_regime->discriminatesIgv();
        $defaultIgvRate = $this->resolveDefaultIgvRate();
        $now = now();
        $resolvedDueDate = $this->resolveDueDate($paymentCondition, $paymentTermId, $dueDate);

        return DB::transaction(function () use (
            $actor,
            $serviceOrder,
            $documentType,
            $expectedLockVersion,
            $notes,
            $paymentCondition,
            $paymentTermId,
            $resolvedDueDate,
            $cleanIdempotencyKey,
            $genericConsumer,
            $company,
            $discriminatesIgv,
            $defaultIgvRate,
            $now,
        ): Invoice {
            if ($cleanIdempotencyKey !== null) {
                $idempotentExisting = Invoice::query()
                    ->withoutBranchScope()
                    ->where('branch_id', $serviceOrder->branch_id)
                    ->where('idempotency_key', $cleanIdempotencyKey)
                    ->lockForUpdate()
                    ->first();

                if ($idempotentExisting instanceof Invoice) {
                    return $idempotentExisting->load(['branch', 'client', 'serviceOrder.vehicle', 'items', 'allocations.payment', 'electronicDocument']);
                }
            }
            $locked = ServiceOrder::query()
                ->withoutBranchScope()
                ->with(['client', 'vehicle'])
                ->whereKey($serviceOrder->id)
                ->lockForUpdate()
                ->firstOrFail();

            $locked->assertSameBranch($serviceOrder->branch_id);

            if ($locked->lock_version !== $expectedLockVersion) {
                throw ServiceOrderConflictException::staleVersion($expectedLockVersion, $locked->lock_version);
            }

            // Enforce 1:1 active invoice per service order (backed also by UNIQUE(active_service_order_id) in DB).
            $existingActiveInvoice = Invoice::query()
                ->withoutBranchScope()
                ->where('service_order_id', $locked->id)
                ->where('status', '!=', InvoiceStatus::Cancelled->value)
                ->lockForUpdate()
                ->first();

            if ($existingActiveInvoice instanceof Invoice) {
                throw ValidationException::withMessages([
                    'service_order' => InvoiceException::duplicateActiveOrderInvoice(
                        $locked->order_code,
                        $existingActiveInvoice->full_number,
                    )->getMessage(),
                ]);
            }

            if (! in_array($locked->status, [ServiceOrderStatus::InProgress, ServiceOrderStatus::Ready], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Solo se pueden liquidar órdenes en estado «En reparación» o «Listo para entrega».',
                ]);
            }

            $allItems = ServiceOrderItem::query()
                ->withoutBranchScope()
                ->with(['product', 'service'])
                ->where('service_order_id', $locked->id)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $hasPendingApproval = $allItems->contains(
                static fn (ServiceOrderItem $item): bool => $item->approval_status === ServiceOrderItemApprovalStatus::PendingApproval,
            );

            if ($hasPendingApproval) {
                throw ValidationException::withMessages([
                    'items' => 'Existen ítems adicionales pendientes de aprobación. Apruébalos o recházalos antes de liquidar.',
                ]);
            }

            $approvedItems = $allItems->filter(
                static fn (ServiceOrderItem $item): bool => $item->approval_status === ServiceOrderItemApprovalStatus::Approved,
            )->values();

            if ($approvedItems->isEmpty()) {
                throw ValidationException::withMessages([
                    'items' => 'La orden debe tener al menos un ítem aprobado para liquidar y emitir comprobante.',
                ]);
            }

            $invoiceItemPayloads = [];
            $taxableParts = [];
            $exemptParts = [];
            $unaffectedParts = [];
            $discountParts = [];
            $subtotalParts = [];
            $taxParts = [];
            $totalParts = [];
            $internalCostParts = [];

            foreach ($approvedItems as $index => $item) {
                $isWarrantyItem = $item->is_warranty_covered || $locked->payer_type !== ServiceOrderPayerType::Client;

                // Commit physical outbound Kardex for approved part_stock lines with exact cost_price_snapshot (CA-07-02 / CA-07-03).
                if ($item->item_type === ServiceOrderItemType::PartStock) {
                    if ($item->stock_reservation_id === null) {
                        throw ValidationException::withMessages([
                            'items' => "El repuesto '{$item->description}' no tiene una reserva activa válida para liquidar.",
                        ]);
                    }

                    $movementType = $isWarrantyItem
                        ? StockMovementType::WarrantyOut
                        : StockMovementType::ReservationCommitOut;

                    try {
                        $movement = $this->inventoryService->commitReservationOut(
                            reservationId: $item->stock_reservation_id,
                            referenceType: 'service_order_item',
                            referenceId: $item->id,
                            actor: $actor,
                            movementDate: $now,
                            documentDate: $now,
                            notes: $isWarrantyItem
                                ? "Salida garantía orden {$locked->order_code} ({$item->description})."
                                : "Liquidación orden {$locked->order_code} ({$item->description}).",
                            movementType: $movementType,
                        );
                    } catch (InventoryException $exception) {
                        throw ValidationException::withMessages([
                            'items' => $exception->getMessage(),
                        ]);
                    }

                    $item->cost_price_snapshot = $movement->unit_cost;
                    $item->internal_cost = $movement->total_cost;
                    if ($isWarrantyItem) {
                        $item->is_warranty_covered = true;
                        $item->client_amount = '0.00';
                    }
                    $item->save();
                }

                // Client-supplied parts stay permanently in service_order_items and vehicle technical history, never billed as sales lines.
                if ($item->item_type === ServiceOrderItemType::ClientSupplied) {
                    continue;
                }

                $billableTotal = $isWarrantyItem ? '0.00' : $this->calculator->roundTotal($item->client_amount);
                $effectiveUnitPrice = $isWarrantyItem
                    ? '0.0000'
                    : $this->calculator->divide($billableTotal, $item->quantity, DecimalCalculator::SCALE_UNIT);

                if (
                    $discriminatesIgv
                    && $item->tax_affectation === TaxAffectation::Taxed
                    && $this->calculator->isPositive($billableTotal)
                ) {
                    $split = $this->calculator->extractTaxFromGross($billableTotal, $defaultIgvRate);
                    $unitBase = $this->calculator->unitBaseFromGross($effectiveUnitPrice, $defaultIgvRate);
                    $taxableParts[] = $split['base'];
                } else {
                    $split = [
                        'base' => $billableTotal,
                        'tax' => '0.00',
                        'total' => $billableTotal,
                    ];
                    $unitBase = $this->calculator->roundTaxBase($effectiveUnitPrice);

                    if ($item->tax_affectation === TaxAffectation::Exempt) {
                        $exemptParts[] = $billableTotal;
                    } else {
                        $unaffectedParts[] = $billableTotal;
                    }
                }

                $discountAmount = $isWarrantyItem ? '0.00' : $this->calculator->roundTotal($item->discount_amount);
                $discountParts[] = $discountAmount;
                $subtotalParts[] = $split['base'];
                $taxParts[] = $split['tax'];
                $totalParts[] = $split['total'];
                $internalCostParts[] = $this->calculator->roundTotal($item->internal_cost);

                $code = match ($item->item_type) {
                    ServiceOrderItemType::PartStock => $item->product?->sku,
                    ServiceOrderItemType::Labor => $item->service?->code,
                    default => null,
                };

                $invoiceItemPayloads[] = [
                    'branch_id' => $locked->branch_id,
                    'service_order_item_id' => $item->id,
                    'item_type' => $item->item_type,
                    'product_id' => $item->product_id,
                    'service_id' => $item->service_id,
                    'employee_id' => $item->employee_id,
                    'code' => $code,
                    'description' => $item->description,
                    'sunat_unit_code' => $item->sunat_unit_code,
                    'tax_affectation' => $item->tax_affectation,
                    'quantity' => $item->quantity,
                    'unit_price' => $effectiveUnitPrice,
                    'unit_base' => $unitBase,
                    'discount_percent' => $isWarrantyItem ? '0.0000' : $item->discount_percent,
                    'discount_amount' => $discountAmount,
                    'line_subtotal' => $split['base'],
                    'line_tax' => $split['tax'],
                    'line_total' => $split['total'],
                    'cost_price_snapshot' => $item->cost_price_snapshot,
                    'internal_cost' => $item->internal_cost,
                    'is_warranty_covered' => $isWarrantyItem,
                    'sort_order' => $index + 1,
                ];
            }

            if ($invoiceItemPayloads === []) {
                throw ValidationException::withMessages([
                    'items' => 'La orden debe tener al menos un repuesto del taller o mano de obra aprobados para emitir comprobante.',
                ]);
            }

            $subtotal = $this->calculator->sum($subtotalParts, DecimalCalculator::SCALE_TOTAL);
            $taxAmount = $this->calculator->sum($taxParts, DecimalCalculator::SCALE_TOTAL);
            $total = $this->calculator->sum($totalParts, DecimalCalculator::SCALE_TOTAL);
            $internalCostTotal = $this->calculator->sum($internalCostParts, DecimalCalculator::SCALE_TOTAL);

            $buyer = $this->taxCalculator->validateAndResolveBuyer(
                company: $company,
                documentType: $documentType,
                client: $locked->client,
                totalPen: $total,
                allowGenericBoleta: $genericConsumer,
            );

            $generated = $this->documentNumberGenerator->next(
                branchId: $locked->branch_id,
                documentType: $documentType,
                actor: $actor,
                context: [
                    'service_order_id' => $locked->id,
                    'order_code' => $locked->order_code,
                ],
            );

            $isElectronic = $documentType->isElectronicSunat();
            $paymentStatus = $this->calculator->isZero($total)
                ? InvoicePaymentStatus::Paid
                : InvoicePaymentStatus::Unpaid;

            $invoice = Invoice::query()->create([
                'branch_id' => $locked->branch_id,
                'service_order_id' => $locked->id,
                'origin' => InvoiceOrigin::Workshop,
                'document_series_id' => $generated->documentSeriesId,
                'document_type' => $documentType,
                'series' => $generated->series,
                'correlative' => $generated->correlative,
                'full_number' => $generated->formattedNumber,
                'idempotency_key' => $cleanIdempotencyKey,
                'client_id' => $buyer['client_id'],
                'client_document_type' => $buyer['client_document_type'],
                'client_document_number' => $buyer['client_document_number'],
                'client_name' => $buyer['client_name'],
                'client_address' => $buyer['client_address'],
                'status' => InvoiceStatus::Issued,
                'payment_status' => $paymentStatus,
                'electronic_status' => $isElectronic ? InvoiceElectronicStatus::Pending : InvoiceElectronicStatus::NotApplicable,
                'payment_condition' => $paymentCondition,
                'payment_term_id' => $paymentTermId,
                'due_date' => $resolvedDueDate,
                'tax_regime_snapshot' => $company->tax_regime,
                'currency_code' => CurrencyCode::Pen,
                'exchange_rate' => '1.0000',
                'tax_rate_percent' => $discriminatesIgv ? $defaultIgvRate : '0.0000',
                'taxable_amount' => $this->calculator->sum($taxableParts, DecimalCalculator::SCALE_TOTAL),
                'exempt_amount' => $this->calculator->sum($exemptParts, DecimalCalculator::SCALE_TOTAL),
                'unaffected_amount' => $this->calculator->sum($unaffectedParts, DecimalCalculator::SCALE_TOTAL),
                'discount_total' => $this->calculator->sum($discountParts, DecimalCalculator::SCALE_TOTAL),
                'subtotal' => $subtotal,
                'tax_amount' => $taxAmount,
                'total' => $total,
                'internal_cost_total' => $internalCostTotal,
                'paid_amount' => '0.00',
                'balance_due' => $total,
                'issued_by' => $actor->id,
                'issued_at' => $now,
                'notes' => is_string($notes) && trim($notes) !== '' ? trim($notes) : "Liquidación de orden de servicio {$locked->order_code}.",
            ]);

            foreach ($invoiceItemPayloads as $payload) {
                InvoiceItem::query()->create([
                    ...$payload,
                    'invoice_id' => $invoice->id,
                ]);
            }

            if ($isElectronic) {
                $this->electronicDispatchService->registerPendingAndQueue($invoice);
            }

            // Auto-allocate any active service-order advances to this invoice without mutating the invoice row (CA-08A-01 / CA-08A-02).
            $autoAllocations = $this->paymentService->autoAllocateOrderAdvances($actor, $locked, $invoice);

            // Sync mechanic commissions if order advances already satisfied collection threshold (CA-10-03).
            $this->mechanicCommissionService->syncForInvoice($invoice, $actor);

            // Advance service order status to Delivered logging every immutable transition step.
            $previousStatus = $locked->status;
            if ($previousStatus === ServiceOrderStatus::InProgress) {
                ServiceOrderStatusLog::query()->create([
                    'branch_id' => $locked->branch_id,
                    'service_order_id' => $locked->id,
                    'from_status' => ServiceOrderStatus::InProgress,
                    'to_status' => ServiceOrderStatus::Ready,
                    'reason' => "Orden finalizada al liquidar comprobante {$invoice->full_number}.",
                    'changed_by' => $actor->id,
                    'changed_at' => $now,
                ]);
                $previousStatus = ServiceOrderStatus::Ready;
            }

            ServiceOrderStatusLog::query()->create([
                'branch_id' => $locked->branch_id,
                'service_order_id' => $locked->id,
                'from_status' => $previousStatus,
                'to_status' => ServiceOrderStatus::Delivered,
                'reason' => "Orden liquidada con comprobante {$invoice->full_number}.",
                'changed_by' => $actor->id,
                'changed_at' => $now,
            ]);

            $locked->status = ServiceOrderStatus::Delivered;
            $locked->delivered_at = $now;
            $locked->closed_at = $now;
            $locked->lock_version = $locked->lock_version + 1;
            $locked->save();

            $this->auditLogger->log(
                logName: 'invoices',
                event: 'invoice_issued',
                description: "Comprobante {$invoice->full_number} emitido por liquidación de {$locked->order_code}.",
                subject: $invoice,
                causer: $actor,
                properties: [
                    'full_number' => $invoice->full_number,
                    'document_type' => $invoice->document_type->value,
                    'service_order_id' => $locked->id,
                    'order_code' => $locked->order_code,
                    'total' => $invoice->total,
                    'payment_status' => $invoice->payment_status->value,
                    'electronic_status' => $invoice->electronic_status->value,
                    'payment_condition' => $paymentCondition->value,
                    'auto_allocated_advances_count' => count($autoAllocations),
                ],
                branchId: $locked->branch_id,
            );

            return $invoice->load(['branch', 'client', 'serviceOrder.vehicle', 'items', 'allocations.payment', 'electronicDocument']);
        });
    }

    private function resolveDueDate(
        PaymentCondition $condition,
        ?int $paymentTermId,
        ?string $explicitDueDate,
    ): ?string {
        if ($condition !== PaymentCondition::Credit) {
            return null;
        }

        if ($explicitDueDate !== null && trim($explicitDueDate) !== '') {
            return CarbonImmutable::parse($explicitDueDate)->toDateString();
        }

        $days = 15;
        if ($paymentTermId !== null) {
            $term = PaymentTerm::query()->find($paymentTermId);
            if ($term instanceof PaymentTerm && $term->days > 0) {
                $days = $term->days;
            }
        }

        return CarbonImmutable::now((string) config('app.timezone', 'America/Lima'))
            ->addDays($days)
            ->toDateString();
    }

    private function resolveDefaultIgvRate(): string
    {
        $rate = TaxRate::query()
            ->where('is_default', true)
            ->where('is_active', true)
            ->first();

        if ($rate instanceof TaxRate) {
            return $this->calculator->roundUnit($rate->rate);
        }

        return '18.0000';
    }
}
