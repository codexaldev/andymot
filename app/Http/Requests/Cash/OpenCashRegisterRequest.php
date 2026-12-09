<?php

declare(strict_types=1);

namespace App\Http\Requests\Cash;

use App\Models\CashRegister;
use Illuminate\Foundation\Http\FormRequest;

final class OpenCashRegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('open', CashRegister::class) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'opening_amount' => ['required', 'numeric', 'min:0', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'opening_notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}
