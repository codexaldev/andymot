<?php

declare(strict_types=1);

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\StoreStockTransferRequest;
use App\Models\BranchStock;
use App\Models\StockTransfer;
use App\Models\User;
use App\Services\CompanySettingsService;
use App\Services\Inventory\StockTransferService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class StockTransferController extends Controller
{
    public function __construct(
        private readonly StockTransferService $transferService,
        private readonly CompanySettingsService $companySettingsService,
    ) {}

    public function store(StoreStockTransferRequest $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validated();

        if ($actor->branch_id !== null && (int) $validated['source_branch_id'] !== $actor->branch_id) {
            abort(403, 'Solo puedes trasladar stock desde tu sede asignada.');
        }

        /** @var list<array{product_id: int, quantity: string|int|float}> $items */
        $items = $validated['items'];

        $transfer = $this->transferService->transfer(
            actor: $actor,
            sourceBranchId: (int) $validated['source_branch_id'],
            destinationBranchId: (int) $validated['destination_branch_id'],
            items: $items,
            notes: isset($validated['notes']) && is_string($validated['notes']) ? $validated['notes'] : null,
        );

        return redirect()
            ->route('inventory.index')
            ->with('success', "Traslado {$transfer->transfer_number} ejecutado correctamente. Boleta de traslado generada.")
            ->with('last_transfer_receipt', [
                'id' => $transfer->id,
                'transfer_number' => $transfer->transfer_number,
                'receipt_url' => route('inventory.transfers.receipt', $transfer),
            ]);
    }

    public function receipt(Request $request, StockTransfer $stockTransfer): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! $actor->can('viewAny', BranchStock::class)) {
            abort(403, 'No tienes permisos para consultar boletas de traslado.');
        }

        if (
            $actor->branch_id !== null
            && $stockTransfer->source_branch_id !== $actor->branch_id
            && $stockTransfer->destination_branch_id !== $actor->branch_id
        ) {
            abort(403, 'No tienes acceso a esta boleta de traslado.');
        }

        $stockTransfer->load(['sourceBranch', 'destinationBranch', 'creator', 'items.product']);
        $company = $this->companySettingsService->getSetting();
        $timezone = (string) config('app.timezone', 'America/Lima');

        return response()->view('pdf.stock-transfer-receipt', [
            'transfer' => $stockTransfer,
            'company' => $company,
            'transferredAtFormatted' => $stockTransfer->transferred_at->copy()->timezone($timezone)->format('d/m/Y H:i:s'),
        ]);
    }
}
