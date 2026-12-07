<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\DocumentSeriesType;
use App\Models\Branch;
use App\Models\DocumentSeries;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DocumentSeries>
 */
class DocumentSeriesFactory extends Factory
{
    protected $model = DocumentSeries::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'document_type' => DocumentSeriesType::Boleta,
            'series' => 'B'.fake()->unique()->numerify('###'),
            'current_number' => 0,
            'padding_length' => 8,
            'is_default' => true,
            'is_active' => true,
        ];
    }
}
