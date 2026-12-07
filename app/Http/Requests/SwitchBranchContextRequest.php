<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\BranchContextMode;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SwitchBranchContextRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if (! $user instanceof User) {
            return false;
        }

        // Only users without a fixed branch (general_admin or global accountant) may switch contexts.
        return $user->branch_id === null && ($user->isGeneralAdmin() || $user->isGlobalAccountant());
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'mode' => ['required', 'string', Rule::enum(BranchContextMode::class)],
            'branch_id' => ['nullable', 'integer', 'required_if:mode,branch', Rule::exists('branches', 'id')->where('is_active', true)],
        ];
    }
}
