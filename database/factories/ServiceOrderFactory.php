<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\FuelLevel;
use App\Enums\ServiceOrderPayerType;
use App\Enums\ServiceOrderServiceType;
use App\Enums\ServiceOrderStatus;
use App\Models\Branch;
use App\Models\Client;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ServiceOrder>
 */
class ServiceOrderFactory extends Factory
{
    protected $model = ServiceOrder::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $now = now();

        return [
            'branch_id' => Branch::factory(),
            'document_series_id' => null,
            'order_code' => 'OS01-'.str_pad((string) fake()->unique()->numberBetween(10000, 99999999), 8, '0', STR_PAD_LEFT),
            'client_id' => Client::factory(),
            'vehicle_id' => Vehicle::factory(),
            'lead_employee_id' => null,
            'created_by' => User::factory(),
            'driver_name' => null,
            'driver_phone' => null,
            'service_type' => ServiceOrderServiceType::Corrective,
            'payer_type' => ServiceOrderPayerType::Client,
            'mileage' => fake()->numberBetween(1000, 60000),
            'fuel_level' => FuelLevel::Half,
            'gas_level' => null,
            'reported_issue' => 'Revisión general de frenos y regulación de embrague.',
            'diagnosis_notes' => null,
            'status' => ServiceOrderStatus::Received,
            'cancellation_reason' => null,
            'lock_version' => 1,
            'received_at' => $now,
            'recorded_at' => $now,
            'manual_ticket_number' => null,
            'is_contingency' => false,
            'estimated_delivery_at' => $now->copy()->addHours(4),
            'delivered_at' => null,
            'closed_at' => null,
        ];
    }
}
