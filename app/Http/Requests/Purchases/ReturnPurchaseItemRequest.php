<?php

declare(strict_types=1);

namespace App\Http\Requests\Purchases;

use App\Models\Purchase;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ReturnPurchaseItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        $purchase = $this->route('purchase');

        if (! $purchase instanceof Purchase) {
            return false;
        }

        return $this->user()?->can('returnItem', $purchase) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'purchase_item_id' => ['required', 'integer', Rule::exists('purchase_items', 'id')],
            'quantity' => ['required', 'numeric', 'gt:0', 'regex:/^\d{1,8}(\.\d{1,4})?$/'],
            'return_date' => ['nullable', 'date'],
            'reason' => ['required', 'string', 'min:5', 'max:300'],
        ];
    }
}
