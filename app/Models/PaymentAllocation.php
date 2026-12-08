<?php

declare(strict_types=1);

namespace App\Models;

use App\Exceptions\PaymentException;
use Carbon\CarbonInterface;
use Database\Factories\PaymentAllocationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Branch-isolated immutable allocation linking a Payment to an Invoice or Purchase of the SAME branch (CA-08A-01..02).
 *
 * @property int $id
 * @property int $branch_id
 * @property int $payment_id
 * @property int|null $invoice_id
 * @property int|null $purchase_id
 * @property string $amount
 * @property int $allocated_by
 * @property CarbonInterface $allocated_at
 * @property string|null $notes
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Branch $branch
 * @property-read Payment $payment
 * @property-read Invoice|null $invoice
 * @property-read Purchase|null $purchase
 * @property-read User $allocator
 */
#[Fillable([
    'branch_id',
    'payment_id',
    'invoice_id',
    'purchase_id',
    'amount',
    'allocated_by',
    'allocated_at',
    'notes',
])]
class PaymentAllocation extends BranchScopedModel
{
    /** @use HasFactory<PaymentAllocationFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::creating(static function (self $allocation): void {
            $payment = Payment::query()
                ->withoutBranchScope()
                ->select(['id', 'branch_id'])
                ->find($allocation->payment_id);

            if ($payment instanceof Payment) {
                if (! is_numeric($allocation->getAttribute('branch_id'))) {
                    $allocation->branch_id = $payment->branch_id;
                }

                if ($allocation->branch_id !== $payment->branch_id) {
                    throw PaymentException::crossBranchAllocation();
                }
            }

            if ($allocation->invoice_id !== null) {
                $invoice = Invoice::query()
                    ->withoutBranchScope()
                    ->select(['id', 'branch_id'])
                    ->find($allocation->invoice_id);

                if ($invoice instanceof Invoice && $invoice->branch_id !== $allocation->branch_id) {
                    throw PaymentException::crossBranchAllocation();
                }
            }

            if ($allocation->purchase_id !== null) {
                $purchase = Purchase::query()
                    ->withoutBranchScope()
                    ->select(['id', 'branch_id'])
                    ->find($allocation->purchase_id);

                if ($purchase instanceof Purchase && $purchase->branch_id !== $allocation->branch_id) {
                    throw PaymentException::crossBranchAllocation();
                }
            }
        });

        static::updating(static function (self $allocation): never {
            throw PaymentException::immutableAllocation($allocation->id);
        });

        static::deleting(static function (self $allocation): never {
            throw PaymentException::immutableAllocation($allocation->id);
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'allocated_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /**
     * @return BelongsTo<Purchase, $this>
     */
    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function allocator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'allocated_by');
    }
}
