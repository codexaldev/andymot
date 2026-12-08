<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CurrencyCode;
use App\Enums\PaymentDirection;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PaymentTargetType;
use App\Exceptions\PaymentException;
use Carbon\CarbonInterface;
use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Branch-isolated immutable payment record (voidable only with audited reason; R-BR-01 / CA-08A-01..02).
 *
 * @property int $id
 * @property int $branch_id
 * @property string $payment_code
 * @property PaymentDirection $direction
 * @property PaymentTargetType $target_type
 * @property int|null $client_id
 * @property int|null $supplier_id
 * @property int|null $service_order_id
 * @property PaymentMethod $payment_method
 * @property int|null $bank_id
 * @property int|null $yape_account_id
 * @property CurrencyCode $currency_code
 * @property string $exchange_rate
 * @property string $amount
 * @property string $amount_pen
 * @property string|null $reference_number
 * @property CarbonInterface $paid_at
 * @property PaymentStatus $status
 * @property int|null $voided_by
 * @property CarbonInterface|null $voided_at
 * @property string|null $void_reason
 * @property int $recorded_by
 * @property string|null $notes
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Branch $branch
 * @property-read Client|null $client
 * @property-read Supplier|null $supplier
 * @property-read ServiceOrder|null $serviceOrder
 * @property-read Bank|null $bank
 * @property-read YapeAccount|null $yapeAccount
 * @property-read User $recorder
 * @property-read User|null $voider
 * @property-read Collection<int, PaymentAllocation> $allocations
 */
#[Fillable([
    'branch_id',
    'payment_code',
    'direction',
    'target_type',
    'client_id',
    'supplier_id',
    'service_order_id',
    'payment_method',
    'bank_id',
    'yape_account_id',
    'currency_code',
    'exchange_rate',
    'amount',
    'amount_pen',
    'reference_number',
    'paid_at',
    'status',
    'voided_by',
    'voided_at',
    'void_reason',
    'recorded_by',
    'notes',
])]
class Payment extends BranchScopedModel
{
    /** @use HasFactory<PaymentFactory> */
    use HasFactory, LogsActivity;

    /** @var list<string> */
    private const array VOID_MUTABLE_COLUMNS = [
        'status',
        'voided_by',
        'voided_at',
        'void_reason',
        'updated_at',
    ];

    /**
     * Resolve without BranchScope so PaymentPolicy explicitly returns 403 Forbidden on cross-branch attempts.
     *
     * @param  mixed  $value
     * @param  string|null  $field
     */
    public function resolveRouteBinding($value, $field = null): ?Model
    {
        return static::query()
            ->withoutBranchScope()
            ->where($field ?? $this->getRouteKeyName(), $value)
            ->first();
    }

    protected static function booted(): void
    {
        static::updating(static function (self $payment): void {
            $originalStatus = $payment->getRawOriginal('status');

            if ($originalStatus !== PaymentStatus::Active->value) {
                throw PaymentException::immutablePayment($payment->payment_code);
            }

            $dirtyKeys = array_keys($payment->getDirty());
            $forbidden = array_diff($dirtyKeys, self::VOID_MUTABLE_COLUMNS);

            if ($forbidden !== [] || $payment->status !== PaymentStatus::Voided) {
                throw PaymentException::immutablePayment($payment->payment_code);
            }
        });

        static::deleting(static function (self $payment): never {
            throw PaymentException::immutablePayment($payment->payment_code);
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'direction' => PaymentDirection::class,
            'target_type' => PaymentTargetType::class,
            'payment_method' => PaymentMethod::class,
            'currency_code' => CurrencyCode::class,
            'exchange_rate' => 'decimal:4',
            'amount' => 'decimal:2',
            'amount_pen' => 'decimal:2',
            'paid_at' => 'datetime',
            'status' => PaymentStatus::class,
            'voided_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('payments')
            ->logOnly([
                'payment_code',
                'direction',
                'target_type',
                'payment_method',
                'amount_pen',
                'status',
                'void_reason',
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * @return BelongsTo<ServiceOrder, $this>
     */
    public function serviceOrder(): BelongsTo
    {
        return $this->belongsTo(ServiceOrder::class);
    }

    /**
     * @return BelongsTo<Bank, $this>
     */
    public function bank(): BelongsTo
    {
        return $this->belongsTo(Bank::class);
    }

    /**
     * @return BelongsTo<YapeAccount, $this>
     */
    public function yapeAccount(): BelongsTo
    {
        return $this->belongsTo(YapeAccount::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    /**
     * @return HasMany<PaymentAllocation, $this>
     */
    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class)->orderBy('id');
    }
}
