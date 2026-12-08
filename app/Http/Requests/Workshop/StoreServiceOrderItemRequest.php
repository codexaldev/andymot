<?php

declare(strict_types=1);

namespace App\Http\Requests\Workshop;

use App\Enums\ServiceOrderItemApprovalStatus;
use App\Enums\ServiceOrderItemType;
use App\Enums\SunatUnitCode;
use App\Enums\TaxAffectation;
use App\Models\ServiceOrder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreServiceOrderItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        $order = $this->route('serviceOrder');

        return $order instanceof ServiceOrder
            && ($this->user()?->can('update', $order) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'product_id' => $this->input('product_id') === '' ? null : $this->input('product_id'),
            'service_id' => $this->input('service_id') === '' ? null : $this->input('service_id'),
            'employee_id' => $this->input('employee_id') === '' ? null : $this->input('employee_id'),
            'unit_price' => $this->input('unit_price') === '' ? null : $this->input('unit_price'),
            'internal_cost_unit' => $this->input('internal_cost_unit') === '' ? null : $this->input('internal_cost_unit'),
            'discount_percent' => $this->input('discount_percent') === '' || $this->input('discount_percent') === null
                ? '0'
                : $this->input('discount_percent'),
            'is_warranty_covered' => filter_var($this->input('is_warranty_covered', false), FILTER_VALIDATE_BOOLEAN),
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'lock_version' => ['required', 'integer', 'min:1'],
            'item_type' => ['required', 'string', Rule::enum(ServiceOrderItemType::class)],
            'approval_status' => ['sometimes', 'string', Rule::enum(ServiceOrderItemApprovalStatus::class)],
            'product_id' => ['nullable', 'integer', Rule::exists('products', 'id')],
            'service_id' => ['nullable', 'integer', Rule::exists('services', 'id')],
            'employee_id' => ['nullable', 'integer', Rule::exists('employees', 'id')],
            'description' => ['nullable', 'string', 'max:255'],
            'sunat_unit_code' => ['sometimes', 'string', Rule::enum(SunatUnitCode::class)],
            'tax_affectation' => ['sometimes', 'string', Rule::enum(TaxAffectation::class)],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'unit_price' => ['nullable', 'numeric', 'gte:0'],
            'internal_cost_unit' => ['nullable', 'numeric', 'gte:0'],
            'discount_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'is_warranty_covered' => ['sometimes', 'boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}
