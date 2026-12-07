<?php

declare(strict_types=1);

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\StoreServiceRequest;
use App\Http\Requests\Catalog\UpdateServiceRequest;
use App\Http\Requests\Catalog\UpsertBranchServicePriceRequest;
use App\Models\Service;
use App\Models\User;
use App\Services\ServiceCatalogService;
use App\Support\Branch\BranchContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ServiceController extends Controller
{
    public function __construct(
        private readonly ServiceCatalogService $serviceCatalog,
        private readonly BranchContext $branchContext,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! $actor->can('viewAny', Service::class)) {
            abort(403, 'No tienes permisos para consultar el catálogo de servicios.');
        }

        $branchId = $this->branchContext->branchId();
        $filters = [
            'category' => $request->query('category'),
            'tax_affectation' => $request->query('tax_affectation'),
            'search' => $request->query('search'),
        ];

        $paginator = $this->serviceCatalog->paginate($filters)->through(
            fn (Service $service): array => $this->serviceCatalog->formatForResponse($service, $branchId),
        );

        return Inertia::render('catalog/services', [
            'services' => $paginator,
            'canManage' => $actor->can('create', Service::class) && $this->branchContext->isBranchScoped(),
            'canManageBranchPrices' => $actor->can('manageBranchPrice', Service::class) && $this->branchContext->isBranchScoped(),
            'filters' => [
                'category' => is_string($filters['category']) ? $filters['category'] : '',
                'tax_affectation' => is_string($filters['tax_affectation']) ? $filters['tax_affectation'] : '',
                'search' => is_string($filters['search']) ? $filters['search'] : '',
            ],
        ]);
    }

    public function store(StoreServiceRequest $request): RedirectResponse
    {
        $this->serviceCatalog->create($request->validated());

        return redirect()
            ->route('services.index')
            ->with('success', 'Servicio de mano de obra registrado correctamente.');
    }

    public function update(UpdateServiceRequest $request, Service $service): RedirectResponse
    {
        $this->serviceCatalog->update($service, $request->validated());

        return redirect()
            ->route('services.index')
            ->with('success', 'Datos del servicio actualizados.');
    }

    public function upsertBranchPrice(UpsertBranchServicePriceRequest $request, Service $service): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $this->serviceCatalog->upsertBranchPrice(
            $actor,
            $service,
            $request->string('price')->toString(),
        );

        return redirect()
            ->route('services.index')
            ->with('success', 'Precio por sucursal del servicio actualizado y auditado.');
    }

    public function removeBranchPrice(Request $request, Service $service): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! $actor->can('manageBranchPrice', Service::class)) {
            abort(403, 'No tienes permisos para administrar precios por sucursal.');
        }

        $this->serviceCatalog->removeBranchPrice($actor, $service);

        return redirect()
            ->route('services.index')
            ->with('success', 'Sobrescritura de precio eliminada; se aplica nuevamente el precio base.');
    }
}
