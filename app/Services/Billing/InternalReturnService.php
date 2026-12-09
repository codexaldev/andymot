<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Enums\DocumentSeriesType;
use App\Enums\InvoiceStatus;
use App\Enums\ServiceOrderItemType;
use App\Exceptions\InventoryException;
use App\Exceptions\ReturnException;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoiceReturn;
use App\Models\InvoiceReturnItem;
use App\Models\Product;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\InventoryService;
use App\Services\Workshop\MechanicCommissionService;
use App\Support\Branch\BranchContext;
use App\Support\Math\DecimalCalculator;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Processes customer returns against internal_sale_note invoices (CA-08A-03 / R-INV-04 #3 / R-TAX-03).
 *
 * - Rejects electronic invoices (boleta/factura) requiring a Phase 09 SUNAT Credit Note.
 * - Restores part_stock items at original cost_price_snapshot recalculating branch CPP preserving value = stock * CPP.
 * - Reduces AR receivable automatically via InvoiceReturn without mutating the Invoice row,
 *   and records an outbound customer_refund payment when the returned amount exceeds open balance_due.
 */
final readonly class InternalReturnService
{
    public function __construct(
        private BranchContext $branchContext,
        private InventoryService $inventoryService,
        private InvoiceBalanceService $balanceService,
        private PaymentService $paymentService,
        private MechanicCommissionService $mechanicCommissionService,
        private DecimalCalculator $calculator,
        private AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function returnCustomerInvoiceItems(
        User $actor,
        Invoice $invoice,
        array $data,
        ?int $explicitBranchId = null,
    ): InvoiceReturn {
        $branchId = $explicitBranchId ?? ($this->branchContext->isGlobal()
            ? $invoice->branch_id
            : $this->branchContext->requireBranchId());

        if ($invoice->branch_id !== $branchId) {
            throw new AuthorizationException('No puedes registrar devoluciones sobre comprobantes de otra sucursal.');
        }

        if ($invoice->document_type->isElectronicSunat()) {
            throw ValidationException::withMessages([
                'invoice' => ReturnException::electronicRequiresCreditNote($invoice->full_number)->getMessage(),
            ]);
        }

        if ($invoice->document_type !== DocumentSeriesType::InternalSaleNote || $invoice->status !== InvoiceStatus::Issued) {
            throw ValidationException::withMessages([
                'invoice' => 'Solo se pueden registrar devoluciones internas sobre Notas de Venta emitidas.',
            ]);
        }

        $reason = trim((string) ($data['reason'] ?? ''));
        if (mb_strlen($reason) < 5) {
            throw ValidationException::withMessages([
                'reason' => 'Debes indicar el motivo de la devolución (mínimo 5 caracteres).',
            ]);
        }

        $rawItems = is_array($data['items'] ?? null) ? array_values($data['items']) : [];
        if ($rawItems === []) {
            throw ValidationException::withMessages([
                'items' => 'Debes indicar al menos un ítem y cantidad a devolver.',
            ]);
        }

        return DB::transaction(function () use ($actor, $invoice, $branchId, $reason, $rawItems, $data): InvoiceReturn {
            $lockedInvoice = Invoice::query()
                ->withoutBranchScope()
                ->whereKey($invoice->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedInvoice->branch_id !== $branchId) {
                throw new AuthorizationException('No puedes registrar devoluciones sobre comprobantes de otra sucursal.');
            }

            $invoiceItems = InvoiceItem::query()
                ->withoutBranchScope()
                ->with('product')
                ->where('invoice_id', $lockedInvoice->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $returnedByItemRows = InvoiceReturnItem::query()
                ->withoutBranchScope()
                ->whereIn('invoice_item_id', $invoiceItems->keys()->all())
                ->select([
                    'invoice_item_id',
                    DB::raw('SUM(quantity) as total_returned_qty'),
                    DB::raw('SUM(line_total) as total_returned_amount'),
                ])
                ->groupBy('invoice_item_id')
                ->get();

            $returnedQtyMap = [];
            $returnedAmountMap = [];
            foreach ($returnedByItemRows as $row) {
                $rawQty = $row->getAttribute('total_returned_qty');
                $rawAmt = $row->getAttribute('total_returned_amount');
                $returnedQtyMap[(int) $row->invoice_item_id] = $this->calculator->roundUnit(is_scalar($rawQty) ? (string) $rawQty : '0');
                $returnedAmountMap[(int) $row->invoice_item_id] = $this->calculator->roundTotal(is_scalar($rawAmt) ? (string) $rawAmt : '0');
            }

            $now = now();
            $returnCode = sprintf('DEV%02d-%s', $branchId, strtoupper(substr(Str::ulid()->toBase32(), -10)));
            $preparedLines = [];
            $lineTotals = [];
            $seenItemIds = [];

            foreach ($rawItems as $idx => $rawLine) {
                if (! is_array($rawLine)) {
                    continue;
                }

                $invoiceItemId = isset($rawLine['invoice_item_id']) && is_numeric($rawLine['invoice_item_id'])
                    ? (int) $rawLine['invoice_item_id']
                    : 0;
                $qty = $this->calculator->roundUnit((string) ($rawLine['quantity'] ?? '0'));

                if ($invoiceItemId <= 0 || in_array($invoiceItemId, $seenItemIds, true)) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.invoice_item_id" => 'Ítem de comprobante inválido o duplicado en la devolución.',
                    ]);
                }
                $seenItemIds[] = $invoiceItemId;

                $invoiceItem = $invoiceItems->get($invoiceItemId);
                if (! $invoiceItem instanceof InvoiceItem) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.invoice_item_id" => 'El ítem no pertenece al comprobante seleccionado.',
                    ]);
                }

                if (! $this->calculator->isPositive($qty)) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.quantity" => 'La cantidad a devolver debe ser mayor a cero.',
                    ]);
                }

                $alreadyReturnedQty = $returnedQtyMap[$invoiceItem->id] ?? '0.0000';
                $remainingQty = $this->calculator->subtract($invoiceItem->quantity, $alreadyReturnedQty, DecimalCalculator::SCALE_UNIT);

                if ($this->calculator->isGreaterThan($qty, $remainingQty)) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.quantity" => "La cantidad a devolver ({$qty}) supera el saldo retornable ({$remainingQty}) de '{$invoiceItem->description}'.",
                    ]);
                }

                if (
                    $invoiceItem->product instanceof Product
                    && ! $invoiceItem->product->is_fractional
                    && $this->calculator->compare($qty, $this->calculator->round($qty, 0)) !== 0
                ) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.quantity" => "El repuesto {$invoiceItem->product->sku} no admite cantidades fraccionables.",
                    ]);
                }

                $alreadyReturnedAmt = $returnedAmountMap[$invoiceItem->id] ?? '0.00';
                $remainingLineAmount = $this->calculator->subtract($invoiceItem->line_total, $alreadyReturnedAmt, DecimalCalculator::SCALE_TOTAL);

                if ($this->calculator->compare($qty, $remainingQty) === 0) {
                    $lineReturnTotal = $this->calculator->isNegative($remainingLineAmount) ? '0.00' : $remainingLineAmount;
                } else {
                    $computed = $this->calculator->multiply($qty, $invoiceItem->unit_price, DecimalCalculator::SCALE_TOTAL);
                    $lineReturnTotal = $this->calculator->isGreaterThan($computed, $remainingLineAmount)
                        ? $remainingLineAmount
                        : $computed;
                }

                $stockMovementId = null;
                $costSnapshot = $invoiceItem->cost_price_snapshot;

                // Re-enter returned spare part into Kardex at original cost_price_snapshot preserving value = stock * CPP (CA-08A-03 / R-INV-04 #3).
                if ($invoiceItem->item_type === ServiceOrderItemType::PartStock && $invoiceItem->product_id !== null) {
                    $resolvedSnapshot = $costSnapshot !== null
                        ? $this->calculator->roundUnit($costSnapshot)
                        : ($invoiceItem->product instanceof Product ? $this->calculator->roundUnit($invoiceItem->product->cost_price) : '0.0000');

                    $costSnapshot = $resolvedSnapshot;

                    try {
                        $movement = $this->inventoryService->customerReturnIn(
                            branchId: $branchId,
                            productId: $invoiceItem->product_id,
                            quantity: $qty,
                            originalCostSnapshot: $resolvedSnapshot,
                            actor: $actor,
                            referenceType: 'invoice_return',
                            referenceId: $lockedInvoice->id,
                            movementDate: $now,
                            documentDate: $now,
                            notes: "Devolución interna {$returnCode} sobre {$lockedInvoice->full_number}: {$reason}",
                        );
                    } catch (InventoryException $exception) {
                        throw ValidationException::withMessages([
                            "items.{$idx}.quantity" => $exception->getMessage(),
                        ]);
                    }

                    $stockMovementId = $movement->id;
                }

                $lineTotals[] = $lineReturnTotal;
                $preparedLines[] = [
                    'invoice_item_id' => $invoiceItem->id,
                    'product_id' => $invoiceItem->product_id,
                    'stock_movement_id' => $stockMovementId,
                    'quantity' => $qty,
                    'unit_price' => $invoiceItem->unit_price,
                    'line_total' => $lineReturnTotal,
                    'cost_price_snapshot' => $costSnapshot,
                ];
            }

            $totalReturnAmount = $this->calculator->sum($lineTotals, DecimalCalculator::SCALE_TOTAL);
            if (! $this->calculator->isPositive($totalReturnAmount)) {
                throw ValidationException::withMessages([
                    'items' => 'El importe total de la devolución debe ser mayor a cero.',
                ]);
            }

            // Compute open AR balance before this return (without mutating invoice row — CA-08A-02).
            $balanceBefore = $this->balanceService->summarizeInvoice($lockedInvoice)['balance_due'];

            if ($this->calculator->isGreaterThan($totalReturnAmount, $balanceBefore)) {
                $creditApplied = $balanceBefore;
                $refundAmount = $this->calculator->subtract($totalReturnAmount, $balanceBefore, DecimalCalculator::SCALE_TOTAL);
            } else {
                $creditApplied = $totalReturnAmount;
                $refundAmount = '0.00';
            }

            $refundPaymentId = null;
            if ($this->calculator->isPositive($refundAmount)) {
                $refundPayment = $this->paymentService->recordCustomerRefund(
                    actor: $actor,
                    branchId: $branchId,
                    clientId: $lockedInvoice->client_id,
                    refundAmountPen: $refundAmount,
                    methodInput: [
                        'payment_method' => $data['refund_method'] ?? 'cash',
                        'bank_id' => $data['refund_bank_id'] ?? null,
                        'yape_account_id' => $data['refund_yape_account_id'] ?? null,
                        'reference_number' => $data['refund_reference_number'] ?? null,
                    ],
                    notes: "Reembolso por devolución interna {$returnCode} sobre {$lockedInvoice->full_number}.",
                );
                $refundPaymentId = $refundPayment->id;
            }

            $invoiceReturn = InvoiceReturn::query()->create([
                'branch_id' => $branchId,
                'return_code' => $returnCode,
                'invoice_id' => $lockedInvoice->id,
                'client_id' => $lockedInvoice->client_id,
                'total_amount' => $totalReturnAmount,
                'credit_applied_amount' => $creditApplied,
                'refund_amount' => $refundAmount,
                'refund_payment_id' => $refundPaymentId,
                'reason' => $reason,
                'returned_by' => $actor->id,
                'returned_at' => $now,
            ]);

            foreach ($preparedLines as $linePayload) {
                InvoiceReturnItem::query()->create([
                    ...$linePayload,
                    'branch_id' => $branchId,
                    'invoice_return_id' => $invoiceReturn->id,
                ]);
            }

            $this->mechanicCommissionService->syncForInvoice(
                $lockedInvoice,
                $actor,
                "Reversa por devolución interna {$returnCode}: {$reason}",
            );

            $this->auditLogger->log(
                logName: 'returns',
                event: 'invoice_return_recorded',
                description: "Devolución interna {$returnCode} sobre {$lockedInvoice->full_number} por S/ {$totalReturnAmount} (CxC: S/ {$creditApplied}, reembolso: S/ {$refundAmount}).",
                subject: $invoiceReturn,
                causer: $actor,
                properties: [
                    'return_code' => $returnCode,
                    'invoice_id' => $lockedInvoice->id,
                    'full_number' => $lockedInvoice->full_number,
                    'total_amount' => $totalReturnAmount,
                    'credit_applied_amount' => $creditApplied,
                    'refund_amount' => $refundAmount,
                    'refund_payment_id' => $refundPaymentId,
                    'items_count' => count($preparedLines),
                ],
                branchId: $branchId,
            );

            return $invoiceReturn->load(['items.invoiceItem', 'refundPayment']);
        });
    }
}
