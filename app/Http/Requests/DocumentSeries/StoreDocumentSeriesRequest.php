<?php

declare(strict_types=1);

namespace App\Http\Requests\DocumentSeries;

use App\Enums\DocumentSeriesType;
use App\Models\DocumentSeries;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreDocumentSeriesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', DocumentSeries::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $series = $this->input('series');

        $this->merge([
            'series' => is_string($series) ? strtoupper(trim($series)) : $series,
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'document_type' => ['required', 'string', Rule::enum(DocumentSeriesType::class)],
            'series' => ['required', 'string', 'max:10', Rule::unique('document_series', 'series')],
            'current_number' => ['nullable', 'integer', 'min:0'],
            'padding_length' => ['nullable', 'integer', 'min:4', 'max:10'],
            'is_default' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
