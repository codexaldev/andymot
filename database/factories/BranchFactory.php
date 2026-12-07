<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Branch;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Branch>
 */
class BranchFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->lexify('SUC-???')),
            'name' => 'Sucursal '.fake()->city(),
            'address' => fake()->streetAddress(),
            'fiscal_address' => fake()->streetAddress(),
            'ubigeo' => '150101',
            'sunat_establishment_code' => '0001',
            'phone' => '+51 999 111 222',
            'is_main' => false,
            'is_active' => true,
        ];
    }

    public function main(): static
    {
        return $this->state(fn (array $attributes): array => [
            'code' => 'SUC-01',
            'name' => 'Sede Principal',
            'sunat_establishment_code' => '0000',
            'is_main' => true,
            'is_active' => true,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_active' => false,
            'is_main' => false,
        ]);
    }
}
