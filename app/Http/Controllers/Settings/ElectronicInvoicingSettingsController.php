<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\ElectronicInvoicing\UpdateElectronicSettingsRequest;
use App\Models\User;
use App\Services\CompanySettingsService;
use App\Services\ElectronicInvoicing\ElectronicDispatchService;
use App\Services\ElectronicInvoicing\ElectronicInvoicingSettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Inertia\Inertia;
use Inertia\Response;

final class ElectronicInvoicingSettingsController extends Controller
{
    public function __construct(
        private readonly ElectronicInvoicingSettingsService $settingsService,
        private readonly ElectronicDispatchService $dispatchService,
        private readonly CompanySettingsService $companySettingsService,
    ) {}

    public function edit(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! $actor->can('electronic_invoicing.manage')) {
            abort(403, 'Solo el Administrador General puede configurar la facturación electrónica.');
        }

        $setting = $this->settingsService->getSetting();
        $company = $this->companySettingsService->getSetting();

        return Inertia::render('settings/electronic-invoicing', [
            'settings' => $this->settingsService->formatForUi($setting),
            'companyTaxContext' => [
                'ruc' => $company->ruc,
                'business_name' => $company->business_name,
                'tax_regime' => $company->tax_regime->value,
                'allows_facturas' => $company->tax_regime->allowsFacturas(),
                'soap_extension_loaded' => extension_loaded('soap'),
            ],
        ]);
    }

    public function update(UpdateElectronicSettingsRequest $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $file = $request->file('certificate_file');

        $this->settingsService->update(
            actor: $actor,
            data: $request->validated(),
            certificateFile: $file instanceof UploadedFile ? $file : null,
        );

        return redirect()
            ->route('settings.electronic-invoicing.edit')
            ->with('success', 'Configuración de facturación electrónica guardada y cifrada correctamente.');
    }

    public function testConnection(Request $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! $actor->can('electronic_invoicing.manage')) {
            abort(403, 'Solo el Administrador General puede probar la conexión electrónica.');
        }

        $result = $this->dispatchService->testConnection($actor);

        return redirect()
            ->route('settings.electronic-invoicing.edit')
            ->with($result->ok ? 'success' : 'error', $result->message);
    }
}
