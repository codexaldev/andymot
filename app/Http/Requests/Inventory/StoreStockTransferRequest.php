<?php

declare(strict_types=1);

namespace App\Http\Requests\Inventory;

use App\Models\BranchStock;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreStockTransferRequest extends FormRequest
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
            'source_branch_id' => ['required', 'integer', Rule::exists('branches', 'id')],
            'destination_branch_id' => ['required', 'integer', Rule::exists('branches', 'id'), 'different:source_branch_id'],
            'notes' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', Rule::exists('products', 'id')],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'regex:/^\d{1,8}(\.\d{1,4})?$/'],
        ];
    }
}
