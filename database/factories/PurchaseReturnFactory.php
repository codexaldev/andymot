<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PurchaseReturn;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PurchaseReturn>
 */
class PurchaseReturnFactory extends Factory
{
    protected $model = PurchaseReturn::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'branch_id' => null,
            'purchase_id' => Purchase::factory(),
            'purchase_item_id' => PurchaseItem::factory(),
            'product_id' => Product::factory(),
            'stock_movement_id' => StockMovement::factory(),
            'quantity' => '1.0000',
            'unit_cost_pen' => '18.5000',
            'return_total_pen' => '18.50',
            'reason' => 'Repuesto con defecto de fábrica.',
            'returned_by' => User::factory(),
            'returned_at' => now(),
        ];
    }
}
