<?php

declare(strict_types=1);

namespace App\Http\Requests\ElectronicInvoicing;

use App\Enums\SunatDebitNoteReason;
use App\Enums\TaxAffectation;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreDebitNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $invoice = $this->route('invoice');

        return $user instanceof User
            && $invoice instanceof Invoice
            && $user->is_active
            && $user->can('electronic_invoicing.emit_notes')
            && $user->can('view', $invoice);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'reason_code' => ['required', 'string', Rule::enum(SunatDebitNoteReason::class)],
            'reason_description' => ['required', 'string', 'min:5', 'max:255'],
            'amount' => ['required', 'numeric', 'gt:0', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'tax_affectation' => ['sometimes', 'string', Rule::enum(TaxAffectation::class)],
            'idempotency_key' => ['nullable', 'string', 'max:80'],
        ];
    }
}
