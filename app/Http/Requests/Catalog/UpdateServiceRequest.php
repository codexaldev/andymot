<?php

declare(strict_types=1);

namespace App\Http\Requests\Catalog;

use App\Enums\ServiceCategory;
use App\Enums\SunatUnitCode;
use App\Enums\TaxAffectation;
use App\Models\Service;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateServiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        $service = $this->route('service');

        if (! $service instanceof Service) {
            return false;
        }

        return $this->user()?->can('update', $service) ?? false;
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
        $service = $this->route('service');
        $serviceId = $service instanceof Service ? $service->id : null;

        return [
            'code' => ['required', 'string', 'max:40', Rule::unique('services', 'code')->ignore($serviceId)],
            'name' => ['required', 'string', 'max:180'],
            'category' => ['required', 'string', Rule::enum(ServiceCategory::class)],
            'description' => ['nullable', 'string', 'max:1000'],
            'sunat_unit_code' => ['required', 'string', Rule::in(SunatUnitCode::serviceValues())],
            'tax_affectation' => ['required', 'string', Rule::enum(TaxAffectation::class)],
            'base_price' => ['required', 'numeric', 'min:0', 'regex:/^\d{1,8}(\.\d{1,4})?$/'],
            'estimated_minutes' => ['required', 'integer', 'min:1', 'max:10080'],
            'applies_detraction' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
