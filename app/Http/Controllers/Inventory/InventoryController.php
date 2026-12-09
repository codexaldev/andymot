<?php

declare(strict_types=1);

namespace App\Http\Controllers\Inventory;

use App\Exceptions\InventoryException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\AdjustStockRequest;
use App\Http\Requests\Inventory\CloseInventoryMonthRequest;
use App\Http\Requests\Inventory\UpdateBranchStockSettingsRequest;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\InventoryClosure;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\StockTransfer;
use App\Models\User;
use App\Services\InventoryService;
use App\Support\Branch\BranchContext;
use App\Support\Math\DecimalCalculator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class InventoryController extends Controller
{
    public function __construct(
        private readonly InventoryService $inventoryService,
        private readonly BranchContext $branchContext,
        private readonly DecimalCalculator $calculator,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! $actor->can('viewAny', BranchStock::class)) {
            abort(403, 'No tienes permisos para consultar el inventario.');
        }

        $canViewCosts = $actor->can('viewCosts', BranchStock::class);
        $lowStockOnly = $request->query('low_stock') === '1';
        $search = is_string($request->query('search')) ? trim($request->query('search')) : '';
        $categoryId = is_numeric($request->query('category_id')) && (int) $request->query('category_id') > 0
            ? (int) $request->query('category_id')
            : null;

        $query = BranchStock::query()
            ->with(['branch', 'product.category'])
            ->orderBy('branch_id')
            ->orderBy('available_stock');

        if ($lowStockOnly) {
            $query->whereColumn('available_stock', '<=', 'min_stock');
        }

        if ($categoryId !== null) {
            $query->whereHas('product', static function ($productQuery) use ($categoryId): void {
                $productQuery->where('product_category_id', $categoryId);
            });
        }

        if ($search !== '') {
            $term = '%'.$search.'%';
            $query->where(static function ($q) use ($term): void {
                $q->where('bin_location', 'like', $term)
                    ->orWhereHas('product', static function ($productQuery) use ($term): void {
                        $productQuery->where('sku', 'like', $term)
                            ->orWhere('bajaj_oem_code', 'like', $term)
                            ->orWhere('name', 'like', $term);
                    });
            });
        }

        $paginator = $query->paginate(20)->withQueryString()->through(function (BranchStock $stock) use ($canViewCosts): array {
            $isLowStock = $this->calculator->isGreaterThan($stock->min_stock, '0')
                && ! $this->calculator->isGreaterThan($stock->available_stock, $stock->min_stock);

            $row = [
                'id' => $stock->id,
                'branch_id' => $stock->branch_id,
                'branch_code' => $stock->branch->code,
                'branch_name' => $stock->branch->name,
                'product_id' => $stock->product_id,
                'sku' => $stock->product->sku,
                'product_name' => $stock->product->name,
                'category_name' => $stock->product->category?->name,
                'base_sale_price' => $this->calculator->roundUnit($stock->product->base_sale_price),
                'preferential_sale_price' => $this->calculator->roundUnit($stock->product->preferential_sale_price),
                'vip_sale_price' => $this->calculator->roundUnit($stock->product->vip_sale_price),
                'sunat_unit_code' => $stock->product->sunat_unit_code->value,
                'is_fractional' => $stock->product->is_fractional,
                'physical_stock' => $this->calculator->roundUnit($stock->physical_stock),
                'reserved_stock' => $this->calculator->roundUnit($stock->reserved_stock),
                'available_stock' => $this->calculator->roundUnit($stock->available_stock),
                'min_stock' => $this->calculator->roundUnit($stock->min_stock),
                'bin_location' => $stock->bin_location ?? '',
                'is_low_stock' => $isLowStock,
            ];

            if ($canViewCosts) {
                $row['average_cost'] = $this->calculator->roundUnit($stock->average_cost);
                $row['total_value'] = $this->calculator->multiply(
                    $stock->physical_stock,
                    $stock->average_cost,
                    DecimalCalculator::SCALE_TOTAL,
                );
            }

            return $row;
        });

        $lowStockCount = BranchStock::query()
            ->where('min_stock', '>', 0)
            ->whereColumn('available_stock', '<=', 'min_stock')
            ->count();

        $totalInventoryValue = null;
        if ($canViewCosts) {
            $allStocks = BranchStock::query()->get(['physical_stock', 'average_cost']);
            $values = [];
            foreach ($allStocks as $item) {
                $values[] = $this->calculator->multiply(
                    $item->physical_stock,
                    $item->average_cost,
                    DecimalCalculator::SCALE_UNIT,
                );
            }
            $totalInventoryValue = $this->calculator->sum($values, DecimalCalculator::SCALE_TOTAL);
        }

        $timezone = (string) config('app.timezone', 'America/Lima');
        $closures = InventoryClosure::query()
            ->with(['branch', 'closer'])
            ->orderByDesc('year')
            ->orderByDesc('month')
            ->limit(24)
            ->get()
            ->map(static fn (InventoryClosure $closure): array => [
                'id' => $closure->id,
                'branch_code' => $closure->branch->code,
                'branch_name' => $closure->branch->name,
                'year' => $closure->year,
                'month' => $closure->month,
                'closed_through_date' => $closure->closed_through_date->format('d/m/Y'),
                'closed_by_name' => $closure->closer->name,
                'closed_at' => $closure->closed_at->copy()->timezone($timezone)->format('d/m/Y H:i'),
                'notes' => $closure->notes ?? '',
            ])
            ->values()
            ->all();

        $products = Product::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'sku', 'name', 'sunat_unit_code', 'is_fractional'])
            ->map(static fn (Product $product): array => [
                'id' => $product->id,
                'sku' => $product->sku,
                'name' => $product->name,
                'sunat_unit_code' => $product->sunat_unit_code->value,
                'is_fractional' => $product->is_fractional,
            ])
            ->values()
            ->all();

        $categories = ProductCategory::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(static fn (ProductCategory $cat): array => [
                'id' => $cat->id,
                'name' => $cat->name,
            ])
            ->values()
            ->all();

        $branches = Branch::query()
            ->where('is_active', true)
            ->orderByDesc('is_main')
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'is_main'])
            ->map(static fn (Branch $b): array => [
                'id' => $b->id,
                'code' => $b->code,
                'name' => $b->name,
                'is_main' => $b->is_main,
            ])
            ->values()
            ->all();

        $recentTransfersQuery = StockTransfer::query()
            ->with(['sourceBranch:id,code,name', 'destinationBranch:id,code,name', 'creator:id,name', 'items'])
            ->orderByDesc('transferred_at')
            ->orderByDesc('id')
            ->limit(15);

        if ($actor->branch_id !== null) {
            $recentTransfersQuery->where(static function ($q) use ($actor): void {
                $q->where('source_branch_id', $actor->branch_id)
                    ->orWhere('destination_branch_id', $actor->branch_id);
            });
        } elseif ($this->branchContext->branchId() !== null) {
            $activeBranchId = $this->branchContext->branchId();
            $recentTransfersQuery->where(static function ($q) use ($activeBranchId): void {
                $q->where('source_branch_id', $activeBranchId)
                    ->orWhere('destination_branch_id', $activeBranchId);
            });
        }

        $recentTransfers = $recentTransfersQuery->get()->map(static fn (StockTransfer $t): array => [
            'id' => $t->id,
            'transfer_number' => $t->transfer_number,
            'source_branch_label' => "{$t->sourceBranch->code} — {$t->sourceBranch->name}",
            'destination_branch_label' => "{$t->destinationBranch->code} — {$t->destinationBranch->name}",
            'created_by_name' => $t->creator->name,
            'items_count' => $t->items->count(),
            'transferred_at' => $t->transferred_at->copy()->timezone($timezone)->format('d/m/Y H:i:s'),
            'receipt_url' => route('inventory.transfers.receipt', $t),
        ])->values()->all();

        $lastTransferReceipt = $request->session()->get('last_transfer_receipt');

        $props = [
            'stocks' => $paginator,
            'closures' => $closures,
            'products' => $products,
            'categories' => $categories,
            'branches' => $branches,
            'recentTransfers' => $recentTransfers,
            'lastTransferReceipt' => is_array($lastTransferReceipt) ? $lastTransferReceipt : null,
            'lowStockCount' => $lowStockCount,
            'canAdjust' => $actor->can('adjust', BranchStock::class) && $this->branchContext->isResolved(),
            'canTransfer' => $actor->can('adjust', BranchStock::class) && count($branches) >= 2,
            'canManagePrices' => $actor->can('managePrices', Product::class),
            'canClosePeriod' => $actor->can('closePeriod', BranchStock::class) && $this->branchContext->isResolved(),
            'canViewCosts' => $canViewCosts,
            'filters' => [
                'search' => $search,
                'category_id' => $categoryId !== null ? (string) $categoryId : '',
                'low_stock' => $lowStockOnly,
            ],
        ];

        if ($canViewCosts) {
            $props['totalInventoryValue'] = $totalInventoryValue;
        }

        return Inertia::render('inventory/index', $props);
    }

    public function adjust(AdjustStockRequest $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $branchId = $this->branchContext->requireBranchId();

        try {
            $documentDate = $request->filled('document_date')
                ? Carbon::parse($request->string('document_date')->toString())
                : now();

            $this->inventoryService->adjustStock(
                actor: $actor,
                branchId: $branchId,
                productId: $request->integer('product_id'),
                direction: $request->string('direction')->toString(),
                quantity: $request->string('quantity')->toString(),
                reason: $request->string('reason')->toString(),
                unitCost: $request->filled('unit_cost') ? $request->string('unit_cost')->toString() : null,
                documentDate: $documentDate,
            );
        } catch (InventoryException $exception) {
            throw ValidationException::withMessages([
                'quantity' => $exception->getMessage(),
            ]);
        }

        return redirect()
            ->route('inventory.index')
            ->with('success', 'Ajuste manual de inventario registrado y auditado en Kardex.');
    }

    public function updateStockSettings(UpdateBranchStockSettingsRequest $request, BranchStock $branchStock): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $this->inventoryService->updateStockSettings(
            actor: $actor,
            stock: $branchStock,
            minStock: $request->string('min_stock')->toString(),
            binLocation: $request->filled('bin_location') ? $request->string('bin_location')->toString() : null,
        );

        return redirect()
            ->route('inventory.index')
            ->with('success', 'Stock mínimo y ubicación actualizados.');
    }

    public function closeMonth(CloseInventoryMonthRequest $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $branchId = $this->branchContext->requireBranchId();

        $this->inventoryService->closeMonth(
            actor: $actor,
            branchId: $branchId,
            year: $request->integer('year'),
            month: $request->integer('month'),
            notes: $request->filled('notes') ? $request->string('notes')->toString() : null,
        );

        return redirect()
            ->route('inventory.index')
            ->with('success', 'Cierre mensual de inventario ejecutado. Fechas anteriores bloqueadas.');
    }
}
