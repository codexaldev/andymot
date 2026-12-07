<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\CurrencyCode;
use App\Enums\PaymentCondition;
use App\Enums\PurchaseDocumentType;
use App\Models\Branch;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Purchase>
 */
class PurchaseFactory extends Factory
{
    protected $model = Purchase::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'supplier_id' => Supplier::factory(),
            'document_type' => PurchaseDocumentType::Factura,
            'document_series' => 'F001',
            'document_number' => fake()->unique()->numerify('00######'),
            'currency_code' => CurrencyCode::Pen,
            'exchange_rate' => '1.0000',
            'issued_at' => now()->toDateString(),
            'received_at' => now(),
            'payment_condition' => PaymentCondition::Cash,
            'due_date' => null,
            'is_tax_credit_eligible' => true,
            'subtotal' => '100.00',
            'tax_amount' => '18.00',
            'total' => '118.00',
            'total_pen' => '118.00',
            'status' => 'posted',
            'user_id' => User::factory(),
            'notes' => null,
        ];
    }
}
