<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\DocumentSeries\StoreDocumentSeriesRequest;
use App\Http\Requests\DocumentSeries\UpdateDocumentSeriesRequest;
use App\Models\DocumentSeries;
use App\Models\User;
use App\Services\CompanySettingsService;
use App\Services\DocumentSeriesService;
use App\Support\Branch\BranchContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class DocumentSeriesController extends Controller
{
    public function __construct(
        private readonly DocumentSeriesService $seriesService,
        private readonly CompanySettingsService $companySettingsService,
        private readonly BranchContext $branchContext,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! $actor->can('viewAny', DocumentSeries::class)) {
            abort(403, 'No tienes permisos para consultar series documentales.');
        }

        $companySetting = $this->companySettingsService->getSetting();
        $allowsFacturas = $companySetting->tax_regime->allowsFacturas();

        $items = $this->seriesService->list()->map(static fn (DocumentSeries $series): array => [
            'id' => $series->id,
            'branch_id' => $series->branch_id,
            'branch_name' => $series->branch->name,
            'branch_code' => $series->branch->code,
            'document_type' => $series->document_type->value,
            'series' => $series->series,
            'current_number' => $series->current_number,
            'padding_length' => $series->padding_length,
            'next_number_preview' => $series->nextNumberPreview(),
            'is_internal' => $series->document_type->isInternal(),
            'is_electronic_sunat' => $series->document_type->isElectronicSunat(),
            'blocked_by_nrus' => $series->document_type->requiresFacturaEligibility() && ! $allowsFacturas,
            'is_default' => $series->is_default,
            'is_active' => $series->is_active,
        ])->values()->all();

        return Inertia::render('settings/document-series', [
            'seriesList' => $items,
            'canManage' => $actor->can('create', DocumentSeries::class) && $this->branchContext->isBranchScoped(),
            'taxRegime' => $companySetting->tax_regime->value,
            'allowsFacturas' => $allowsFacturas,
        ]);
    }

    public function store(StoreDocumentSeriesRequest $request): RedirectResponse
    {
        $this->seriesService->create($request->validated());

        return redirect()
            ->route('settings.document-series.index')
            ->with('success', 'Serie documental registrada para la sucursal activa.');
    }

    public function update(UpdateDocumentSeriesRequest $request, DocumentSeries $documentSeries): RedirectResponse
    {
        $this->seriesService->update($documentSeries, $request->validated());

        return redirect()
            ->route('settings.document-series.index')
            ->with('success', 'Serie documental actualizada.');
    }
}
