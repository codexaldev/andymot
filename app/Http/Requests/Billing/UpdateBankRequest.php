<?php

declare(strict_types=1);

namespace App\Http\Requests\Billing;

use App\Enums\CurrencyCode;
use App\Models\Bank;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateBankRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage', Bank::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $code = $this->input('code');

        $this->merge([
            'code' => is_string($code) ? strtoupper(trim($code)) : $code,
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $bank = $this->route('bank');
        $bankId = $bank instanceof Bank ? $bank->id : null;

        return [
            'code' => ['required', 'string', 'max:20', Rule::unique('banks', 'code')->ignore($bankId)],
            'name' => ['required', 'string', 'max:120'],
            'short_name' => ['required', 'string', 'max:40'],
            'account_number' => ['nullable', 'string', 'max:40'],
            'cci' => ['nullable', 'string', 'max:30'],
            'account_holder' => ['nullable', 'string', 'max:150'],
            'currency_code' => ['required', 'string', Rule::enum(CurrencyCode::class)],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
