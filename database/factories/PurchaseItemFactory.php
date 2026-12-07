<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\TaxAffectation;
use App\Models\Branch;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PurchaseItem>
 */
class PurchaseItemFactory extends Factory
{
    protected $model = PurchaseItem::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'purchase_id' => Purchase::factory(),
            'product_id' => Product::factory(),
            'quantity' => '5.0000',
            'unit_cost' => '20.0000',
            'unit_cost_pen' => '20.0000',
            'tax_affectation' => TaxAffectation::Taxed,
            'line_subtotal' => '100.00',
            'line_tax' => '18.00',
            'line_total' => '118.00',
        ];
    }
}
