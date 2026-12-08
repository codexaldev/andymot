<?php

declare(strict_types=1);

namespace App\Http\Requests\ElectronicInvoicing;

use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

final class StoreElectronicVoidRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $invoice = $this->route('invoice');

        return $user instanceof User
            && $invoice instanceof Invoice
            && $user->is_active
            && $user->can('electronic_invoicing.void')
            && $user->can('view', $invoice);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:5', 'max:255'],
        ];
    }
}
