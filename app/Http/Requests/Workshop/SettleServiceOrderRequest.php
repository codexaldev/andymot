<?php

declare(strict_types=1);

namespace App\Http\Requests\Workshop;

use App\Enums\DocumentSeriesType;
use App\Enums\PaymentCondition;
use App\Models\ServiceOrder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SettleServiceOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        $order = $this->route('serviceOrder');

        return $order instanceof ServiceOrder
            && ($this->user()?->can('settle', $order) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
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
            'lock_version' => ['required', 'integer', 'min:1'],
            'document_type' => [
                'required',
                'string',
                Rule::in([
                    DocumentSeriesType::InternalSaleNote->value,
                    DocumentSeriesType::Boleta->value,
                    DocumentSeriesType::Factura->value,
                ]),
            ],
            'payment_condition' => ['sometimes', 'string', Rule::enum(PaymentCondition::class)],
            'payment_term_id' => ['nullable', 'integer', Rule::exists('payment_terms', 'id')],
            'due_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['nullable', 'string', 'max:80'],
            'generic_consumer' => ['sometimes', 'boolean'],
        ];
    }
}
