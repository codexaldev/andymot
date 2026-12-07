<?php

declare(strict_types=1);

namespace App\Http\Controllers\Inventory;

use App\Enums\StockMovementType;
use App\Http\Controllers\Controller;
use App\Models\BranchStock;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\Math\DecimalCalculator;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class KardexController extends Controller
{
    public function __construct(
        private readonly DecimalCalculator $calculator,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! $actor->can('viewAny', BranchStock::class)) {
            abort(403, 'No tienes permisos para consultar el Kardex.');
        }

        $canViewCosts = $actor->can('viewCosts', BranchStock::class);
        $productId = is_numeric($request->query('product_id')) ? (int) $request->query('product_id') : null;
        $movementType = is_string($request->query('movement_type')) ? $request->query('movement_type') : '';
        $dateFrom = is_string($request->query('date_from')) ? trim($request->query('date_from')) : '';
        $dateTo = is_string($request->query('date_to')) ? trim($request->query('date_to')) : '';

        $query = StockMovement::query()
            ->with(['branch', 'product', 'user'])
            ->orderByDesc('movement_date')
            ->orderByDesc('id');

        if ($productId !== null && $productId > 0) {
            $query->where('product_id', $productId);
        }

        if ($movementType !== '' && in_array($movementType, StockMovementType::values(), true)) {
            $query->where('movement_type', $movementType);
        }

        if ($dateFrom !== '') {
            $query->whereDate('document_date', '>=', $dateFrom);
        }

        if ($dateTo !== '') {
            $query->whereDate('document_date', '<=', $dateTo);
        }

        $timezone = (string) config('app.timezone', 'America/Lima');

        $paginator = $query->paginate(25)->withQueryString()->through(function (StockMovement $movement) use ($canViewCosts, $timezone): array {
            $row = [
                'id' => $movement->id,
                'branch_code' => $movement->branch->code,
                'branch_name' => $movement->branch->name,
                'product_id' => $movement->product_id,
                'sku' => $movement->product->sku,
                'product_name' => $movement->product->name,
                'sunat_unit_code' => $movement->product->sunat_unit_code->value,
                'movement_type' => $movement->movement_type->value,
                'direction' => $movement->movement_type->direction(),
                'quantity' => $this->calculator->roundUnit($movement->quantity),
                'stock_before' => $this->calculator->roundUnit($movement->stock_before),
                'stock_after' => $this->calculator->roundUnit($movement->stock_after),
                'movement_date' => $movement->movement_date->copy()->timezone($timezone)->format('d/m/Y H:i'),
                'document_date' => $movement->document_date->format('d/m/Y'),
                'reference_type' => $movement->reference_type !== null ? class_basename($movement->reference_type) : null,
                'reference_id' => $movement->reference_id,
                'user_name' => $movement->user !== null ? $movement->user->name : 'Sistema',
                'notes' => $movement->notes ?? '',
            ];

            // Strictly omit cost columns when user lacks costs.view (R-RBAC-03 / CA-04-01).
            if ($canViewCosts) {
                $row['unit_cost'] = $this->calculator->roundUnit($movement->unit_cost);
                $row['total_cost'] = $this->calculator->roundUnit($movement->total_cost);
                $row['avg_cost_before'] = $this->calculator->roundUnit($movement->avg_cost_before);
                $row['avg_cost_after'] = $this->calculator->roundUnit($movement->avg_cost_after);
            }

            return $row;
        });

        $products = Product::query()
            ->orderBy('name')
            ->get(['id', 'sku', 'name'])
            ->map(static fn (Product $product): array => [
                'id' => $product->id,
                'sku' => $product->sku,
                'name' => $product->name,
            ])
            ->values()
            ->all();

        return Inertia::render('inventory/kardex', [
            'movements' => $paginator,
            'products' => $products,
            'canViewCosts' => $canViewCosts,
            'filters' => [
                'product_id' => $productId !== null ? (string) $productId : '',
                'movement_type' => $movementType,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
            ],
        ]);
    }
}
