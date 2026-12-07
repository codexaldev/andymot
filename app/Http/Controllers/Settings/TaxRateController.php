<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\StoreTaxRateRequest;
use App\Http\Requests\Settings\UpdateTaxRateRequest;
use App\Models\TaxRate;
use App\Services\TaxRateService;
use Illuminate\Http\RedirectResponse;

final class TaxRateController extends Controller
{
    public function __construct(
        private readonly TaxRateService $taxRateService,
    ) {}

    public function store(StoreTaxRateRequest $request): RedirectResponse
    {
        $this->taxRateService->create($request->validated());

        return redirect()
            ->route('settings.company.edit')
            ->with('success', 'Tasa de impuesto registrada correctamente.');
    }

    public function update(UpdateTaxRateRequest $request, TaxRate $taxRate): RedirectResponse
    {
        $this->taxRateService->update($taxRate, $request->validated());

        return redirect()
            ->route('settings.company.edit')
            ->with('success', 'Tasa de impuesto actualizada correctamente.');
    }
}
