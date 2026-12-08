<?php

declare(strict_types=1);

namespace App\Http\Requests\Workshop;

use App\Enums\FuelLevel;
use App\Enums\ServiceOrderPayerType;
use App\Enums\ServiceOrderServiceType;
use App\Models\ServiceOrder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateServiceOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        $order = $this->route('serviceOrder');

        return $order instanceof ServiceOrder
            && ($this->user()?->can('update', $order) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $leadEmployeeId = $this->input('lead_employee_id');
        $gasLevel = $this->input('gas_level');
        $estimatedDelivery = $this->input('estimated_delivery_at');

        $this->merge([
            'lead_employee_id' => $leadEmployeeId === '' ? null : $leadEmployeeId,
            'gas_level' => $gasLevel === '' ? null : $gasLevel,
            'estimated_delivery_at' => $estimatedDelivery === '' ? null : $estimatedDelivery,
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'lock_version' => ['required', 'integer', 'min:1'],
            'lead_employee_id' => ['nullable', 'integer', Rule::exists('employees', 'id')],
            'driver_name' => ['nullable', 'string', 'max:150'],
            'driver_phone' => ['nullable', 'string', 'max:25'],
            'service_type' => ['required', 'string', Rule::enum(ServiceOrderServiceType::class)],
            'payer_type' => ['required', 'string', Rule::enum(ServiceOrderPayerType::class)],
            'mileage' => ['required', 'integer', 'min:0', 'max:2000000'],
            'fuel_level' => ['required', 'string', Rule::enum(FuelLevel::class)],
            'gas_level' => ['nullable', 'string', Rule::enum(FuelLevel::class)],
            'reported_issue' => ['required', 'string', 'min:3', 'max:2000'],
            'diagnosis_notes' => ['nullable', 'string', 'max:2000'],
            'estimated_delivery_at' => ['nullable', 'date'],
        ];
    }
}
