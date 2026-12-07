<?php

declare(strict_types=1);

namespace App\Http\Requests\Workshop;

use App\Enums\FuelType;
use App\Models\Vehicle;
use App\Services\VehicleService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreVehicleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Vehicle::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $ownerId = $this->input('current_owner_id');

        $this->merge([
            'plate' => VehicleService::normalizeIdentifier($this->input('plate')),
            'vin' => VehicleService::normalizeIdentifier($this->input('vin')),
            'engine_number' => VehicleService::normalizeIdentifier($this->input('engine_number')),
            'current_owner_id' => $ownerId === '' ? null : $ownerId,
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $maxYear = (int) date('Y') + 1;

        return [
            'plate' => ['nullable', 'string', 'max:15', 'regex:/^[A-Z0-9-]+$/', Rule::unique('vehicles', 'plate')],
            'vin' => ['nullable', 'string', 'max:40', 'regex:/^[A-Z0-9-]+$/', Rule::unique('vehicles', 'vin')],
            'engine_number' => ['nullable', 'string', 'max:40', 'regex:/^[A-Z0-9-]+$/', Rule::unique('vehicles', 'engine_number')],
            'municipal_code' => ['nullable', 'string', 'max:30'],
            'brand' => ['nullable', 'string', 'max:60'],
            'model' => ['required', 'string', 'max:100'],
            'year' => ['nullable', 'integer', 'min:1990', 'max:'.$maxYear],
            'color' => ['nullable', 'string', 'max:50'],
            'engine_displacement_cc' => ['nullable', 'integer', 'min:50', 'max:1000'],
            'fuel_type' => ['required', 'string', Rule::enum(FuelType::class)],
            'current_odometer_km' => ['nullable', 'integer', 'min:0', 'max:2000000'],
            'current_owner_id' => ['nullable', 'integer', Rule::exists('clients', 'id')],
            'notes' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
