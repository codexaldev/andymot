<?php

declare(strict_types=1);

namespace App\Http\Requests\Inventory;

use App\Models\BranchStock;
use Illuminate\Foundation\Http\FormRequest;

final class UpdateBranchStockSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $stock = $this->route('branchStock');

        if (! $stock instanceof BranchStock) {
            return false;
        }

        return $this->user()?->can('updateStockSettings', $stock) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'min_stock' => ['required', 'numeric', 'min:0', 'regex:/^\d{1,8}(\.\d{1,4})?$/'],
            'bin_location' => ['nullable', 'string', 'max:60'],
        ];
    }
}
