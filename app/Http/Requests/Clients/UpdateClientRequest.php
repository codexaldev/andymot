<?php

declare(strict_types=1);

namespace App\Http\Requests\Clients;

use App\Enums\DocumentType;
use App\Models\Client;
use App\Rules\ValidDocumentNumber;
use App\Rules\ValidPeruvianWhatsapp;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateClientRequest extends FormRequest
{
    public function authorize(): bool
    {
        $client = $this->route('client');

        if (! $client instanceof Client) {
            return false;
        }

        return $this->user()?->can('update', $client) ?? false;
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
        $client = $this->route('client');
        $clientId = $client instanceof Client ? $client->id : null;
        $documentType = is_string($this->input('document_type')) ? $this->input('document_type') : null;

        return [
            'document_type' => ['required', 'string', Rule::enum(DocumentType::class)],
            'document_number' => [
                'required',
                'string',
                'max:25',
                new ValidDocumentNumber($documentType),
                Rule::unique('clients', 'document_number')
                    ->where('document_type', $documentType)
                    ->ignore($clientId),
            ],
            'full_name' => ['required', 'string', 'max:200'],
            'phone_whatsapp' => ['nullable', 'string', 'max:25', new ValidPeruvianWhatsapp],
            'address' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:150'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'whatsapp_operational_consent' => ['sometimes', 'boolean'],
            'whatsapp_marketing_consent' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
