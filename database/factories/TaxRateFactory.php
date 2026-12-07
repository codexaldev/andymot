<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\TaxRate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TaxRate>
 */
class TaxRateFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->lexify('TAX_????')),
            'name' => 'IGV 18%',
            'rate' => '18.0000',
            'sunat_code' => '1000',
            'is_default' => false,
            'is_active' => true,
        ];
    }

    public function defaultIgv(): static
    {
        return $this->state(fn (array $attributes): array => [
            'code' => 'IGV',
            'name' => 'IGV 18%',
            'rate' => '18.0000',
            'sunat_code' => '1000',
            'is_default' => true,
            'is_active' => true,
        ]);
    }
}
