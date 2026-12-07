<?php

declare(strict_types=1);

namespace App\Http\Requests\Workshop;

use App\Enums\CommissionType;
use App\Enums\DocumentType;
use App\Enums\MechanicSpecialty;
use App\Models\Employee;
use App\Rules\ValidDocumentNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateEmployeeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $employee = $this->route('employee');

        if (! $employee instanceof Employee) {
            return false;
        }

        return $this->user()?->can('update', $employee) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $doc = $this->input('document_number');
        $userId = $this->input('user_id');

        $this->merge([
            'document_number' => is_string($doc) ? strtoupper(trim($doc)) : $doc,
            'user_id' => $userId === '' ? null : $userId,
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $employee = $this->route('employee');
        $employeeId = $employee instanceof Employee ? $employee->id : null;
        $branchId = $employee instanceof Employee ? $employee->branch_id : null;
        $documentType = is_string($this->input('document_type')) ? $this->input('document_type') : null;

        return [
            'user_id' => ['nullable', 'integer', Rule::exists('users', 'id')],
            'document_type' => ['required', 'string', Rule::enum(DocumentType::class)],
            'document_number' => [
                'required',
                'string',
                'max:20',
                new ValidDocumentNumber($documentType),
                Rule::unique('employees', 'document_number')
                    ->where('branch_id', $branchId)
                    ->where('document_type', $documentType)
                    ->ignore($employeeId),
            ],
            'full_name' => ['required', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:30'],
            'specialty' => ['required', 'string', Rule::enum(MechanicSpecialty::class)],
            'commission_type' => ['required', 'string', Rule::enum(CommissionType::class)],
            'commission_value' => ['nullable', 'numeric', 'min:0', 'regex:/^\d{1,8}(\.\d{1,4})?$/'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
