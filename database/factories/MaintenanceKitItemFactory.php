<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ServiceOrderItemType;
use App\Models\MaintenanceKit;
use App\Models\MaintenanceKitItem;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MaintenanceKitItem>
 */
class MaintenanceKitItemFactory extends Factory
{
    protected $model = MaintenanceKitItem::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'maintenance_kit_id' => MaintenanceKit::factory(),
            'item_type' => ServiceOrderItemType::PartStock,
            'product_id' => Product::factory(),
            'service_id' => null,
            'description' => null,
            'quantity' => '1.0000',
            'sort_order' => 1,
        ];
    }
}
