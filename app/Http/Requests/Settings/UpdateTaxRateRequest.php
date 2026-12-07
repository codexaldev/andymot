<?php

declare(strict_types=1);

namespace App\Http\Requests\Settings;

use App\Models\TaxRate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateTaxRateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-tax-rates') ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $taxRate = $this->route('taxRate');
        $taxRateId = $taxRate instanceof TaxRate ? $taxRate->id : null;

        return [
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9_-]+$/', Rule::unique('tax_rates', 'code')->ignore($taxRateId)],
            'name' => ['required', 'string', 'max:100'],
            'rate' => ['required', 'numeric', 'min:0', 'max:100', 'regex:/^\d{1,3}(\.\d{1,4})?$/'],
            'sunat_code' => ['nullable', 'string', 'max:10'],
            'is_default' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
