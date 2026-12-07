<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\TaxRate;
use App\Services\CompanySettingsService;
use Inertia\Inertia;
use Inertia\Response;

final class DashboardController extends Controller
{
    public function __construct(
        private readonly CompanySettingsService $companySettingsService,
    ) {}

    public function __invoke(): Response
    {
        $setting = $this->companySettingsService->getSetting();
        $defaultTaxRate = TaxRate::query()
            ->where('is_default', true)
            ->where('is_active', true)
            ->first();

        return Inertia::render('dashboard', [
            'companySummary' => [
                'business_name' => $setting->business_name,
                'trade_name' => $setting->trade_name,
                'ruc' => $setting->ruc,
                'tax_regime' => $setting->tax_regime->value,
                'allows_facturas' => $setting->tax_regime->allowsFacturas(),
                'discriminates_igv' => $setting->tax_regime->discriminatesIgv(),
                'currency_code' => $setting->currency_code->value,
                'currency_symbol' => $setting->currency_symbol,
                'address' => $setting->address,
                'phone' => $setting->phone,
                'email' => $setting->email,
            ],
            'defaultTaxRate' => $defaultTaxRate instanceof TaxRate ? [
                'code' => $defaultTaxRate->code,
                'name' => $defaultTaxRate->name,
                'rate' => $defaultTaxRate->rate,
                'sunat_code' => $defaultTaxRate->sunat_code,
            ] : null,
        ]);
    }
}
