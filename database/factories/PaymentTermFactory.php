<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\PaymentTerm;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PaymentTerm>
 */
class PaymentTermFactory extends Factory
{
    protected $model = PaymentTerm::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 'TERM-'.strtoupper(fake()->unique()->bothify('??##')),
            'name' => 'Crédito 15 días',
            'days' => 15,
            'is_default' => false,
            'is_active' => true,
        ];
    }
}
