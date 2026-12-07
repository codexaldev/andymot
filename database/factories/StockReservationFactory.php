<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\StockReservationStatus;
use App\Models\Branch;
use App\Models\Product;
use App\Models\StockReservation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StockReservation>
 */
class StockReservationFactory extends Factory
{
    protected $model = StockReservation::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'product_id' => Product::factory(),
            'quantity' => '2.0000',
            'status' => StockReservationStatus::Active,
            'reference_type' => 'service_order_item',
            'reference_id' => fake()->numberBetween(1, 9999),
            'idempotency_key' => null,
            'user_id' => null,
            'released_at' => null,
            'committed_at' => null,
            'notes' => null,
        ];
    }
}
