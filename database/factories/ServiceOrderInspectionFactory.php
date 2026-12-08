<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\InspectionItemStatus;
use App\Models\Branch;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderInspection;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ServiceOrderInspection>
 */
class ServiceOrderInspectionFactory extends Factory
{
    protected $model = ServiceOrderInspection::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'service_order_id' => ServiceOrder::factory(),
            'spare_tire' => InspectionItemStatus::Ok,
            'jack_and_wrench' => InspectionItemStatus::Ok,
            'canopy_roof' => InspectionItemStatus::Ok,
            'windshield' => InspectionItemStatus::Ok,
            'wiper' => InspectionItemStatus::Ok,
            'doors_curtains' => InspectionItemStatus::Ok,
            'mirrors' => InspectionItemStatus::Ok,
            'radio_speakers' => InspectionItemStatus::NotApplicable,
            'battery' => InspectionItemStatus::Ok,
            'gas_tank_valve' => InspectionItemStatus::Ok,
            'ownership_card_soat' => InspectionItemStatus::Ok,
            'exterior_condition_tags' => ['good_condition'],
            'exterior_notes' => null,
            'valuables_notes' => 'Sin objetos de valor declarados.',
            'inspected_by' => User::factory(),
            'inspected_at' => now(),
        ];
    }
}
