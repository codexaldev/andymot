<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Enums\DocumentSeriesType;
use App\Enums\InvoicePaymentStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentDirection;
use App\Enums\PaymentStatus;
use App\Models\Invoice;
use App\Models\InvoiceReturn;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\Purchase;
use App\Models\PurchaseReturn;
use App\Support\Math\DecimalCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Derives invoice AR balances, purchase AP balances, and payment statuses strictly from
 * payment_allocations and internal returns WITHOUT mutating issued invoice rows (R-TAX-03 / CA-08A-02).
 */
final readonly class InvoiceBalanceService
{
    public function __construct(
        private DecimalCalculator $calculator,
    ) {}

    /**
     * @return array{
     *     paid_amount: string,
     *     returned_total: string,
     *     credit_applied_total: string,
     *     refunded_total: string,
     *     net_total: string,
     *     balance_due: string,
     *     payment_status: InvoicePaymentStatus,
     *     is_overdue: bool,
     *     days_overdue: int
     * }
     */
    public function summarizeInvoice(Invoice $invoice): array
    {
        return $this->summarizeInvoices([$invoice])[$invoice->id];
    }

    /**
     * Batch-derives balances for multiple invoices using exact decimal arithmetic (zero N+1 queries).
     *
     * @param  iterable<int, Invoice>  $invoices
     * @return array<int, array{
     *     paid_amount: string,
     *     returned_total: string,
     *     credit_applied_total: string,
     *     refunded_total: string,
     *     net_total: string,
     *     balance_due: string,
     *     payment_status: InvoicePaymentStatus,
     *     is_overdue: bool,
     *     days_overdue: int
     * }>
     */
    public function summarizeInvoices(iterable $invoices): array
    {
        $invoiceList = [];
        $ids = [];

        foreach ($invoices as $invoice) {
            $invoiceList[$invoice->id] = $invoice;
            $ids[] = $invoice->id;
        }

        if ($ids === []) {
            return [];
        }

        $paidMap = $this->activeInvoiceAllocationsMap($ids);
        $returnsMap = $this->invoiceReturnsMap($ids);
        $creditNotesMap = $this->electronicCreditNotesMap($ids);
        $today = CarbonImmutable::now((string) config('app.timezone', 'America/Lima'))->startOfDay();

        $results = [];
        foreach ($invoiceList as $id => $invoice) {
            $paid = $paidMap[$id] ?? '0.00';
            $ret = $returnsMap[$id] ?? [
                'returned_total' => '0.00',
                'credit_applied_total' => '0.00',
                'refunded_total' => '0.00',
            ];
            $creditNotesTotal = $creditNotesMap[$id] ?? '0.00';

            $combinedReturned = $this->calculator->add($ret['returned_total'], $creditNotesTotal, DecimalCalculator::SCALE_TOTAL);
            $combinedCreditApplied = $this->calculator->add($ret['credit_applied_total'], $creditNotesTotal, DecimalCalculator::SCALE_TOTAL);

            $total = $this->calculator->roundTotal($invoice->total);
            $netTotal = $this->calculator->subtract($total, $combinedReturned, DecimalCalculator::SCALE_TOTAL);
            if ($this->calculator->isNegative($netTotal)) {
                $netTotal = '0.00';
            }

            if (
                $invoice->status === InvoiceStatus::Cancelled
                || $invoice->document_type === DocumentSeriesType::Quote
                || $invoice->document_type->isCreditNote()
            ) {
                $balanceDue = '0.00';
                $paymentStatus = $invoice->document_type->isCreditNote()
                    ? InvoicePaymentStatus::Paid
                    : InvoicePaymentStatus::Unpaid;
                $isOverdue = false;
                $daysOverdue = 0;
            } else {
                $afterCredit = $this->calculator->subtract($total, $combinedCreditApplied, DecimalCalculator::SCALE_TOTAL);
                $rawBalance = $this->calculator->subtract($afterCredit, $paid, DecimalCalculator::SCALE_TOTAL);
                $balanceDue = $this->calculator->isNegative($rawBalance) ? '0.00' : $rawBalance;

                if ($this->calculator->isZero($balanceDue)) {
                    $paymentStatus = InvoicePaymentStatus::Paid;
                } elseif ($this->calculator->isPositive($paid)) {
                    $paymentStatus = InvoicePaymentStatus::Partial;
                } else {
                    $paymentStatus = InvoicePaymentStatus::Unpaid;
                }

                $isOverdue = false;
                $daysOverdue = 0;
                if (
                    $invoice->status === InvoiceStatus::Issued
                    && $this->calculator->isPositive($balanceDue)
                    && $invoice->due_date !== null
                ) {
                    $dueDate = CarbonImmutable::parse($invoice->due_date->toDateString(), $today->getTimezone())->startOfDay();
                    if ($dueDate->lessThan($today)) {
                        $isOverdue = true;
                        $daysOverdue = (int) $dueDate->diffInDays($today);
                    }
                }
            }

            $results[$id] = [
                'paid_amount' => $paid,
                'returned_total' => $combinedReturned,
                'credit_applied_total' => $combinedCreditApplied,
                'refunded_total' => $ret['refunded_total'],
                'net_total' => $netTotal,
                'balance_due' => $balanceDue,
                'payment_status' => $paymentStatus,
                'is_overdue' => $isOverdue,
                'days_overdue' => $daysOverdue,
            ];
        }

        return $results;
    }

    /**
     * @return array{
     *     paid_amount_pen: string,
     *     returned_total_pen: string,
     *     net_total_pen: string,
     *     balance_due_pen: string,
     *     payment_status: InvoicePaymentStatus,
     *     is_overdue: bool,
     *     days_overdue: int
     * }
     */
    public function summarizePurchase(Purchase $purchase): array
    {
        return $this->summarizePurchases([$purchase])[$purchase->id];
    }

    /**
     * @param  iterable<int, Purchase>  $purchases
     * @return array<int, array{
     *     paid_amount_pen: string,
     *     returned_total_pen: string,
     *     net_total_pen: string,
     *     balance_due_pen: string,
     *     payment_status: InvoicePaymentStatus,
     *     is_overdue: bool,
     *     days_overdue: int
     * }>
     */
    public function summarizePurchases(iterable $purchases): array
    {
        $purchaseList = [];
        $ids = [];

        foreach ($purchases as $purchase) {
            $purchaseList[$purchase->id] = $purchase;
            $ids[] = $purchase->id;
        }

        if ($ids === []) {
            return [];
        }

        $paidMap = $this->activePurchaseAllocationsMap($ids);
        $returnsMap = $this->purchaseReturnsMap($ids);
        $today = CarbonImmutable::now((string) config('app.timezone', 'America/Lima'))->startOfDay();

        $results = [];
        foreach ($purchaseList as $id => $purchase) {
            $paid = $paidMap[$id] ?? '0.00';
            $returned = $returnsMap[$id] ?? '0.00';
            $totalPen = $this->calculator->roundTotal($purchase->total_pen);

            $netTotal = $this->calculator->subtract($totalPen, $returned, DecimalCalculator::SCALE_TOTAL);
            if ($this->calculator->isNegative($netTotal)) {
                $netTotal = '0.00';
            }

            $rawBalance = $this->calculator->subtract($netTotal, $paid, DecimalCalculator::SCALE_TOTAL);
            $balanceDue = $this->calculator->isNegative($rawBalance) ? '0.00' : $rawBalance;

            if ($this->calculator->isZero($balanceDue)) {
                $paymentStatus = InvoicePaymentStatus::Paid;
            } elseif ($this->calculator->isPositive($paid)) {
                $paymentStatus = InvoicePaymentStatus::Partial;
            } else {
                $paymentStatus = InvoicePaymentStatus::Unpaid;
            }

            $isOverdue = false;
            $daysOverdue = 0;
            if ($this->calculator->isPositive($balanceDue) && $purchase->due_date !== null) {
                $dueDate = CarbonImmutable::parse($purchase->due_date->toDateString(), $today->getTimezone())->startOfDay();
                if ($dueDate->lessThan($today)) {
                    $isOverdue = true;
                    $daysOverdue = (int) $dueDate->diffInDays($today);
                }
            }

            $results[$id] = [
                'paid_amount_pen' => $paid,
                'returned_total_pen' => $returned,
                'net_total_pen' => $netTotal,
                'balance_due_pen' => $balanceDue,
                'payment_status' => $paymentStatus,
                'is_overdue' => $isOverdue,
                'days_overdue' => $daysOverdue,
            ];
        }

        return $results;
    }

    /**
     * @param  iterable<int, Payment>  $payments
     * @return array<int, array{allocated_amount: string, unallocated_amount: string}>
     */
    public function summarizePayments(iterable $payments): array
    {
        $paymentList = [];
        $ids = [];

        foreach ($payments as $payment) {
            $paymentList[$payment->id] = $payment;
            $ids[] = $payment->id;
        }

        if ($ids === []) {
            return [];
        }

        $allocatedRows = PaymentAllocation::query()
            ->withoutBranchScope()
            ->whereIn('payment_id', $ids)
            ->select(['payment_id', DB::raw('SUM(amount) as total_allocated')])
            ->groupBy('payment_id')
            ->get();

        $allocatedMap = [];
        foreach ($allocatedRows as $row) {
            $raw = $row->getAttribute('total_allocated');
            $allocatedMap[(int) $row->payment_id] = $this->calculator->roundTotal(is_scalar($raw) ? (string) $raw : '0.00');
        }

        $results = [];
        foreach ($paymentList as $id => $payment) {
            $allocated = $allocatedMap[$id] ?? '0.00';

            if ($payment->status === PaymentStatus::Voided) {
                $unallocated = '0.00';
            } else {
                $rawUnallocated = $this->calculator->subtract($payment->amount_pen, $allocated, DecimalCalculator::SCALE_TOTAL);
                $unallocated = $this->calculator->isNegative($rawUnallocated) ? '0.00' : $rawUnallocated;
            }

            $results[$id] = [
                'allocated_amount' => $allocated,
                'unallocated_amount' => $unallocated,
            ];
        }

        return $results;
    }

    /**
     * @param  list<int>  $invoiceIds
     * @return array<int, string>
     */
    private function activeInvoiceAllocationsMap(array $invoiceIds): array
    {
        $rows = PaymentAllocation::query()
            ->withoutBranchScope()
            ->join('payments', 'payments.id', '=', 'payment_allocations.payment_id')
            ->whereIn('payment_allocations.invoice_id', $invoiceIds)
            ->where('payments.status', PaymentStatus::Active->value)
            ->where('payments.direction', PaymentDirection::In->value)
            ->select([
                'payment_allocations.invoice_id',
                DB::raw('SUM(payment_allocations.amount) as total_paid'),
            ])
            ->groupBy('payment_allocations.invoice_id')
            ->get();

        $map = [];
        foreach ($rows as $row) {
            $raw = $row->getAttribute('total_paid');
            $invoiceId = $row->getAttribute('invoice_id');
            if (is_numeric($invoiceId)) {
                $map[(int) $invoiceId] = $this->calculator->roundTotal(is_scalar($raw) ? (string) $raw : '0.00');
            }
        }

        return $map;
    }

    /**
     * Sums active Electronic Credit Notes linked via `related_invoice_id` without mutating the origin invoice.
     *
     * @param  list<int>  $invoiceIds
     * @return array<int, string>
     */
    private function electronicCreditNotesMap(array $invoiceIds): array
    {
        $rows = Invoice::query()
            ->withoutBranchScope()
            ->whereIn('related_invoice_id', $invoiceIds)
            ->whereIn('document_type', [
                DocumentSeriesType::CreditNoteFactura->value,
                DocumentSeriesType::CreditNoteBoleta->value,
            ])
            ->where('status', '!=', InvoiceStatus::Cancelled->value)
            ->select([
                'related_invoice_id',
                DB::raw('SUM(total) as total_credited'),
            ])
            ->groupBy('related_invoice_id')
            ->get();

        $map = [];
        foreach ($rows as $row) {
            $relatedId = $row->getAttribute('related_invoice_id');
            $rawTotal = $row->getAttribute('total_credited');
            if (is_numeric($relatedId)) {
                $map[(int) $relatedId] = $this->calculator->roundTotal(is_scalar($rawTotal) ? (string) $rawTotal : '0.00');
            }
        }

        return $map;
    }

    /**
     * @param  list<int>  $invoiceIds
     * @return array<int, array{returned_total: string, credit_applied_total: string, refunded_total: string}>
     */
    private function invoiceReturnsMap(array $invoiceIds): array
    {
        $rows = InvoiceReturn::query()
            ->withoutBranchScope()
            ->whereIn('invoice_id', $invoiceIds)
            ->select([
                'invoice_id',
                DB::raw('SUM(total_amount) as returned_total'),
                DB::raw('SUM(credit_applied_amount) as credit_applied_total'),
                DB::raw('SUM(refund_amount) as refunded_total'),
            ])
            ->groupBy('invoice_id')
            ->get();

        $map = [];
        foreach ($rows as $row) {
            $rawReturned = $row->getAttribute('returned_total');
            $rawCredit = $row->getAttribute('credit_applied_total');
            $rawRefund = $row->getAttribute('refunded_total');
            $map[(int) $row->invoice_id] = [
                'returned_total' => $this->calculator->roundTotal(is_scalar($rawReturned) ? (string) $rawReturned : '0.00'),
                'credit_applied_total' => $this->calculator->roundTotal(is_scalar($rawCredit) ? (string) $rawCredit : '0.00'),
                'refunded_total' => $this->calculator->roundTotal(is_scalar($rawRefund) ? (string) $rawRefund : '0.00'),
            ];
        }

        return $map;
    }

    /**
     * @param  list<int>  $purchaseIds
     * @return array<int, string>
     */
    private function activePurchaseAllocationsMap(array $purchaseIds): array
    {
        $rows = PaymentAllocation::query()
            ->withoutBranchScope()
            ->join('payments', 'payments.id', '=', 'payment_allocations.payment_id')
            ->whereIn('payment_allocations.purchase_id', $purchaseIds)
            ->where('payments.status', PaymentStatus::Active->value)
            ->where('payments.direction', PaymentDirection::Out->value)
            ->select([
                'payment_allocations.purchase_id',
                DB::raw('SUM(payment_allocations.amount) as total_paid'),
            ])
            ->groupBy('payment_allocations.purchase_id')
            ->get();

        $map = [];
        foreach ($rows as $row) {
            $raw = $row->getAttribute('total_paid');
            $purchaseId = $row->getAttribute('purchase_id');
            if (is_numeric($purchaseId)) {
                $map[(int) $purchaseId] = $this->calculator->roundTotal(is_scalar($raw) ? (string) $raw : '0.00');
            }
        }

        return $map;
    }

    /**
     * @param  list<int>  $purchaseIds
     * @return array<int, string>
     */
    private function purchaseReturnsMap(array $purchaseIds): array
    {
        $rows = PurchaseReturn::query()
            ->withoutBranchScope()
            ->whereIn('purchase_id', $purchaseIds)
            ->select([
                'purchase_id',
                DB::raw('SUM(return_total_pen) as returned_total'),
            ])
            ->groupBy('purchase_id')
            ->get();

        $map = [];
        foreach ($rows as $row) {
            $raw = $row->getAttribute('returned_total');
            $map[(int) $row->purchase_id] = $this->calculator->roundTotal(is_scalar($raw) ? (string) $raw : '0.00');
        }

        return $map;
    }
}
