<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CurrencyCode;
use App\Enums\DocumentSeriesType;
use App\Enums\DocumentType;
use App\Enums\InvoiceElectronicStatus;
use App\Enums\InvoiceOrigin;
use App\Enums\InvoicePaymentStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentCondition;
use App\Enums\PriceTier;
use App\Enums\TaxRegime;
use App\Exceptions\InvoiceException;
use Carbon\CarbonInterface;
use Database\Factories\InvoiceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Branch-isolated immutable fiscal/commercial invoice with 3 independent states (R-BR-01 / R-TAX-03..04 / CA-07-02).
 *
 * @property int $id
 * @property int $branch_id
 * @property int|null $service_order_id
 * @property int|null $related_invoice_id
 * @property string|null $sunat_note_reason_code
 * @property string|null $sunat_note_reason_description
 * @property InvoiceOrigin $origin
 * @property int|null $active_service_order_id
 * @property int $document_series_id
 * @property DocumentSeriesType $document_type
 * @property string $series
 * @property int $correlative
 * @property string $full_number
 * @property string|null $idempotency_key
 * @property int|null $client_id
 * @property DocumentType $client_document_type
 * @property string $client_document_number
 * @property string $client_name
 * @property string|null $client_address
 * @property InvoiceStatus $status
 * @property InvoicePaymentStatus $payment_status
 * @property InvoiceElectronicStatus $electronic_status
 * @property PaymentCondition $payment_condition
 * @property int|null $payment_term_id
 * @property CarbonInterface|null $due_date
 * @property TaxRegime $tax_regime_snapshot
 * @property CurrencyCode $currency_code
 * @property PriceTier $price_tier
 * @property string $exchange_rate
 * @property string $tax_rate_percent
 * @property string $taxable_amount
 * @property string $exempt_amount
 * @property string $unaffected_amount
 * @property string $discount_total
 * @property string $subtotal
 * @property string $tax_amount
 * @property string $total
 * @property string $internal_cost_total
 * @property string $paid_amount
 * @property string $balance_due
 * @property int $issued_by
 * @property CarbonInterface $issued_at
 * @property CarbonInterface|null $cancelled_at
 * @property string|null $cancellation_reason
 * @property string|null $notes
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Branch $branch
 * @property-read ServiceOrder|null $serviceOrder
 * @property-read Invoice|null $relatedInvoice
 * @property-read DocumentSeries $documentSeries
 * @property-read Client|null $client
 * @property-read PaymentTerm|null $paymentTerm
 * @property-read User $issuer
 * @property-read ElectronicDocument|null $electronicDocument
 * @property-read Collection<int, Invoice> $childNotes
 * @property-read Collection<int, ElectronicVoidRequest> $voidRequests
 * @property-read Collection<int, InvoiceItem> $items
 * @property-read Collection<int, PaymentAllocation> $allocations
 * @property-read Collection<int, InvoiceReturn> $returns
 */
#[Fillable([
    'branch_id',
    'service_order_id',
    'related_invoice_id',
    'sunat_note_reason_code',
    'sunat_note_reason_description',
    'origin',
    'document_series_id',
    'document_type',
    'series',
    'correlative',
    'full_number',
    'idempotency_key',
    'client_id',
    'client_document_type',
    'client_document_number',
    'client_name',
    'client_address',
    'status',
    'payment_status',
    'electronic_status',
    'payment_condition',
    'payment_term_id',
    'due_date',
    'tax_regime_snapshot',
    'currency_code',
    'price_tier',
    'exchange_rate',
    'tax_rate_percent',
    'taxable_amount',
    'exempt_amount',
    'unaffected_amount',
    'discount_total',
    'subtotal',
    'tax_amount',
    'total',
    'internal_cost_total',
    'paid_amount',
    'balance_due',
    'issued_by',
    'issued_at',
    'cancelled_at',
    'cancellation_reason',
    'notes',
])]
class Invoice extends BranchScopedModel
{
    /** @use HasFactory<InvoiceFactory> */
    use HasFactory, LogsActivity;

    /**
     * Columns that may legitimately transition after issuance (SUNAT electronic status or formal cancellation).
     * Payment status and balances are strictly derived from payment_allocations without mutating the invoice row (R-TAX-03 / CA-08A-02).
     *
     * @var list<string>
     */
    private const array MUTABLE_AFTER_ISSUANCE = [
        'status',
        'electronic_status',
        'cancelled_at',
        'cancellation_reason',
        'updated_at',
    ];

