<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ServiceOrderItemType;
use App\Enums\SunatUnitCode;
use App\Enums\TaxAffectation;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InvoiceItem>
 */
class InvoiceItemFactory extends Factory
{
    protected $model = InvoiceItem::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'branch_id' => null,
            'invoice_id' => Invoice::factory(),
            'service_order_item_id' => null,
            'item_type' => ServiceOrderItemType::Labor,
            'product_id' => null,
            'service_id' => null,
            'employee_id' => null,
            'code' => 'SRV-MANT-5K',
            'description' => 'Mantenimiento preventivo Bajaj 3 ruedas',
            'sunat_unit_code' => SunatUnitCode::Zz,
            'tax_affectation' => TaxAffectation::Taxed,
            'quantity' => '1.0000',
            'unit_price' => '100.0000',
            'unit_base' => '84.745763',
            'discount_percent' => '0.0000',
            'discount_amount' => '0.00',
            'line_subtotal' => '84.75',
            'line_tax' => '15.25',
            'line_total' => '100.00',
            'cost_price_snapshot' => null,
            'internal_cost' => '0.0000',
            'is_warranty_covered' => false,
            'sort_order' => 1,
        ];
    }
}
