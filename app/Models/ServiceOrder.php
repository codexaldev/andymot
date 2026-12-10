<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\FuelLevel;
use App\Enums\InvoiceStatus;
use App\Enums\ServiceOrderPayerType;
use App\Enums\ServiceOrderServiceType;
use App\Enums\ServiceOrderStatus;
use Carbon\CarbonInterface;
use Database\Factories\ServiceOrderFactory;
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
 * Branch-isolated Bajaj 3-wheel workshop service order (R-ARCH-03 / R-BR-01).
 *
 * @property int $id
 * @property int $branch_id
 * @property int|null $document_series_id
 * @property string $order_code
 * @property int $client_id
 * @property int $vehicle_id
 * @property int|null $lead_employee_id
 * @property int $created_by
 * @property string|null $driver_name
 * @property string|null $driver_phone
 * @property ServiceOrderServiceType $service_type
 * @property ServiceOrderPayerType $payer_type
 * @property int $mileage
 * @property FuelLevel $fuel_level
 * @property FuelLevel|null $gas_level
 * @property string $reported_issue
 * @property string|null $diagnosis_notes
 * @property ServiceOrderStatus $status
 * @property string|null $cancellation_reason
 * @property int $lock_version
 * @property CarbonInterface $received_at
 * @property CarbonInterface $recorded_at
 * @property CarbonInterface|null $sent_to_sales_at
 * @property string|null $manual_ticket_number
 * @property bool $is_contingency
 * @property CarbonInterface|null $estimated_delivery_at
 * @property CarbonInterface|null $delivered_at
 * @property CarbonInterface|null $closed_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Branch $branch
 * @property-read DocumentSeries|null $documentSeries
 * @property-read Client $client
 * @property-read Vehicle $vehicle
 * @property-read Employee|null $leadEmployee
 * @property-read User $creator
 * @property-read ServiceOrderInspection|null $inspection
 * @property-read Collection<int, ServiceOrderInspectionPhoto> $photos
 * @property-read Collection<int, ServiceOrderStatusLog> $statusLogs
 * @property-read Collection<int, ServiceOrderItem> $items
 * @property-read Collection<int, Invoice> $invoices
 * @property-read Invoice|null $activeInvoice
 * @property-read Collection<int, Payment> $advancePayments
 */
#[Fillable([
    'branch_id',
    'document_series_id',
    'order_code',
    'client_id',
    'vehicle_id',
    'lead_employee_id',
    'created_by',
    'driver_name',
    'driver_phone',
    'service_type',
    'payer_type',
    'mileage',
    'fuel_level',
    'gas_level',
    'reported_issue',
    'diagnosis_notes',
    'status',
    'cancellation_reason',
    'lock_version',
    'received_at',
    'recorded_at',
    'sent_to_sales_at',
    'manual_ticket_number',
    'is_contingency',
    'estimated_delivery_at',
    'delivered_at',
    'closed_at',
])]
class ServiceOrder extends BranchScopedModel
{
    /** @use HasFactory<ServiceOrderFactory> */
    use HasFactory, LogsActivity;

    /**
     * Resolve route bindings without BranchScope so ServiceOrderPolicy can explicitly return 403 Forbidden
     * when a user from another branch attempts to access this order or its private photos (CA-06-02).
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

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'service_type' => ServiceOrderServiceType::class,
            'payer_type' => ServiceOrderPayerType::class,
            'mileage' => 'integer',
            'fuel_level' => FuelLevel::class,
            'gas_level' => FuelLevel::class,
            'status' => ServiceOrderStatus::class,
            'lock_version' => 'integer',
            'received_at' => 'datetime',
            'recorded_at' => 'datetime',
            'sent_to_sales_at' => 'datetime',
            'is_contingency' => 'boolean',
            'estimated_delivery_at' => 'datetime',
            'delivered_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('service_orders')
            ->logOnly([
                'order_code',
                'lead_employee_id',
                'service_type',
                'payer_type',
                'mileage',
                'fuel_level',
                'gas_level',
                'status',
                'lock_version',
                'manual_ticket_number',
                'is_contingency',
                'estimated_delivery_at',
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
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
     * @return BelongsTo<Vehicle, $this>
     */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function leadEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'lead_employee_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasOne<ServiceOrderInspection, $this>
     */
    public function inspection(): HasOne
    {
        return $this->hasOne(ServiceOrderInspection::class);
    }

    /**
     * @return HasMany<ServiceOrderInspectionPhoto, $this>
     */
    public function photos(): HasMany
    {
        return $this->hasMany(ServiceOrderInspectionPhoto::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasMany<ServiceOrderStatusLog, $this>
     */
    public function statusLogs(): HasMany
    {
        return $this->hasMany(ServiceOrderStatusLog::class)->orderByDesc('changed_at')->orderByDesc('id');
    }

    /**
     * @return HasMany<ServiceOrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(ServiceOrderItem::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasMany<Invoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class)->orderByDesc('issued_at')->orderByDesc('id');
    }

    /**
     * @return HasOne<Invoice, $this>
     */
    public function activeInvoice(): HasOne
    {
        return $this->hasOne(Invoice::class)->where('status', '!=', InvoiceStatus::Cancelled->value);
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function advancePayments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('paid_at')->orderBy('id');
    }
}
