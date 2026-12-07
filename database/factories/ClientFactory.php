<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\DocumentType;
use App\Models\Client;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Client>
 */
class ClientFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'document_type' => DocumentType::Dni,
            'document_number' => fake()->unique()->numerify('########'),
            'full_name' => fake()->name(),
            'phone_whatsapp' => '+519'.fake()->numerify('########'),
            'address' => fake()->streetAddress(),
            'email' => fake()->unique()->safeEmail(),
            'notes' => null,
            'whatsapp_operational_consent' => true,
            'whatsapp_marketing_consent' => false,
            'consent_recorded_at' => now(),
            'is_active' => true,
            'is_anonymized' => false,
            'anonymized_at' => null,
        ];
    }
}
