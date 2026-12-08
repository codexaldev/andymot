<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ServiceOrderStatus;
use App\Models\Branch;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderStatusLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ServiceOrderStatusLog>
 */
class ServiceOrderStatusLogFactory extends Factory
{
    protected $model = ServiceOrderStatusLog::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'service_order_id' => ServiceOrder::factory(),
            'from_status' => null,
            'to_status' => ServiceOrderStatus::Received,
            'reason' => 'Recepción inicial en taller.',
            'changed_by' => User::factory(),
            'changed_at' => now(),
        ];
    }
}
