<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\InvoiceItem;
use App\Models\InvoiceReturn;
use App\Models\InvoiceReturnItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InvoiceReturnItem>
 */
class InvoiceReturnItemFactory extends Factory
{
    protected $model = InvoiceReturnItem::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'branch_id' => null,
            'invoice_return_id' => InvoiceReturn::factory(),
            'invoice_item_id' => InvoiceItem::factory(),
            'product_id' => null,
            'stock_movement_id' => null,
            'quantity' => '1.0000',
            'unit_price' => '28.0000',
            'line_total' => '28.00',
            'cost_price_snapshot' => '18.5000',
        ];
    }
}
