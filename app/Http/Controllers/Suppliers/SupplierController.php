<?php

declare(strict_types=1);

namespace App\Http\Controllers\Suppliers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Suppliers\StoreSupplierRequest;
use App\Http\Requests\Suppliers\UpdateSupplierRequest;
use App\Models\Supplier;
use App\Models\User;
use App\Services\SupplierService;
use App\Support\Branch\BranchContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class SupplierController extends Controller
{
    public function __construct(
        private readonly SupplierService $supplierService,
        private readonly BranchContext $branchContext,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! $actor->can('viewAny', Supplier::class)) {
            abort(403, 'No tienes permisos para consultar proveedores.');
        }

        $filters = [
            'search' => $request->query('search'),
        ];

        $paginator = $this->supplierService->paginate($filters)->through(static fn (Supplier $supplier): array => [
            'id' => $supplier->id,
            'ruc' => $supplier->ruc,
            'business_name' => $supplier->business_name,
            'trade_name' => $supplier->trade_name ?? '',
            'contact_name' => $supplier->contact_name ?? '',
            'phone' => $supplier->phone ?? '',
            'email' => $supplier->email ?? '',
            'address' => $supplier->address ?? '',
            'notes' => $supplier->notes ?? '',
            'is_active' => $supplier->is_active,
        ]);

        return Inertia::render('suppliers/index', [
            'suppliers' => $paginator,
            'canManage' => $actor->can('create', Supplier::class) && $this->branchContext->isBranchScoped(),
            'filters' => [
                'search' => is_string($filters['search']) ? $filters['search'] : '',
            ],
        ]);
    }

    public function store(StoreSupplierRequest $request): RedirectResponse
    {
        $this->supplierService->create($request->validated());

        return redirect()
            ->route('suppliers.index')
            ->with('success', 'Proveedor registrado correctamente.');
    }

    public function update(UpdateSupplierRequest $request, Supplier $supplier): RedirectResponse
    {
        $this->supplierService->update($supplier, $request->validated());

        return redirect()
            ->route('suppliers.index')
            ->with('success', 'Datos del proveedor actualizados.');
    }
}
