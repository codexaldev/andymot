<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ServiceCategory;
use App\Enums\SunatUnitCode;
use App\Enums\TaxAffectation;
use App\Models\Service;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Service>
 */
class ServiceFactory extends Factory
{
    protected $model = Service::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 'SRV-'.strtoupper(fake()->unique()->bothify('??###')),
            'name' => 'Servicio '.fake()->sentence(3),
            'category' => ServiceCategory::Maintenance,
            'description' => fake()->sentence(),
            'sunat_unit_code' => SunatUnitCode::Zz,
            'tax_affectation' => TaxAffectation::Taxed,
            'base_price' => '50.0000',
            'estimated_minutes' => 45,
            'applies_detraction' => false,
            'is_active' => true,
        ];
    }
}
