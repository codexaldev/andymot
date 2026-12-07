<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BranchStock>
 */
class BranchStockFactory extends Factory
{
    protected $model = BranchStock::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'product_id' => Product::factory(),
            'physical_stock' => '10.0000',
            'reserved_stock' => '0.0000',
            'average_cost' => '20.0000',
            'min_stock' => '3.0000',
            'bin_location' => 'A1-01',
        ];
    }
}
