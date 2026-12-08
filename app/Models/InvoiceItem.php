<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ServiceOrderItemType;
use App\Enums\SunatUnitCode;
use App\Enums\TaxAffectation;
use App\Exceptions\InvoiceException;
use Carbon\CarbonInterface;
use Database\Factories\InvoiceItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Strictly immutable branch-isolated invoice line item with 6-decimal unit_base (R-FIN-02 / R-TAX-04).
 *
 * @property int $id
 * @property int $branch_id
 * @property int $invoice_id
 * @property int|null $service_order_item_id
 * @property ServiceOrderItemType $item_type
 * @property int|null $product_id
 * @property int|null $service_id
 * @property int|null $employee_id
 * @property string|null $code
 * @property string $description
 * @property SunatUnitCode $sunat_unit_code
 * @property TaxAffectation $tax_affectation
 * @property string $quantity
 * @property string $unit_price
 * @property string $unit_base
 * @property string $discount_percent
 * @property string $discount_amount
 * @property string $line_subtotal
 * @property string $line_tax
 * @property string $line_total
 * @property string|null $cost_price_snapshot
 * @property string $internal_cost
 * @property bool $is_warranty_covered
 * @property int $sort_order
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Branch $branch
 * @property-read Invoice $invoice
 * @property-read ServiceOrderItem|null $serviceOrderItem
 * @property-read Product|null $product
 * @property-read Service|null $service
 * @property-read Employee|null $employee
 */
#[Fillable([
    'branch_id',
    'invoice_id',
    'service_order_item_id',
    'item_type',
    'product_id',
    'service_id',
    'employee_id',
    'code',
    'description',
    'sunat_unit_code',
    'tax_affectation',
    'quantity',
    'unit_price',
    'unit_base',
    'discount_percent',
    'discount_amount',
    'line_subtotal',
    'line_tax',
    'line_total',
    'cost_price_snapshot',
    'internal_cost',
    'is_warranty_covered',
    'sort_order',
])]
class InvoiceItem extends BranchScopedModel
{
    /** @use HasFactory<InvoiceItemFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::creating(static function (self $item): void {
            $parent = Invoice::query()
                ->withoutBranchScope()
                ->select(['id', 'branch_id'])
                ->find($item->invoice_id);

            if ($parent instanceof Invoice) {
                if (! is_numeric($item->getAttribute('branch_id'))) {
                    $item->branch_id = $parent->branch_id;
                }

                $item->assertSameBranch($parent->branch_id);
            }
        });

        static::updating(static function (self $item): never {
            throw InvoiceException::immutableDocument('#'.$item->invoice_id);
        });

        static::deleting(static function (self $item): never {
            throw InvoiceException::immutableDocument('#'.$item->invoice_id);
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'item_type' => ServiceOrderItemType::class,
            'sunat_unit_code' => SunatUnitCode::class,
            'tax_affectation' => TaxAffectation::class,
            'quantity' => 'decimal:4',
            'unit_price' => 'decimal:4',
            'unit_base' => 'decimal:6',
            'discount_percent' => 'decimal:4',
            'discount_amount' => 'decimal:2',
            'line_subtotal' => 'decimal:2',
            'line_tax' => 'decimal:2',
            'line_total' => 'decimal:2',
            'cost_price_snapshot' => 'decimal:4',
            'internal_cost' => 'decimal:4',
            'is_warranty_covered' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /**
     * @return BelongsTo<ServiceOrderItem, $this>
     */
    public function serviceOrderItem(): BelongsTo
    {
        return $this->belongsTo(ServiceOrderItem::class);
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
}
