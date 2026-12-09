<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\TaxRate;
use App\Models\User;
use App\Services\CompanySettingsService;
use App\Services\Dashboard\DashboardMetricsService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class DashboardController extends Controller
{
    public function __construct(
        private readonly CompanySettingsService $companySettingsService,
        private readonly DashboardMetricsService $metricsService,
    ) {}

    public function __invoke(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        $setting = $this->companySettingsService->getSetting();
        $defaultTaxRate = TaxRate::query()
            ->where('is_default', true)
            ->where('is_active', true)
            ->first();

        $dateFrom = is_string($request->query('date_from')) ? $request->query('date_from') : null;
        $dateTo = is_string($request->query('date_to')) ? $request->query('date_to') : null;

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
            'metrics' => $this->metricsService->build($actor, $dateFrom, $dateTo),
        ]);
    }
}
