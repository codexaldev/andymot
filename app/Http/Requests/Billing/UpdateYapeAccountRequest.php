<?php

declare(strict_types=1);

namespace App\Http\Requests\Billing;

use App\Enums\YapeAccountProvider;
use App\Models\YapeAccount;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateYapeAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage', YapeAccount::class) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'provider' => ['required', 'string', Rule::enum(YapeAccountProvider::class)],
            'alias' => ['required', 'string', 'max:100'],
            'phone_number' => ['required', 'string', 'max:20'],
            'holder_name' => ['required', 'string', 'max:150'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
