<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Branch;
use App\Models\InventoryClosure;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InventoryClosure>
 */
class InventoryClosureFactory extends Factory
{
    protected $model = InventoryClosure::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'year' => 2026,
            'month' => 10,
            'closed_through_date' => '2026-10-31',
            'closed_by' => User::factory(),
            'closed_at' => now(),
            'notes' => 'Cierre mensual de prueba',
        ];
    }
}
