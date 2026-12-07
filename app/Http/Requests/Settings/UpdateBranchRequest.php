<?php

declare(strict_types=1);

namespace App\Http\Requests\Settings;

use App\Models\Branch;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateBranchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('branches.manage') ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $branch = $this->route('branch');
        $branchId = $branch instanceof Branch ? $branch->id : null;

        return [
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9_-]+$/', Rule::unique('branches', 'code')->ignore($branchId)],
            'name' => ['required', 'string', 'max:150'],
            'address' => ['required', 'string', 'max:255'],
            'fiscal_address' => ['nullable', 'string', 'max:255'],
            'ubigeo' => ['nullable', 'string', 'regex:/^\d{6}$/'],
            'sunat_establishment_code' => ['required', 'string', 'regex:/^\d{4}$/'],
            'phone' => ['nullable', 'string', 'max:30'],
            'is_main' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
