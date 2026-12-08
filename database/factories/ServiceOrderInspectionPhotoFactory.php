<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Branch;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderInspection;
use App\Models\ServiceOrderInspectionPhoto;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ServiceOrderInspectionPhoto>
 */
class ServiceOrderInspectionPhotoFactory extends Factory
{
    protected $model = ServiceOrderInspectionPhoto::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'service_order_id' => ServiceOrder::factory(),
            'inspection_id' => ServiceOrderInspection::factory(),
            'disk' => 'local',
            'path' => 'branch-1/service-orders/1/'.Str::uuid()->toString().'.jpg',
            'mime_type' => 'image/jpeg',
            'size_bytes' => 12400,
            'width' => 800,
            'height' => 600,
            'caption' => 'Vista frontal',
            'sort_order' => 1,
            'uploaded_by' => User::factory(),
        ];
    }
}
