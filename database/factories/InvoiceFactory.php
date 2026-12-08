<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\CurrencyCode;
use App\Enums\DocumentSeriesType;
use App\Enums\DocumentType;
use App\Enums\InvoiceElectronicStatus;
use App\Enums\InvoicePaymentStatus;
use App\Enums\InvoiceStatus;
use App\Enums\TaxRegime;
use App\Models\Branch;
use App\Models\Client;
use App\Models\DocumentSeries;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Invoice>
 */
class InvoiceFactory extends Factory
{
    protected $model = Invoice::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $correlative = fake()->unique()->numberBetween(1, 999999);
        $series = 'NV99';
        $fullNumber = $series.'-'.str_pad((string) $correlative, 8, '0', STR_PAD_LEFT);

        return [
            'branch_id' => Branch::factory(),
            'service_order_id' => null,
            'document_series_id' => DocumentSeries::factory(),
            'document_type' => DocumentSeriesType::InternalSaleNote,
            'series' => $series,
            'correlative' => $correlative,
            'full_number' => $fullNumber,
            'client_id' => Client::factory(),
            'client_document_type' => DocumentType::Dni,
            'client_document_number' => (string) fake()->numerify('########'),
            'client_name' => fake()->name(),
            'client_address' => 'Lima, Perú',
            'status' => InvoiceStatus::Issued,
            'payment_status' => InvoicePaymentStatus::Unpaid,
            'electronic_status' => InvoiceElectronicStatus::NotApplicable,
            'tax_regime_snapshot' => TaxRegime::Rmt,
            'currency_code' => CurrencyCode::Pen,
            'exchange_rate' => '1.0000',
            'tax_rate_percent' => '18.0000',
            'taxable_amount' => '84.75',
            'exempt_amount' => '0.00',
            'unaffected_amount' => '0.00',
            'discount_total' => '0.00',
            'subtotal' => '84.75',
            'tax_amount' => '15.25',
            'total' => '100.00',
            'internal_cost_total' => '40.00',
            'paid_amount' => '0.00',
            'balance_due' => '100.00',
            'issued_by' => User::factory(),
            'issued_at' => now(),
            'cancelled_at' => null,
            'cancellation_reason' => null,
            'notes' => null,
        ];
    }
}
