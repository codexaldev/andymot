<?php

declare(strict_types=1);

namespace App\Http\Requests\ElectronicInvoicing;

use App\Enums\BoletaDispatchMode;
use App\Enums\ElectronicEnvironment;
use App\Enums\ElectronicProviderType;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateElectronicSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->is_active && $user->can('electronic_invoicing.manage');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'provider' => ['required', 'string', Rule::enum(ElectronicProviderType::class)],
            'environment' => ['required', 'string', Rule::enum(ElectronicEnvironment::class)],
            'is_enabled' => ['required', 'boolean'],
            'boleta_dispatch_mode' => ['required', 'string', Rule::enum(BoletaDispatchMode::class)],
            'void_deadline_days' => ['required', 'integer', 'min:1', 'max:30'],
            'pse_endpoint_url' => ['nullable', 'url', 'max:255'],
            'pse_token' => ['nullable', 'string', 'max:500'],
            'sunat_sol_user' => ['nullable', 'string', 'max:120'],
            'sunat_sol_password' => ['nullable', 'string', 'max:200'],
            'certificate_file' => ['nullable', 'file', 'max:1024'],
            'certificate_password' => ['nullable', 'string', 'max:200'],
            'certificate_expires_at' => ['nullable', 'date'],
            'certificate_alert_days' => ['required', 'integer', 'min:1', 'max:365'],
        ];
    }
}
