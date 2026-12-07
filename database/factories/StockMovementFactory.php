<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\StockMovementType;
use App\Models\Branch;
use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StockMovement>
 */
class StockMovementFactory extends Factory
{
    protected $model = StockMovement::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'product_id' => Product::factory(),
            'stock_reservation_id' => null,
            'movement_type' => StockMovementType::DirectIn,
            'quantity' => '5.0000',
            'unit_cost' => '20.0000',
            'total_cost' => '100.0000',
            'stock_before' => '0.0000',
            'stock_after' => '5.0000',
            'avg_cost_before' => '0.0000',
            'avg_cost_after' => '20.0000',
            'movement_date' => now(),
            'document_date' => now()->toDateString(),
            'reference_type' => null,
            'reference_id' => null,
            'user_id' => null,
            'notes' => 'Movimiento inicial de prueba',
        ];
    }
}
