<?php

declare(strict_types=1);

namespace App\Http\Requests\Purchases;

use App\Enums\CurrencyCode;
use App\Enums\PaymentCondition;
use App\Enums\PurchaseDocumentType;
use App\Enums\TaxAffectation;
use App\Models\Purchase;
use App\Support\Branch\BranchContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StorePurchaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Purchase::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $series = $this->input('document_series');
        $number = $this->input('document_number');

        $this->merge([
            'document_series' => is_string($series) ? strtoupper(trim($series)) : $series,
            'document_number' => is_string($number) ? strtoupper(trim($number)) : $number,
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $branchId = app(BranchContext::class)->branchId();
        $supplierId = $this->input('supplier_id');
        $docType = $this->input('document_type');
        $docSeries = $this->input('document_series');

        return [
            'supplier_id' => ['required', 'integer', Rule::exists('suppliers', 'id')],
            'document_type' => ['required', 'string', Rule::enum(PurchaseDocumentType::class)],
            'document_series' => ['required', 'string', 'max:15'],
            'document_number' => [
                'required',
                'string',
                'max:25',
                Rule::unique('purchases', 'document_number')
                    ->where('branch_id', $branchId)
                    ->where('supplier_id', $supplierId)
                    ->where('document_type', $docType)
                    ->where('document_series', $docSeries),
            ],
            'currency_code' => ['required', 'string', Rule::enum(CurrencyCode::class)],
            'exchange_rate' => ['required_if:currency_code,USD', 'nullable', 'numeric', 'gt:0', 'regex:/^\d{1,8}(\.\d{1,4})?$/'],
            'issued_at' => ['required', 'date'],
            'received_at' => ['nullable', 'date'],
            'payment_condition' => ['required', 'string', Rule::enum(PaymentCondition::class)],
            'due_date' => ['nullable', 'date', 'after_or_equal:issued_at'],
            'is_tax_credit_eligible' => ['sometimes', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => ['required', 'integer', Rule::exists('products', 'id')],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'regex:/^\d{1,8}(\.\d{1,4})?$/'],
            'items.*.unit_cost' => ['required', 'numeric', 'min:0', 'regex:/^\d{1,8}(\.\d{1,4})?$/'],
            'items.*.tax_affectation' => ['nullable', 'string', Rule::enum(TaxAffectation::class)],
        ];
    }
}
