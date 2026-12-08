<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\YapeAccountProvider;
use App\Models\YapeAccount;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<YapeAccount>
 */
class YapeAccountFactory extends Factory
{
    protected $model = YapeAccount::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'provider' => YapeAccountProvider::Yape,
            'alias' => 'Cuenta Caja '.fake()->word(),
            'phone_number' => '9'.fake()->numerify('########'),
            'holder_name' => fake()->name(),
            'is_active' => true,
        ];
    }
}
