<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CurrencyCode;
use App\Enums\PaymentCondition;
use App\Enums\PurchaseDocumentType;
use Database\Factories\PurchaseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Branch-isolated supplier purchases driving Kardex purchase_in and CPP recalculation (R-BR-01 / R-TAX-02).
 *
 * @property int $id
 * @property int $branch_id
 * @property int $supplier_id
 * @property PurchaseDocumentType $document_type
 * @property string $document_series
 * @property string $document_number
 * @property CurrencyCode $currency_code
 * @property string $exchange_rate
 * @property Carbon $issued_at
 * @property Carbon $received_at
 * @property PaymentCondition $payment_condition
 * @property Carbon|null $due_date
 * @property bool $is_tax_credit_eligible
 * @property string $subtotal
 * @property string $tax_amount
 * @property string $total
 * @property string $total_pen
 * @property string $status
 * @property int $user_id
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Branch $branch
 * @property-read Supplier $supplier
 * @property-read User $user
 * @property-read Collection<int, PurchaseItem> $items
 * @property-read Collection<int, PaymentAllocation> $allocations
 * @property-read Collection<int, PurchaseReturn> $returns
 */
#[Fillable([
    'branch_id',
    'supplier_id',
    'document_type',
    'document_series',
    'document_number',
    'currency_code',
    'exchange_rate',
    'issued_at',
    'received_at',
    'payment_condition',
    'due_date',
    'is_tax_credit_eligible',
    'subtotal',
    'tax_amount',
    'total',
    'total_pen',
    'status',
    'user_id',
    'notes',
])]
class Purchase extends BranchScopedModel
{
    /** @use HasFactory<PurchaseFactory> */
    use HasFactory, LogsActivity;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'document_type' => PurchaseDocumentType::class,
            'currency_code' => CurrencyCode::class,
            'exchange_rate' => 'decimal:4',
            'issued_at' => 'date',
            'received_at' => 'datetime',
            'payment_condition' => PaymentCondition::class,
            'due_date' => 'date',
            'is_tax_credit_eligible' => 'boolean',
            'subtotal' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'total' => 'decimal:2',
            'total_pen' => 'decimal:2',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('purchases')
            ->logOnly([
                'branch_id',
                'supplier_id',
                'document_type',
                'document_series',
                'document_number',
                'currency_code',
                'exchange_rate',
                'is_tax_credit_eligible',
                'total',
                'total_pen',
                'status',
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<PurchaseItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(PurchaseItem::class);
    }

    /**
     * @return HasMany<PaymentAllocation, $this>
     */
    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class)->orderBy('allocated_at')->orderBy('id');
    }

    /**
     * @return HasMany<PurchaseReturn, $this>
     */
    public function returns(): HasMany
    {
        return $this->hasMany(PurchaseReturn::class)->orderByDesc('returned_at')->orderByDesc('id');
    }

    public function fullDocumentNumber(): string
    {
        return "{$this->document_series}-{$this->document_number}";
    }
}
