<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\CommissionType;
use App\Enums\DocumentType;
use App\Enums\MechanicSpecialty;
use App\Models\Branch;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Employee>
 */
class EmployeeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'user_id' => null,
            'document_type' => DocumentType::Dni,
            'document_number' => fake()->unique()->numerify('########'),
            'full_name' => fake()->name(),
            'phone' => '+519'.fake()->numerify('########'),
            'specialty' => MechanicSpecialty::General,
            'commission_type' => CommissionType::PercentageLabor,
            'commission_value' => '25.0000',
            'is_active' => true,
        ];
    }

    public function forBranch(Branch $branch): static
    {
        return $this->state(fn (array $attributes): array => [
            'branch_id' => $branch->id,
        ]);
    }
}
