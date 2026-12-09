<?php

declare(strict_types=1);

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\StoreProductRequest;
use App\Http\Requests\Catalog\UpdateProductPricesRequest;
use App\Http\Requests\Catalog\UpdateProductRequest;
use App\Http\Requests\Catalog\UpsertBranchProductPriceRequest;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use App\Services\ProductCategoryService;
use App\Services\ProductService;
use App\Support\Branch\BranchContext;
use App\Support\Math\DecimalCalculator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ProductController extends Controller
{
    public function __construct(
        private readonly ProductService $productService,
        private readonly ProductCategoryService $categoryService,
        private readonly BranchContext $branchContext,
        private readonly DecimalCalculator $calculator,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! $actor->can('viewAny', Product::class)) {
            abort(403, 'No tienes permisos para consultar el catálogo de repuestos.');
        }

        $branchId = $this->branchContext->branchId();
        $canViewCosts = $actor->can('viewCosts', Product::class);

        $filters = [
            'category_id' => $request->query('category_id'),
            'origin' => $request->query('origin'),
            'tax_affectation' => $request->query('tax_affectation'),
            'search' => $request->query('search'),
        ];

        $paginator = $this->productService->paginate($filters)->through(
            fn (Product $product): array => $this->productService->formatForResponse($product, $branchId, $canViewCosts),
        );

        $categories = $this->categoryService->list()->map(static fn (ProductCategory $cat): array => [
            'id' => $cat->id,
            'name' => $cat->name,
            'slug' => $cat->slug,
            'description' => $cat->description ?? '',
            'is_active' => $cat->is_active,
            'products_count' => (int) ($cat->products_count ?? 0),
        ])->values()->all();

        return Inertia::render('catalog/products', [
            'products' => $paginator,
            'categories' => $categories,
            'canManage' => $actor->can('create', Product::class) && $this->branchContext->isResolved(),
            'canManagePrices' => $actor->can('managePrices', Product::class),
            'canManageBranchPrices' => $actor->can('manageBranchPrice', Product::class) && $this->branchContext->isResolved(),
            'canViewCosts' => $canViewCosts,
            'filters' => [
                'category_id' => is_string($filters['category_id']) ? $filters['category_id'] : '',
                'origin' => is_string($filters['origin']) ? $filters['origin'] : '',
                'tax_affectation' => is_string($filters['tax_affectation']) ? $filters['tax_affectation'] : '',
                'search' => is_string($filters['search']) ? $filters['search'] : '',
            ],
        ]);
    }

    /**
     * JSON catalog lookup strictly omitting cost_price and margins for roles without costs.view (CA-04-01).
     */
    public function lookup(Request $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! $actor->can('viewAny', Product::class)) {
            abort(403, 'No tienes permisos para consultar el catálogo de repuestos.');
        }

        $branchId = $this->branchContext->branchId();
        $canViewCosts = $actor->can('viewCosts', Product::class);
        $search = is_string($request->query('search')) ? $request->query('search') : '';

        $items = $this->productService->lookup($search)->map(
            fn (Product $product): array => $this->productService->formatForResponse($product, $branchId, $canViewCosts),
        )->values()->all();

        return response()->json([
            'data' => $items,
        ]);
    }

    public function store(StoreProductRequest $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validated();

        if (! $actor->isGeneralAdmin() && (isset($validated['preferential_sale_price']) || isset($validated['vip_sale_price']))) {
            abort(403, 'Únicamente el Administrador puede configurar los precios del producto.');
        }

        $this->productService->create($validated);

        return redirect()
            ->route('products.index')
            ->with('success', 'Repuesto registrado correctamente en el catálogo.');
    }

    public function update(UpdateProductRequest $request, Product $product): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validated();

        if (! $actor->isGeneralAdmin()) {
            $baseChanged = isset($validated['base_sale_price'])
                && $this->calculator->compare((string) $validated['base_sale_price'], $product->base_sale_price) !== 0;
            $prefChanged = isset($validated['preferential_sale_price'])
                && $this->calculator->compare((string) $validated['preferential_sale_price'], $product->preferential_sale_price) !== 0;
            $vipChanged = isset($validated['vip_sale_price'])
                && $this->calculator->compare((string) $validated['vip_sale_price'], $product->vip_sale_price) !== 0;

            if ($baseChanged || $prefChanged || $vipChanged) {
                abort(403, 'Únicamente el Administrador puede modificar los precios de los productos.');
            }
        }

        $this->productService->update($product, $validated);

        return redirect()
            ->route('products.index')
            ->with('success', 'Datos del repuesto actualizados.');
    }

    public function updatePrices(UpdateProductPricesRequest $request, Product $product): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $this->productService->updatePrices($actor, $product, $request->validated());

        return back()->with('success', "Precios actualizados para {$product->name}.");
    }

    public function upsertBranchPrice(UpsertBranchProductPriceRequest $request, Product $product): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $this->productService->upsertBranchPrice(
            $actor,
            $product,
            $request->string('sale_price')->toString(),
        );

        return redirect()
            ->route('products.index')
            ->with('success', 'Precio por sucursal actualizado y auditado correctamente.');
    }

    public function removeBranchPrice(Request $request, Product $product): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! $actor->can('manageBranchPrice', Product::class)) {
            abort(403, 'No tienes permisos para administrar precios por sucursal.');
        }

        $this->productService->removeBranchPrice($actor, $product);

        return redirect()
            ->route('products.index')
            ->with('success', 'Sobrescritura de precio eliminada; se aplica nuevamente el precio base.');
    }
}
