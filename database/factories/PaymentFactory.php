<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\CurrencyCode;
use App\Enums\PaymentDirection;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PaymentTargetType;
use App\Models\Branch;
use App\Models\Client;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    protected $model = Payment::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'payment_code' => 'PAG-'.str_pad((string) fake()->unique()->numberBetween(1, 99999999), 8, '0', STR_PAD_LEFT),
            'direction' => PaymentDirection::In,
            'target_type' => PaymentTargetType::CustomerReceipt,
            'client_id' => Client::factory(),
            'supplier_id' => null,
            'service_order_id' => null,
            'payment_method' => PaymentMethod::Cash,
            'bank_id' => null,
            'yape_account_id' => null,
            'currency_code' => CurrencyCode::Pen,
            'exchange_rate' => '1.0000',
            'amount' => '100.00',
            'amount_pen' => '100.00',
            'reference_number' => null,
            'paid_at' => now(),
            'status' => PaymentStatus::Active,
            'voided_by' => null,
            'voided_at' => null,
            'void_reason' => null,
            'recorded_by' => User::factory(),
            'notes' => null,
        ];
    }
}
