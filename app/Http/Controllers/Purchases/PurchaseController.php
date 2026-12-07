<?php

declare(strict_types=1);

namespace App\Http\Controllers\Purchases;

use App\Exceptions\InventoryException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Purchases\ReturnPurchaseItemRequest;
use App\Http\Requests\Purchases\StorePurchaseRequest;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Supplier;
use App\Models\User;
use App\Services\CompanySettingsService;
use App\Services\PurchaseService;
use App\Support\Branch\BranchContext;
use App\Support\Math\DecimalCalculator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class PurchaseController extends Controller
{
    public function __construct(
        private readonly PurchaseService $purchaseService,
        private readonly CompanySettingsService $companySettingsService,
        private readonly BranchContext $branchContext,
        private readonly DecimalCalculator $calculator,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! $actor->can('viewAny', Purchase::class)) {
            abort(403, 'No tienes permisos para consultar compras.');
        }

        $filters = [
            'supplier_id' => $request->query('supplier_id'),
            'document_type' => $request->query('document_type'),
            'payment_condition' => $request->query('payment_condition'),
            'date_from' => $request->query('date_from'),
            'date_to' => $request->query('date_to'),
            'search' => $request->query('search'),
        ];

        $companySetting = $this->companySettingsService->getSetting();
        $discriminatesIgv = $companySetting->tax_regime->discriminatesIgv();
        $timezone = (string) config('app.timezone', 'America/Lima');

        $paginator = $this->purchaseService->paginate($filters)->through(static fn (Purchase $purchase): array => [
            'id' => $purchase->id,
            'branch_code' => $purchase->branch->code,
            'branch_name' => $purchase->branch->name,
            'supplier_id' => $purchase->supplier_id,
            'supplier_ruc' => $purchase->supplier->ruc,
            'supplier_name' => $purchase->supplier->business_name,
            'document_type' => $purchase->document_type->value,
            'document_series' => $purchase->document_series,
            'document_number' => $purchase->document_number,
            'full_document_number' => $purchase->fullDocumentNumber(),
            'currency_code' => $purchase->currency_code->value,
            'exchange_rate' => $purchase->exchange_rate,
            'issued_at' => $purchase->issued_at->format('d/m/Y'),
            'received_at' => $purchase->received_at->copy()->timezone($timezone)->format('d/m/Y H:i'),
            'payment_condition' => $purchase->payment_condition->value,
            'due_date' => $purchase->due_date?->format('d/m/Y'),
            'is_tax_credit_eligible' => $purchase->is_tax_credit_eligible,
            'subtotal' => $purchase->subtotal,
            'tax_amount' => $purchase->tax_amount,
            'total' => $purchase->total,
            'total_pen' => $purchase->total_pen,
            'user_name' => $purchase->user->name,
            'notes' => $purchase->notes ?? '',
            'items' => $purchase->items->map(static fn (PurchaseItem $item): array => [
                'id' => $item->id,
                'product_id' => $item->product_id,
                'sku' => $item->product->sku,
                'product_name' => $item->product->name,
                'sunat_unit_code' => $item->product->sunat_unit_code->value,
                'quantity' => $item->quantity,
                'unit_cost' => $item->unit_cost,
                'unit_cost_pen' => $item->unit_cost_pen,
                'tax_affectation' => $item->tax_affectation->value,
                'line_subtotal' => $item->line_subtotal,
                'line_tax' => $item->line_tax,
                'line_total' => $item->line_total,
            ])->values()->all(),
        ]);

        // Referential IGV tax credit summary strictly hidden under NRUS (R-TAX-01 / R-TAX-02).
        $taxCreditPenTotal = null;
        if ($discriminatesIgv) {
            $eligiblePurchases = Purchase::query()
                ->where('is_tax_credit_eligible', true)
                ->get(['tax_amount', 'currency_code', 'exchange_rate']);

            $creditParts = [];
            foreach ($eligiblePurchases as $p) {
                $creditParts[] = $p->currency_code->value === 'PEN'
                    ? $p->tax_amount
                    : $this->calculator->multiply($p->tax_amount, $p->exchange_rate, DecimalCalculator::SCALE_TOTAL);
            }
            $taxCreditPenTotal = $this->calculator->sum($creditParts, DecimalCalculator::SCALE_TOTAL);
        }

        $suppliers = Supplier::query()
            ->where('is_active', true)
            ->orderBy('business_name')
            ->get(['id', 'ruc', 'business_name'])
            ->map(static fn (Supplier $supplier): array => [
                'id' => $supplier->id,
                'ruc' => $supplier->ruc,
                'business_name' => $supplier->business_name,
            ])
            ->values()
            ->all();

        $products = Product::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'sku', 'name', 'sunat_unit_code', 'is_fractional', 'tax_affectation', 'cost_price'])
            ->map(static fn (Product $product): array => [
                'id' => $product->id,
                'sku' => $product->sku,
                'name' => $product->name,
                'sunat_unit_code' => $product->sunat_unit_code->value,
                'is_fractional' => $product->is_fractional,
                'tax_affectation' => $product->tax_affectation->value,
                'cost_price' => $product->cost_price,
            ])
            ->values()
            ->all();

        return Inertia::render('purchases/index', [
            'purchases' => $paginator,
            'suppliers' => $suppliers,
            'products' => $products,
            'canCreate' => $actor->can('create', Purchase::class) && $this->branchContext->isBranchScoped(),
            'taxRegime' => $companySetting->tax_regime->value,
            'discriminatesIgv' => $discriminatesIgv,
            'taxCreditPenTotal' => $taxCreditPenTotal,
            'filters' => [
                'supplier_id' => is_string($filters['supplier_id']) ? $filters['supplier_id'] : '',
                'document_type' => is_string($filters['document_type']) ? $filters['document_type'] : '',
                'payment_condition' => is_string($filters['payment_condition']) ? $filters['payment_condition'] : '',
                'date_from' => is_string($filters['date_from']) ? $filters['date_from'] : '',
                'date_to' => is_string($filters['date_to']) ? $filters['date_to'] : '',
                'search' => is_string($filters['search']) ? $filters['search'] : '',
            ],
        ]);
    }

    public function store(StorePurchaseRequest $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $this->purchaseService->create($actor, $request->validated());
        } catch (InventoryException $exception) {
            throw ValidationException::withMessages([
                'issued_at' => $exception->getMessage(),
            ]);
        }

        return redirect()
            ->route('purchases.index')
            ->with('success', 'Compra registrada con ingreso automático a stock, Kardex y recálculo de CPP.');
    }

    public function returnItem(ReturnPurchaseItemRequest $request, Purchase $purchase): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $returnDate = $request->filled('return_date')
                ? Carbon::parse($request->string('return_date')->toString())
                : now();

            $this->purchaseService->returnPurchaseItem(
                actor: $actor,
                purchase: $purchase,
                purchaseItemId: $request->integer('purchase_item_id'),
                quantity: $request->string('quantity')->toString(),
                reason: $request->string('reason')->toString(),
                returnDate: $returnDate,
            );
        } catch (InventoryException $exception) {
            throw ValidationException::withMessages([
                'quantity' => $exception->getMessage(),
            ]);
        }

        return redirect()
            ->route('purchases.index')
            ->with('success', 'Devolución a proveedor registrada en Kardex con recálculo exacto de CPP.');
    }

    public function priceHistory(Request $request, Product $product): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! $actor->can('viewAny', Purchase::class) || ! $actor->can('costs.view')) {
            abort(403, 'No tienes permisos para consultar historial de costos de compra.');
        }

        $branchId = $this->branchContext->branchId();
        $history = $this->purchaseService->priceHistoryForProduct($branchId, $product->id)->map(static fn (PurchaseItem $item): array => [
            'id' => $item->id,
            'branch_code' => $item->branch->code,
            'issued_at' => $item->purchase->issued_at->format('d/m/Y'),
            'supplier_name' => $item->purchase->supplier->business_name,
            'document' => $item->purchase->fullDocumentNumber(),
            'currency_code' => $item->purchase->currency_code->value,
            'exchange_rate' => $item->purchase->exchange_rate,
            'quantity' => $item->quantity,
            'unit_cost' => $item->unit_cost,
            'unit_cost_pen' => $item->unit_cost_pen,
        ])->values()->all();

        return response()->json([
            'product' => [
                'id' => $product->id,
                'sku' => $product->sku,
                'name' => $product->name,
            ],
            'data' => $history,
        ]);
    }
}
