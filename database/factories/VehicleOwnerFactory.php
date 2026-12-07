<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Client;
use App\Models\Vehicle;
use App\Models\VehicleOwner;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VehicleOwner>
 */
class VehicleOwnerFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'vehicle_id' => Vehicle::factory(),
            'client_id' => Client::factory(),
            'started_at' => now()->subMonths(3),
            'ended_at' => null,
            'is_current' => true,
            'notes' => 'Propietario registrado.',
        ];
    }
}
