<?php

declare(strict_types=1);

namespace App\Http\Requests\Cash;

use App\Models\CashRegister;
use Illuminate\Foundation\Http\FormRequest;

final class CloseCashRegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        $cashRegister = $this->route('cashRegister');

        if (! $cashRegister instanceof CashRegister) {
            return false;
        }

        return $this->user()?->can('close', $cashRegister) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'counted_closing_amount' => ['required', 'numeric', 'min:0', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'closing_notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
