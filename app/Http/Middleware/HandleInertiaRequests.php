<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\CompanySettingsService;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function __construct(
        private readonly CompanySettingsService $companySettingsService,
    ) {}

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => (string) config('app.name', 'CODEXAL'),
            'company' => fn (): array => $this->companySettingsService->getPublicBranding(),
            'auth' => [
                'user' => $user instanceof User ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'is_active' => $user->is_active,
                    'must_change_password' => $user->must_change_password,
                    'is_bootstrap_admin' => $user->is_bootstrap_admin,
                ] : null,
                'can' => [
                    'manage_company_settings' => $user instanceof User && $user->can('manage-company-settings'),
                    'manage_tax_rates' => $user instanceof User && $user->can('manage-tax-rates'),
                ],
            ],
            'flash' => [
                'success' => fn (): mixed => $request->session()->get('success'),
                'error' => fn (): mixed => $request->session()->get('error'),
            ],
        ];
    }
}
