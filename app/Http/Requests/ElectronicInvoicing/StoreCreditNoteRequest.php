<?php

declare(strict_types=1);

namespace App\Http\Requests\ElectronicInvoicing;

use App\Enums\PaymentMethod;
use App\Enums\SunatCreditNoteReason;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreCreditNoteRequest extends FormRequest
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
            'reason_code' => ['required', 'string', Rule::enum(SunatCreditNoteReason::class)],
            'reason_description' => ['required', 'string', 'min:5', 'max:255'],
            'idempotency_key' => ['nullable', 'string', 'max:80'],
            'items' => ['sometimes', 'array'],
            'items.*.invoice_item_id' => ['required', 'integer', Rule::exists('invoice_items', 'id')],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'issue_refund' => ['sometimes', 'boolean'],
            'refund_method' => ['sometimes', 'string', Rule::enum(PaymentMethod::class)],
            'refund_bank_id' => ['nullable', 'integer', Rule::exists('banks', 'id')],
            'refund_yape_account_id' => ['nullable', 'integer', Rule::exists('yape_accounts', 'id')],
            'refund_reference_number' => ['nullable', 'string', 'max:80'],
        ];
    }
}
