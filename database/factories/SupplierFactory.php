<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Supplier;
use App\Support\Validation\PeruvianRucValidator;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Supplier>
 */
class SupplierFactory extends Factory
{
    protected $model = Supplier::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $firstTen = '20'.fake()->unique()->numerify('########');
        $ruc = $firstTen.PeruvianRucValidator::calculateCheckDigit($firstTen);

        return [
            'ruc' => $ruc,
            'business_name' => fake()->company().' S.A.C.',
            'trade_name' => fake()->company(),
            'contact_name' => fake()->name(),
            'phone' => '+519'.fake()->numerify('########'),
            'email' => fake()->unique()->companyEmail(),
            'address' => fake()->streetAddress().', Lima',
            'notes' => null,
            'is_active' => true,
        ];
    }
}
