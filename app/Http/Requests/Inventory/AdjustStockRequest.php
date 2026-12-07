<?php

declare(strict_types=1);

namespace App\Http\Requests\Inventory;

use App\Models\BranchStock;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class AdjustStockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('adjust', BranchStock::class) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'product_id' => ['required', 'integer', Rule::exists('products', 'id')],
            'direction' => ['required', 'string', Rule::in(['in', 'out'])],
            'quantity' => ['required', 'numeric', 'gt:0', 'regex:/^\d{1,8}(\.\d{1,4})?$/'],
            'unit_cost' => ['nullable', 'numeric', 'min:0', 'regex:/^\d{1,8}(\.\d{1,4})?$/'],
            'document_date' => ['nullable', 'date'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ];
    }
}
