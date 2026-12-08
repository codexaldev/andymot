<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\InvoiceReturn;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InvoiceReturn>
 */
class InvoiceReturnFactory extends Factory
{
    protected $model = InvoiceReturn::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'branch_id' => null,
            'return_code' => 'DEV-'.str_pad((string) fake()->unique()->numberBetween(1, 99999999), 8, '0', STR_PAD_LEFT),
            'invoice_id' => Invoice::factory(),
            'client_id' => Client::factory(),
            'total_amount' => '28.00',
            'credit_applied_amount' => '28.00',
            'refund_amount' => '0.00',
            'refund_payment_id' => null,
            'reason' => 'Devolución de repuesto sin usar en empaque original.',
            'returned_by' => User::factory(),
            'returned_at' => now(),
        ];
    }
}
