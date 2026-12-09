<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateCompanyLogoRequest;
use App\Http\Requests\Settings\UpdateCompanySettingRequest;
use App\Models\CompanySetting;
use App\Models\TaxRate;
use App\Services\CompanySettingsService;
use App\Services\TaxRateService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Inertia\Inertia;
use Inertia\Response;

final class CompanySettingController extends Controller
{
    public function __construct(
        private readonly CompanySettingsService $companySettingsService,
        private readonly TaxRateService $taxRateService,
    ) {}

    public function edit(): Response
    {
        $setting = $this->companySettingsService->getSetting();
        $templates = array_merge(
            CompanySetting::defaultWhatsappTemplates(),
            $setting->whatsapp_templates ?? [],
        );

        return Inertia::render('settings/company', [
            'companySetting' => [
                'id' => $setting->id,
                'business_name' => $setting->business_name,
                'trade_name' => $setting->trade_name,
                'ruc' => $setting->ruc,
                'tax_regime' => $setting->tax_regime->value,
                'currency_code' => $setting->currency_code->value,
                'currency_symbol' => $setting->currency_symbol,
                'logo_url' => $this->companySettingsService->logoUrl($setting->logo_path),
                'primary_color' => strtoupper($setting->primary_color),
                'address' => $setting->address,
                'phone' => $setting->phone ?? '',
                'email' => $setting->email ?? '',
                'website' => $setting->website ?? '',
                'receipt_footer' => $setting->receipt_footer ?? '',
                'whatsapp_templates' => $templates,
                'commission_accrual_mode' => $setting->commission_accrual_mode->value,
                'stale_stock_alert_hours' => $setting->stale_stock_alert_hours,
                'default_pdf_link_ttl_minutes' => $setting->default_pdf_link_ttl_minutes,
            ],
            'taxRates' => $this->taxRateService->listAll()->map(static fn (TaxRate $rate): array => [
                'id' => $rate->id,
                'code' => $rate->code,
                'name' => $rate->name,
                'rate' => $rate->rate,
                'sunat_code' => $rate->sunat_code ?? '',
                'is_default' => $rate->is_default,
                'is_active' => $rate->is_active,
            ])->values()->all(),
        ]);
    }

    public function update(UpdateCompanySettingRequest $request): RedirectResponse
    {
        $setting = $this->companySettingsService->getSetting();
        $this->companySettingsService->update($setting, $request->validated());

        return redirect()
            ->route('settings.company.edit')
            ->with('success', 'Configuración de empresa guardada correctamente.');
    }

    public function updateLogo(UpdateCompanyLogoRequest $request): RedirectResponse
    {
        /** @var UploadedFile $logo */
        $logo = $request->file('logo');

        $setting = $this->companySettingsService->getSetting();
        $this->companySettingsService->updateLogo($setting, $logo);

        return redirect()
            ->route('settings.company.edit')
            ->with('success', 'Logotipo actualizado correctamente.');
    }

    public function destroyLogo(): RedirectResponse
    {
        $setting = $this->companySettingsService->getSetting();
        $this->companySettingsService->removeLogo($setting);

        return redirect()
            ->route('settings.company.edit')
            ->with('success', 'Logotipo eliminado correctamente.');
    }
}
