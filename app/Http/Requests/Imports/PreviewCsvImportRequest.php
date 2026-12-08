<?php

declare(strict_types=1);

namespace App\Http\Requests\Imports;

use App\Enums\CsvImportEntity;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class PreviewCsvImportRequest extends FormRequest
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
            'entity' => ['required', 'string', Rule::enum(CsvImportEntity::class)],
            'file' => ['required', 'file', 'max:2048', 'mimes:csv,txt'],
        ];
    }
}
