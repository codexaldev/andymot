<?php

declare(strict_types=1);

namespace App\Http\Requests\Billing;

use App\Enums\PaymentMethod;
use App\Models\Invoice;
use App\Models\InvoiceReturn;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreInvoiceReturnRequest extends FormRequest
{
    public function authorize(): bool
    {
        $invoice = $this->route('invoice');

        return $invoice instanceof Invoice
            && ($this->user()?->can('createForInvoice', [InvoiceReturn::class, $invoice]) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'refund_bank_id' => $this->input('refund_bank_id') === '' ? null : $this->input('refund_bank_id'),
            'refund_yape_account_id' => $this->input('refund_yape_account_id') === '' ? null : $this->input('refund_yape_account_id'),
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'refund_method' => ['sometimes', 'string', Rule::enum(PaymentMethod::class)],
            'refund_bank_id' => ['nullable', 'integer', Rule::exists('banks', 'id')],
            'refund_yape_account_id' => ['nullable', 'integer', Rule::exists('yape_accounts', 'id')],
            'refund_reference_number' => ['nullable', 'string', 'max:80'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.invoice_item_id' => ['required', 'integer', Rule::exists('invoice_items', 'id')],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
        ];
    }
}
