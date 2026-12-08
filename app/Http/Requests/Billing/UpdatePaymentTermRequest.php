<?php

declare(strict_types=1);

namespace App\Http\Requests\Billing;

use App\Models\PaymentTerm;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdatePaymentTermRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage', PaymentTerm::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $code = $this->input('code');

        $this->merge([
            'code' => is_string($code) ? strtoupper(trim($code)) : $code,
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $term = $this->route('paymentTerm');
        $termId = $term instanceof PaymentTerm ? $term->id : null;

        return [
            'code' => ['required', 'string', 'max:30', Rule::unique('payment_terms', 'code')->ignore($termId)],
            'name' => ['required', 'string', 'max:100'],
            'days' => ['required', 'integer', 'min:0', 'max:365'],
            'is_default' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
