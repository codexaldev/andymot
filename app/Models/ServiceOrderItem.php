<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ServiceOrderItemApprovalStatus;
use App\Enums\ServiceOrderItemType;
use App\Enums\SunatUnitCode;
use App\Enums\TaxAffectation;
use Carbon\CarbonInterface;
use Database\Factories\ServiceOrderItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Branch-isolated service order item inheriting and validating parent service order branch_id (R-BR-01).
 *
 * @property int $id
 * @property int $branch_id
 * @property int $service_order_id
 * @property int|null $maintenance_kit_id
 * @property ServiceOrderItemType $item_type
 * @property ServiceOrderItemApprovalStatus $approval_status
 * @property int|null $product_id
 * @property int|null $service_id
 * @property int|null $employee_id
 * @property int|null $stock_reservation_id
 * @property string $description
 * @property SunatUnitCode $sunat_unit_code
 * @property TaxAffectation $tax_affectation
 * @property string $quantity
 * @property string $unit_price
 * @property string $discount_percent
 * @property string $discount_amount
 * @property string $line_total
 * @property string $client_amount
 * @property string $internal_cost
 * @property string|null $cost_price_snapshot
 * @property bool $is_warranty_covered
 * @property int|null $approved_by
 * @property CarbonInterface|null $approved_at
 * @property string|null $notes
 * @property int $sort_order
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Branch $branch
 * @property-read ServiceOrder $serviceOrder
 * @property-read MaintenanceKit|null $maintenanceKit
 * @property-read Product|null $product
 * @property-read Service|null $service
 * @property-read Employee|null $employee
 * @property-read StockReservation|null $stockReservation
 * @property-read User|null $approver
 */
#[Fillable([
    'branch_id',
    'service_order_id',
    'maintenance_kit_id',
    'item_type',
    'approval_status',
    'product_id',
    'service_id',
    'employee_id',
    'stock_reservation_id',
    'description',
    'sunat_unit_code',
    'tax_affectation',
    'quantity',
    'unit_price',
    'discount_percent',
    'discount_amount',
    'line_total',
    'client_amount',
    'internal_cost',
    'cost_price_snapshot',
    'is_warranty_covered',
    'approved_by',
    'approved_at',
    'notes',
    'sort_order',
])]
class ServiceOrderItem extends BranchScopedModel
{
    /** @use HasFactory<ServiceOrderItemFactory> */
    use HasFactory;

    /**
     * Resolve without BranchScope so ServiceOrderPolicy explicitly returns 403 on cross-branch attempts.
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
        static::creating(static function (self $item): void {
            $parent = ServiceOrder::query()
                ->withoutBranchScope()
                ->select(['id', 'branch_id'])
                ->find($item->service_order_id);

            if ($parent instanceof ServiceOrder) {
                if (! is_numeric($item->getAttribute('branch_id'))) {
                    $item->branch_id = $parent->branch_id;
                }

                $item->assertSameBranch($parent->branch_id);
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'item_type' => ServiceOrderItemType::class,
            'approval_status' => ServiceOrderItemApprovalStatus::class,
            'sunat_unit_code' => SunatUnitCode::class,
            'tax_affectation' => TaxAffectation::class,
            'quantity' => 'decimal:4',
            'unit_price' => 'decimal:4',
            'discount_percent' => 'decimal:4',
            'discount_amount' => 'decimal:2',
            'line_total' => 'decimal:2',
            'client_amount' => 'decimal:2',
            'internal_cost' => 'decimal:4',
            'cost_price_snapshot' => 'decimal:4',
            'is_warranty_covered' => 'boolean',
            'approved_at' => 'datetime',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<ServiceOrder, $this>
     */
    public function serviceOrder(): BelongsTo
    {
        return $this->belongsTo(ServiceOrder::class);
    }

    /**
     * @return BelongsTo<MaintenanceKit, $this>
     */
    public function maintenanceKit(): BelongsTo
    {
        return $this->belongsTo(MaintenanceKit::class);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<Service, $this>
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return BelongsTo<StockReservation, $this>
     */
    public function stockReservation(): BelongsTo
    {
        return $this->belongsTo(StockReservation::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
