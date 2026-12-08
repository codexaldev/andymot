<?php

declare(strict_types=1);

namespace App\Http\Requests\Workshop;

use App\Enums\ExteriorConditionTag;
use App\Enums\FuelLevel;
use App\Enums\InspectionItemStatus;
use App\Enums\ServiceOrderPayerType;
use App\Enums\ServiceOrderServiceType;
use App\Enums\ServiceOrderStatus;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderInspection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreServiceOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', ServiceOrder::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $leadEmployeeId = $this->input('lead_employee_id');
        $gasLevel = $this->input('gas_level');
        $manualTicket = $this->input('manual_ticket_number');
        $receivedAt = $this->input('received_at');
        $estimatedDelivery = $this->input('estimated_delivery_at');

        $this->merge([
            'lead_employee_id' => $leadEmployeeId === '' ? null : $leadEmployeeId,
            'gas_level' => $gasLevel === '' ? null : $gasLevel,
            'manual_ticket_number' => is_string($manualTicket) && trim($manualTicket) !== ''
                ? strtoupper(trim($manualTicket))
                : null,
            'received_at' => $receivedAt === '' ? null : $receivedAt,
            'estimated_delivery_at' => $estimatedDelivery === '' ? null : $estimatedDelivery,
            'is_contingency' => filter_var($this->input('is_contingency', false), FILTER_VALIDATE_BOOLEAN),
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $maxPhotos = max(1, (int) config('codexal.inspection_photos.max_count', 4));
        $maxPhotoKb = max(50, (int) config('codexal.inspection_photos.max_kb', 300));

        $rules = [
            'initial_status' => ['sometimes', 'string', Rule::in([ServiceOrderStatus::Quote->value, ServiceOrderStatus::Received->value])],
            'client_id' => ['required', 'integer', Rule::exists('clients', 'id')],
            'vehicle_id' => ['required', 'integer', Rule::exists('vehicles', 'id')],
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
            'is_contingency' => ['sometimes', 'boolean'],
            'manual_ticket_number' => ['nullable', 'string', 'max:40', 'required_if:is_contingency,true'],
            'received_at' => ['nullable', 'date', 'required_if:is_contingency,true'],
            'estimated_delivery_at' => ['nullable', 'date'],
            'inspection' => ['sometimes', 'array'],
            'inspection.exterior_condition_tags' => ['sometimes', 'array'],
            'inspection.exterior_condition_tags.*' => ['string', Rule::enum(ExteriorConditionTag::class)],
            'inspection.exterior_notes' => ['nullable', 'string', 'max:1000'],
            'inspection.valuables_notes' => ['nullable', 'string', 'max:1000'],
            'photos' => ['sometimes', 'array', 'max:'.$maxPhotos],
            'photos.*' => ['file', 'max:'.$maxPhotoKb],
            'photo_captions' => ['sometimes', 'array', 'max:'.$maxPhotos],
            'photo_captions.*' => ['nullable', 'string', 'max:120'],
        ];

        foreach (ServiceOrderInspection::CHECKLIST_FIELDS as $field) {
            $rules['inspection.'.$field] = ['sometimes', 'string', Rule::enum(InspectionItemStatus::class)];
        }

        return $rules;
    }
}
