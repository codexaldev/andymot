<?php

declare(strict_types=1);

namespace App\Http\Requests\Workshop;

use App\Enums\ServiceOrderItemType;
use App\Enums\ServiceOrderServiceType;
use App\Models\MaintenanceKit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateMaintenanceKitRequest extends FormRequest
{
    public function authorize(): bool
    {
        $kit = $this->route('maintenanceKit');

        return $kit instanceof MaintenanceKit
            && ($this->user()?->can('update', $kit) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $code = $this->input('code');
        $interval = $this->input('recommended_interval_km');

        $this->merge([
            'code' => is_string($code) ? strtoupper(trim($code)) : $code,
            'recommended_interval_km' => $interval === '' ? null : $interval,
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $kit = $this->route('maintenanceKit');
        $kitId = $kit instanceof MaintenanceKit ? $kit->id : null;

        return [
            'code' => ['required', 'string', 'max:30', Rule::unique('maintenance_kits', 'code')->ignore($kitId)],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'service_type' => ['required', 'string', Rule::enum(ServiceOrderServiceType::class)],
            'compatible_models' => ['sometimes', 'array'],
            'compatible_models.*' => ['string', 'max:80'],
            'recommended_interval_km' => ['nullable', 'integer', 'min:0', 'max:500000'],
            'estimated_minutes' => ['required', 'integer', 'min:0', 'max:10000'],
            'is_active' => ['sometimes', 'boolean'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_type' => ['required', 'string', Rule::in([ServiceOrderItemType::PartStock->value, ServiceOrderItemType::Labor->value])],
            'items.*.product_id' => ['nullable', 'integer', Rule::exists('products', 'id')],
            'items.*.service_id' => ['nullable', 'integer', Rule::exists('services', 'id')],
            'items.*.description' => ['nullable', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
        ];
    }
}
