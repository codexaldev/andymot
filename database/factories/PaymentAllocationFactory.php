<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PaymentAllocation>
 */
class PaymentAllocationFactory extends Factory
{
    protected $model = PaymentAllocation::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'branch_id' => null,
            'payment_id' => Payment::factory(),
            'invoice_id' => Invoice::factory(),
            'purchase_id' => null,
            'amount' => '50.00',
            'allocated_by' => User::factory(),
            'allocated_at' => now(),
            'notes' => null,
        ];
    }
}
