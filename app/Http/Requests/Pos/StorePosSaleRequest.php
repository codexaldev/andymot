<?php

declare(strict_types=1);

namespace App\Http\Requests\Pos;

use App\Enums\CurrencyCode;
use App\Enums\DocumentSeriesType;
use App\Enums\PaymentCondition;
use App\Enums\PaymentMethod;
use App\Enums\PriceTier;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StorePosSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('pos.use') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $clientId = $this->input('client_id');

        $this->merge([
            'client_id' => $clientId === '' || $clientId === 'generic' ? null : $clientId,
            'service_order_id' => $this->input('service_order_id') === '' ? null : $this->input('service_order_id'),
            'payment_term_id' => $this->input('payment_term_id') === '' ? null : $this->input('payment_term_id'),
            'due_date' => $this->input('due_date') === '' ? null : $this->input('due_date'),
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')],
            'service_order_id' => ['nullable', 'integer', Rule::exists('service_orders', 'id')],
            'price_tier' => ['sometimes', 'string', Rule::enum(PriceTier::class)],
            'document_type' => [
                'required',
                'string',
                Rule::in([
                    DocumentSeriesType::InternalSaleNote->value,
                    DocumentSeriesType::Quote->value,
                    DocumentSeriesType::Boleta->value,
                    DocumentSeriesType::Factura->value,
                ]),
            ],
            'client_id' => ['nullable', 'integer', Rule::exists('clients', 'id')],
            'generic_consumer' => ['sometimes', 'boolean'],
            'idempotency_key' => ['nullable', 'string', 'max:80'],
            'payment_condition' => ['required', 'string', Rule::enum(PaymentCondition::class)],
            'payment_term_id' => ['nullable', 'integer', Rule::exists('payment_terms', 'id')],
            'due_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', Rule::exists('products', 'id')],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.discount_percent' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'payments' => ['sometimes', 'array'],
            'payments.*.payment_method' => ['required', 'string', Rule::enum(PaymentMethod::class)],
            'payments.*.bank_id' => ['nullable', 'integer', Rule::exists('banks', 'id')],
            'payments.*.yape_account_id' => ['nullable', 'integer', Rule::exists('yape_accounts', 'id')],
            'payments.*.currency_code' => ['sometimes', 'string', Rule::enum(CurrencyCode::class)],
            'payments.*.exchange_rate' => ['sometimes', 'numeric', 'gt:0'],
            'payments.*.amount' => ['required', 'numeric', 'gt:0'],
            'payments.*.reference_number' => ['nullable', 'string', 'max:80'],
        ];
    }
}
