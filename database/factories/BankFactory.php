<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\CurrencyCode;
use App\Models\Bank;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Bank>
 */
class BankFactory extends Factory
{
    protected $model = Bank::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 'BNK-'.strtoupper(fake()->unique()->bothify('??##')),
            'name' => 'Banco '.fake()->company(),
            'short_name' => strtoupper(fake()->lexify('????')),
            'account_number' => fake()->numerify('###-########-#-##'),
            'cci' => fake()->numerify('####################'),
            'account_holder' => fake()->company(),
            'currency_code' => CurrencyCode::Pen,
            'is_active' => true,
        ];
    }
}
