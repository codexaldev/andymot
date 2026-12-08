<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ServiceOrderItemType;
use Carbon\CarbonInterface;
use Database\Factories\MaintenanceKitItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Shared maintenance kit component item (no branch_id per R-BR-01).
 *
 * @property int $id
 * @property int $maintenance_kit_id
 * @property ServiceOrderItemType $item_type
 * @property int|null $product_id
 * @property int|null $service_id
 * @property string|null $description
 * @property string $quantity
 * @property int $sort_order
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read MaintenanceKit $kit
 * @property-read Product|null $product
 * @property-read Service|null $service
 */
#[Fillable([
    'maintenance_kit_id',
    'item_type',
    'product_id',
    'service_id',
    'description',
    'quantity',
    'sort_order',
])]
class MaintenanceKitItem extends Model
{
    /** @use HasFactory<MaintenanceKitItemFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'item_type' => ServiceOrderItemType::class,
            'quantity' => 'decimal:4',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<MaintenanceKit, $this>
     */
    public function kit(): BelongsTo
    {
        return $this->belongsTo(MaintenanceKit::class, 'maintenance_kit_id');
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
}
