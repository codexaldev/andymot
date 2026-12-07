<?php

declare(strict_types=1);

namespace App\Http\Requests\Workshop;

use App\Models\Vehicle;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class TransferVehicleOwnerRequest extends FormRequest
{
    public function authorize(): bool
    {
        $vehicle = $this->route('vehicle');

        if (! $vehicle instanceof Vehicle) {
            return false;
        }

        return $this->user()?->can('transferOwner', $vehicle) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'new_owner_id' => ['required', 'integer', Rule::exists('clients', 'id')],
            'notes' => ['nullable', 'string', 'max:255'],
        ];
    }
}
