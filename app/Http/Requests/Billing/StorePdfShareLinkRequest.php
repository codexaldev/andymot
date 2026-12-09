<?php

declare(strict_types=1);

namespace App\Http\Requests\Billing;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StorePdfShareLinkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('pdf_links.manage') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'target_type' => ['required', 'string', Rule::in(['invoice', 'service_order'])],
            'target_id' => ['required', 'integer', 'min:1'],
            'format' => ['sometimes', 'string', Rule::in(['a4', '80mm'])],
            'ttl_minutes' => ['nullable', 'integer', 'min:5', 'max:43200'],
        ];
    }
}
