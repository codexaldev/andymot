<?php

declare(strict_types=1);

namespace App\Http\Requests\Billing;

use App\Enums\CurrencyCode;
use App\Enums\PaymentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreSupplierPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('payables.pay') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'supplier_id' => $this->input('supplier_id') === '' ? null : $this->input('supplier_id'),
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
            'supplier_id' => ['nullable', 'integer', Rule::exists('suppliers', 'id')],
            'payment_method' => ['required', 'string', Rule::enum(PaymentMethod::class)],
            'bank_id' => ['nullable', 'integer', Rule::exists('banks', 'id')],
            'yape_account_id' => ['nullable', 'integer', Rule::exists('yape_accounts', 'id')],
            'currency_code' => ['sometimes', 'string', Rule::enum(CurrencyCode::class)],
            'exchange_rate' => ['required', 'numeric', 'gt:0'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'reference_number' => ['nullable', 'string', 'max:80'],
            'paid_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
            'allocations' => ['required', 'array', 'min:1'],
            'allocations.*.purchase_id' => ['required', 'integer', Rule::exists('purchases', 'id')],
            'allocations.*.amount' => ['required', 'numeric', 'gt:0'],
        ];
    }
}
