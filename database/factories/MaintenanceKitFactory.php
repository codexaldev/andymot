<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ServiceOrderServiceType;
use App\Models\MaintenanceKit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MaintenanceKit>
 */
class MaintenanceKitFactory extends Factory
{
    protected $model = MaintenanceKit::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 'KIT-'.strtoupper(fake()->unique()->bothify('??##')),
            'name' => 'Kit preventivo '.fake()->sentence(2),
            'description' => 'Combo de repuestos y mano de obra para mototaxi Bajaj 3 ruedas.',
            'service_type' => ServiceOrderServiceType::Preventive,
            'compatible_models' => ['Torito RE 4T', 'Maxima Z'],
            'recommended_interval_km' => 5000,
            'estimated_minutes' => 60,
            'is_active' => true,
        ];
    }
}
