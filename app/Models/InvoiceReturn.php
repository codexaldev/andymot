<?php

declare(strict_types=1);

namespace App\Models;

use App\Exceptions\ReturnException;
use Carbon\CarbonInterface;
use Database\Factories\InvoiceReturnFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Branch-isolated immutable customer return against an internal_sale_note (R-INV-04 #3 / CA-08A-03).
 *
 * @property int $id
 * @property int $branch_id
 * @property string $return_code
 * @property int $invoice_id
 * @property int $client_id
 * @property string $total_amount
 * @property string $credit_applied_amount
 * @property string $refund_amount
 * @property int|null $refund_payment_id
 * @property string $reason
 * @property int $returned_by
 * @property CarbonInterface $returned_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Branch $branch
 * @property-read Invoice $invoice
 * @property-read Client $client
 * @property-read Payment|null $refundPayment
 * @property-read User $returner
 * @property-read Collection<int, InvoiceReturnItem> $items
 */
#[Fillable([
    'branch_id',
    'return_code',
    'invoice_id',
    'client_id',
    'total_amount',
    'credit_applied_amount',
    'refund_amount',
    'refund_payment_id',
    'reason',
    'returned_by',
    'returned_at',
])]
class InvoiceReturn extends BranchScopedModel
{
    /** @use HasFactory<InvoiceReturnFactory> */
    use HasFactory, LogsActivity;

    protected static function booted(): void
    {
        static::creating(static function (self $return): void {
            $invoice = Invoice::query()
                ->withoutBranchScope()
                ->select(['id', 'branch_id'])
                ->find($return->invoice_id);

            if ($invoice instanceof Invoice) {
                if (! is_numeric($return->getAttribute('branch_id'))) {
                    $return->branch_id = $invoice->branch_id;
                }

                $return->assertSameBranch($invoice->branch_id);
            }
        });

        static::updating(static function (self $return): never {
            throw ReturnException::immutableReturn($return->return_code);
        });

        static::deleting(static function (self $return): never {
            throw ReturnException::immutableReturn($return->return_code);
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'total_amount' => 'decimal:2',
            'credit_applied_amount' => 'decimal:2',
            'refund_amount' => 'decimal:2',
            'returned_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('returns')
            ->logOnly([
                'return_code',
                'invoice_id',
                'total_amount',
                'credit_applied_amount',
                'refund_amount',
                'reason',
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * @return BelongsTo<Payment, $this>
     */
    public function refundPayment(): BelongsTo
    {
        return $this->belongsTo(Payment::class, 'refund_payment_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function returner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'returned_by');
    }

    /**
     * @return HasMany<InvoiceReturnItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(InvoiceReturnItem::class)->orderBy('id');
    }
}
