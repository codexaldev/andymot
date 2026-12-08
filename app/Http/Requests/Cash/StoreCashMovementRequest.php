<?php

declare(strict_types=1);

namespace App\Http\Requests\Cash;

use App\Enums\PaymentDirection;
use App\Models\CashRegister;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreCashMovementRequest extends FormRequest
{
    public function authorize(): bool
    {
        $cashRegister = $this->route('cashRegister');

        if (! $cashRegister instanceof CashRegister) {
            return false;
        }

        return $this->user()?->can('recordMovement', $cashRegister) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'direction' => ['required', 'string', Rule::enum(PaymentDirection::class)],
            'amount' => ['required', 'numeric', 'gt:0', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'concept' => ['required', 'string', 'min:5', 'max:180'],
            'reference_document' => ['required', 'string', 'min:2', 'max:80'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}
