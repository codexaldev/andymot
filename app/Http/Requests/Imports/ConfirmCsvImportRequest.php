<?php

declare(strict_types=1);

namespace App\Http\Requests\Imports;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

final class ConfirmCsvImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->is_active && $user->can('imports.execute');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'batch_token' => ['required', 'uuid'],
        ];
    }
}
