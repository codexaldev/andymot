<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ServiceOrderItemApprovalStatus;
use App\Enums\ServiceOrderItemType;
use App\Enums\SunatUnitCode;
use App\Enums\TaxAffectation;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ServiceOrderItem>
 */
class ServiceOrderItemFactory extends Factory
{
    protected $model = ServiceOrderItem::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'branch_id' => null,
            'service_order_id' => ServiceOrder::factory(),
            'maintenance_kit_id' => null,
            'item_type' => ServiceOrderItemType::Labor,
            'approval_status' => ServiceOrderItemApprovalStatus::Approved,
            'product_id' => null,
            'service_id' => null,
            'employee_id' => null,
            'stock_reservation_id' => null,
            'description' => 'Servicio de regulación y ajuste Bajaj 3 ruedas',
            'sunat_unit_code' => SunatUnitCode::Zz,
            'tax_affectation' => TaxAffectation::Taxed,
            'quantity' => '1.0000',
            'unit_price' => '45.0000',
            'discount_percent' => '0.0000',
            'discount_amount' => '0.00',
            'line_total' => '45.00',
            'client_amount' => '45.00',
            'internal_cost' => '0.0000',
            'cost_price_snapshot' => null,
            'is_warranty_covered' => false,
            'approved_by' => null,
            'approved_at' => now(),
            'notes' => null,
            'sort_order' => 1,
        ];
    }
}
