<?php

declare(strict_types=1);

namespace App\Http\Requests\Workshop;

use App\Enums\CommissionType;
use App\Enums\DocumentType;
use App\Enums\MechanicSpecialty;
use App\Models\Employee;
use App\Rules\ValidDocumentNumber;
use App\Support\Branch\BranchContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreEmployeeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Employee::class) ?? false;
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
        $branchId = app(BranchContext::class)->branchId();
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
                    ->where('document_type', $documentType),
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
