<?php

declare(strict_types=1);

namespace App\Http\Requests\Billing;

use App\Enums\CurrencyCode;
use App\Enums\PaymentMethod;
use App\Models\Payment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreCustomerPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Payment::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'client_id' => $this->input('client_id') === '' ? null : $this->input('client_id'),
            'service_order_id' => $this->input('service_order_id') === '' ? null : $this->input('service_order_id'),
            'bank_id' => $this->input('bank_id') === '' ? null : $this->input('bank_id'),
            'yape_account_id' => $this->input('yape_account_id') === '' ? null : $this->input('yape_account_id'),
            'paid_at' => $this->input('paid_at') === '' ? null : $this->input('paid_at'),
            'exchange_rate' => $this->input('exchange_rate') === '' || $this->input('exchange_rate') === null
                ? '1.0000'
                : $this->input('exchange_rate'),
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'client_id' => ['nullable', 'integer', Rule::exists('clients', 'id')],
            'service_order_id' => ['nullable', 'integer', Rule::exists('service_orders', 'id')],
            'payment_method' => ['required', 'string', Rule::enum(PaymentMethod::class)],
            'bank_id' => ['nullable', 'integer', Rule::exists('banks', 'id')],
            'yape_account_id' => ['nullable', 'integer', Rule::exists('yape_accounts', 'id')],
            'currency_code' => ['sometimes', 'string', Rule::enum(CurrencyCode::class)],
            'exchange_rate' => ['required', 'numeric', 'gt:0'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'reference_number' => ['nullable', 'string', 'max:80'],
            'paid_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
            'allocations' => ['sometimes', 'array'],
            'allocations.*.invoice_id' => ['required', 'integer', Rule::exists('invoices', 'id')],
            'allocations.*.amount' => ['required', 'numeric', 'gt:0'],
        ];
    }
}
