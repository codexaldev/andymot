<?php

declare(strict_types=1);

namespace App\Http\Controllers\Workshop;

use App\Http\Controllers\Controller;
use App\Http\Requests\Workshop\StoreMaintenanceKitRequest;
use App\Http\Requests\Workshop\UpdateMaintenanceKitRequest;
use App\Models\MaintenanceKit;
use App\Models\Product;
use App\Models\Service;
use App\Models\User;
use App\Services\CatalogPriceResolver;
use App\Services\Workshop\MaintenanceKitService;
use App\Support\Branch\BranchContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class MaintenanceKitController extends Controller
{
    public function __construct(
        private readonly MaintenanceKitService $kitService,
        private readonly CatalogPriceResolver $priceResolver,
        private readonly BranchContext $branchContext,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! $actor->can('viewAny', MaintenanceKit::class)) {
            abort(403, 'No tienes permisos para consultar los kits de mantenimiento.');
        }

        $branchId = $this->branchContext->branchId();
        $search = is_string($request->query('search')) ? trim($request->query('search')) : '';

        $kits = $this->kitService->list(['search' => $search])
            ->map(fn (MaintenanceKit $kit): array => $this->kitService->formatKit($kit, $branchId))
            ->values()
            ->all();

        $products = Product::query()
            ->where('is_active', true)
            ->with('branchPrices')
            ->orderBy('name')
            ->get()
            ->map(fn (Product $product): array => [
                'id' => $product->id,
                'sku' => $product->sku,
                'name' => $product->name,
                'sunat_unit_code' => $product->sunat_unit_code->value,
                'is_fractional' => $product->is_fractional,
                'effective_price' => $this->priceResolver->resolveProductPrice($product, $branchId)['effective_price'],
            ])
            ->values()
            ->all();

        $services = Service::query()
            ->where('is_active', true)
            ->with('branchPrices')
            ->orderBy('name')
            ->get()
            ->map(fn (Service $service): array => [
                'id' => $service->id,
                'code' => $service->code,
                'name' => $service->name,
                'effective_price' => $this->priceResolver->resolveServicePrice($service, $branchId)['effective_price'],
            ])
            ->values()
            ->all();

        return Inertia::render('workshop/maintenance-kits', [
            'kits' => $kits,
            'products' => $products,
            'services' => $services,
            'canManage' => $actor->can('create', MaintenanceKit::class) && $this->branchContext->isBranchScoped(),
            'filters' => [
                'search' => $search,
            ],
        ]);
    }

    public function store(StoreMaintenanceKitRequest $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $kit = $this->kitService->create($actor, $request->validated());

        return redirect()
            ->route('maintenance-kits.index')
            ->with('success', "Kit de mantenimiento {$kit->code} creado correctamente.");
    }

    public function update(UpdateMaintenanceKitRequest $request, MaintenanceKit $maintenanceKit): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $kit = $this->kitService->update($actor, $maintenanceKit, $request->validated());

        return redirect()
            ->route('maintenance-kits.index')
            ->with('success', "Kit de mantenimiento {$kit->code} actualizado correctamente.");
    }
}