    /**
     * Resolve without BranchScope so InvoicePolicy explicitly returns 403 Forbidden on cross-branch access.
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
        static::updating(static function (self $invoice): void {
            $originalStatus = $invoice->getRawOriginal('status');

            if ($originalStatus !== InvoiceStatus::Draft->value) {
                $dirtyKeys = array_keys($invoice->getDirty());
                $forbidden = array_diff($dirtyKeys, self::MUTABLE_AFTER_ISSUANCE);

                if ($forbidden !== []) {
                    throw InvoiceException::immutableDocument($invoice->full_number);
                }

                // Only allow commercial status transition issued -> cancelled (never reverting or altering cancelled).
                if ($invoice->isDirty('status')) {
                    $nextStatus = $invoice->status;
                    if ($originalStatus !== InvoiceStatus::Issued->value || $nextStatus !== InvoiceStatus::Cancelled) {
                        throw InvoiceException::immutableDocument($invoice->full_number);
                    }
                }
            }
        });

        static::deleting(static function (self $invoice): never {
            throw InvoiceException::immutableDocument($invoice->full_number);
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'origin' => InvoiceOrigin::class,
            'document_type' => DocumentSeriesType::class,
            'correlative' => 'integer',
            'client_document_type' => DocumentType::class,
            'status' => InvoiceStatus::class,
            'payment_status' => InvoicePaymentStatus::class,
            'electronic_status' => InvoiceElectronicStatus::class,
            'payment_condition' => PaymentCondition::class,
            'due_date' => 'date',
            'tax_regime_snapshot' => TaxRegime::class,
            'currency_code' => CurrencyCode::class,
            'price_tier' => PriceTier::class,
            'exchange_rate' => 'decimal:4',
            'tax_rate_percent' => 'decimal:4',
            'taxable_amount' => 'decimal:2',
            'exempt_amount' => 'decimal:2',
            'unaffected_amount' => 'decimal:2',
            'discount_total' => 'decimal:2',
            'subtotal' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'total' => 'decimal:2',
            'internal_cost_total' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'balance_due' => 'decimal:2',
            'issued_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('invoices')
            ->logOnly([
                'full_number',
                'document_type',
                'status',
                'payment_status',
                'electronic_status',
                'total',
                'paid_amount',
                'balance_due',
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    /**
     * @return BelongsTo<ServiceOrder, $this>
     */
    public function serviceOrder(): BelongsTo
    {
        return $this->belongsTo(ServiceOrder::class);
    }

    /**
     * @return BelongsTo<DocumentSeries, $this>
     */
    public function documentSeries(): BelongsTo
    {
        return $this->belongsTo(DocumentSeries::class);
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    /**
     * @return BelongsTo<PaymentTerm, $this>
     */
    public function paymentTerm(): BelongsTo
    {
        return $this->belongsTo(PaymentTerm::class);
    }

    /**
     * @return HasMany<InvoiceItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasMany<PaymentAllocation, $this>
     */
    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class)->orderBy('allocated_at')->orderBy('id');
    }

    /**
     * @return HasMany<InvoiceReturn, $this>
     */
    public function returns(): HasMany
    {
        return $this->hasMany(InvoiceReturn::class)->orderByDesc('returned_at')->orderByDesc('id');
    }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function relatedInvoice(): BelongsTo
    {
        return $this->belongsTo(self::class, 'related_invoice_id');
    }

    /**
     * @return HasMany<Invoice, $this>
     */
    public function childNotes(): HasMany
    {
        return $this->hasMany(self::class, 'related_invoice_id')->orderByDesc('issued_at')->orderByDesc('id');
    }

    /**
     * @return HasOne<ElectronicDocument, $this>
     */
    public function electronicDocument(): HasOne
    {
        return $this->hasOne(ElectronicDocument::class);
    }

    /**
     * @return HasMany<ElectronicVoidRequest, $this>
     */
    public function voidRequests(): HasMany
    {
        return $this->hasMany(ElectronicVoidRequest::class)->orderByDesc('requested_at')->orderByDesc('id');
    }
}
