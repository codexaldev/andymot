<?php

declare(strict_types=1);

namespace App\Http\Requests\Suppliers;

use App\Models\Supplier;
use App\Rules\ValidPeruvianRuc;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateSupplierRequest extends FormRequest
{
    public function authorize(): bool
    {
        $supplier = $this->route('supplier');

        if (! $supplier instanceof Supplier) {
            return false;
        }

        return $this->user()?->can('update', $supplier) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $ruc = $this->input('ruc');

        $this->merge([
            'ruc' => is_string($ruc) ? trim($ruc) : $ruc,
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $supplier = $this->route('supplier');
        $supplierId = $supplier instanceof Supplier ? $supplier->id : null;

        return [
            'ruc' => ['required', 'string', 'size:11', new ValidPeruvianRuc, Rule::unique('suppliers', 'ruc')->ignore($supplierId)],
            'business_name' => ['required', 'string', 'max:200'],
            'trade_name' => ['nullable', 'string', 'max:150'],
            'contact_name' => ['nullable', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
            'address' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
