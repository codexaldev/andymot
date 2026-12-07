<?php

declare(strict_types=1);

namespace App\Http\Controllers\Fiscal;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\TaxRate;
use App\Services\CompanySettingsService;
use App\Services\TaxRateService;
use App\Support\Branch\BranchContext;
use Inertia\Inertia;
use Inertia\Response;

final class FiscalOverviewController extends Controller
{
    public function __construct(
        private readonly CompanySettingsService $companySettingsService,
        private readonly TaxRateService $taxRateService,
        private readonly BranchContext $branchContext,
    ) {}

    public function __invoke(): Response
    {
        $setting = $this->companySettingsService->getSetting();

        $branchesQuery = Branch::query()
            ->orderByDesc('is_main')
            ->orderBy('code');

        if ($this->branchContext->isBranchScoped() && $this->branchContext->branchId() !== null) {
            $branchesQuery->whereKey($this->branchContext->branchId());
        }

        return Inertia::render('fiscal/overview', [
            'isGlobalFiscalScope' => $this->branchContext->isGlobal(),
            'companyFiscal' => [
                'business_name' => $setting->business_name,
                'trade_name' => $setting->trade_name,
                'ruc' => $setting->ruc,
                'tax_regime' => $setting->tax_regime->value,
                'allows_facturas' => $setting->tax_regime->allowsFacturas(),
                'discriminates_igv' => $setting->tax_regime->discriminatesIgv(),
                'currency_code' => $setting->currency_code->value,
                'currency_symbol' => $setting->currency_symbol,
            ],
            'branches' => $branchesQuery->get()->map(static fn (Branch $branch): array => [
                'id' => $branch->id,
                'code' => $branch->code,
                'name' => $branch->name,
                'fiscal_address' => $branch->fiscal_address ?? $branch->address,
                'ubigeo' => $branch->ubigeo ?? '—',
                'sunat_establishment_code' => $branch->sunat_establishment_code,
                'is_main' => $branch->is_main,
                'is_active' => $branch->is_active,
            ])->values()->all(),
            'taxRates' => $this->taxRateService->listAll()->map(static fn (TaxRate $rate): array => [
                'id' => $rate->id,
                'code' => $rate->code,
                'name' => $rate->name,
                'rate' => $rate->rate,
                'sunat_code' => $rate->sunat_code ?? '—',
                'is_default' => $rate->is_default,
                'is_active' => $rate->is_active,
            ])->values()->all(),
        ]);
    }
}
