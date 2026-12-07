<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\FuelType;
use App\Models\Client;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Vehicle>
 */
class VehicleFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'plate' => strtoupper(fake()->unique()->bothify('?#-####')),
            'vin' => strtoupper(fake()->unique()->bothify('MD2A45AZ?R#######')),
            'engine_number' => strtoupper(fake()->unique()->bothify('AZZW####??')),
            'municipal_code' => null,
            'brand' => 'Bajaj',
            'model' => 'Torito RE 4T',
            'year' => 2024,
            'color' => 'Azul',
            'engine_displacement_cc' => 199,
            'fuel_type' => FuelType::DualLpg,
            'current_odometer_km' => 12500,
            'current_owner_id' => Client::factory(),
            'notes' => null,
            'is_active' => true,
        ];
    }

    public function withoutPlate(): static
    {
        return $this->state(fn (array $attributes): array => [
            'plate' => null,
        ]);
    }
}
