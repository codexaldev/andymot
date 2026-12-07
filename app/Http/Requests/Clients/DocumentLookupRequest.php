<?php

declare(strict_types=1);

namespace App\Http\Requests\Clients;

use App\Enums\DocumentType;
use App\Rules\ValidDocumentNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class DocumentLookupRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null
            && ($user->can('clients.create') || $user->can('clients.update') || $user->can('suppliers.manage'));
    }

    protected function prepareForValidation(): void
    {
        $doc = $this->input('document_number');

        $this->merge([
            'document_number' => is_string($doc) ? strtoupper(trim($doc)) : $doc,
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $documentType = is_string($this->input('document_type')) ? $this->input('document_type') : null;

        return [
            'document_type' => ['required', 'string', Rule::in([DocumentType::Dni->value, DocumentType::Ruc->value])],
            'document_number' => ['required', 'string', 'max:20', new ValidDocumentNumber($documentType)],
        ];
    }
}
