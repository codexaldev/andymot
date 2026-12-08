<?php

declare(strict_types=1);

namespace App\Http\Requests\Workshop;

use App\Enums\ServiceOrderItemApprovalStatus;
use App\Models\ServiceOrder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ApplyMaintenanceKitRequest extends FormRequest
{
    public function authorize(): bool
    {
        $order = $this->route('serviceOrder');

        return $order instanceof ServiceOrder
            && ($this->user()?->can('update', $order) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $employeeId = $this->input('employee_id');

        $this->merge([
            'employee_id' => $employeeId === '' ? null : $employeeId,
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'lock_version' => ['required', 'integer', 'min:1'],
            'maintenance_kit_id' => ['required', 'integer', Rule::exists('maintenance_kits', 'id')],
            'approval_status' => ['sometimes', 'string', Rule::in([ServiceOrderItemApprovalStatus::Approved->value, ServiceOrderItemApprovalStatus::PendingApproval->value])],
            'employee_id' => ['nullable', 'integer', Rule::exists('employees', 'id')],
        ];
    }
}
