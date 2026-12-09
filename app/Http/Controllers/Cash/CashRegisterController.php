<?php

declare(strict_types=1);

namespace App\Http\Controllers\Cash;

use App\Enums\CashRegisterStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Cash\CloseCashRegisterRequest;
use App\Http\Requests\Cash\OpenCashRegisterRequest;
use App\Http\Requests\Cash\StoreCashMovementRequest;
use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\User;
use App\Services\Cash\CashRegisterService;
use App\Support\Branch\BranchContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class CashRegisterController extends Controller
{
    public function __construct(
        private readonly CashRegisterService $cashRegisterService,
        private readonly BranchContext $branchContext,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! $actor->can('viewAny', CashRegister::class)) {
            abort(403, 'No tienes permisos para consultar Caja Chica.');
        }

        $activeBranchId = $this->branchContext->branchId() ?? $this->branchContext->defaultBranchId();
        $openRegister = $activeBranchId !== null
            ? CashRegister::query()
                ->withoutBranchScope()
                ->with(['branch:id,code,name', 'openedBy:id,name'])
                ->where('branch_id', $activeBranchId)
                ->where('status', CashRegisterStatus::Open->value)
                ->first()
            : null;

        $openSummary = $openRegister instanceof CashRegister
            ? $this->cashRegisterService->summarizeRegister($openRegister)
            : null;

        $activeMovements = $openRegister instanceof CashRegister
            ? CashMovement::query()
                ->with(['recordedBy:id,name', 'payment:id,payment_code,payment_method,status'])
                ->where('cash_register_id', $openRegister->id)
                ->orderByDesc('occurred_at')
                ->orderByDesc('id')
                ->limit(100)
                ->get()
                ->map(static fn (CashMovement $movement): array => [
                    'id' => $movement->id,
                    'direction' => $movement->direction->value,
                    'movement_type' => $movement->movement_type->value,
                    'amount' => $movement->amount,
                    'concept' => $movement->concept,
                    'reference_document' => $movement->reference_document,
                    'notes' => $movement->notes,
                    'payment_code' => $movement->payment?->payment_code,
                    'recorded_by_name' => $movement->recordedBy->name,
                    'occurred_at' => $movement->occurred_at->toDateTimeString(),
                ])
                ->all()
            : [];

        $history = CashRegister::query()
            ->with(['branch:id,code,name', 'openedBy:id,name', 'closedBy:id,name'])
            ->orderByDesc('opened_at')
            ->orderByDesc('id')
            ->paginate(12)
            ->withQueryString()
            ->through(function (CashRegister $register): array {
                $summary = $register->isOpen() ? $this->cashRegisterService->summarizeRegister($register) : null;

                return [
                    'id' => $register->id,
                    'branch_code' => $register->branch->code,
                    'branch_name' => $register->branch->name,
                    'register_code' => $register->register_code,
                    'status' => $register->status->value,
                    'opened_by_name' => $register->openedBy->name,
                    'opened_at' => $register->opened_at->toDateTimeString(),
                    'opening_amount' => $register->opening_amount,
                    'opening_notes' => $register->opening_notes,
                    'closed_by_name' => $register->closedBy?->name,
                    'closed_at' => $register->closed_at?->toDateTimeString(),
                    'expected_closing_amount' => $summary !== null
                        ? $summary['expected_balance']
                        : $register->expected_closing_amount,
                    'counted_closing_amount' => $register->counted_closing_amount,
                    'discrepancy_amount' => $register->discrepancy_amount,
                    'closing_notes' => $register->closing_notes,
                ];
            });

        return Inertia::render('cash/index', [
            'isGlobalReadOnly' => false,
            'openRegister' => $openRegister instanceof CashRegister ? [
                'id' => $openRegister->id,
                'register_code' => $openRegister->register_code,
                'branch_code' => $openRegister->branch->code,
                'branch_name' => $openRegister->branch->name,
                'opened_by_name' => $openRegister->openedBy->name,
                'opened_at' => $openRegister->opened_at->toDateTimeString(),
                'opening_amount' => $openRegister->opening_amount,
                'opening_notes' => $openRegister->opening_notes,
                'summary' => $openSummary,
            ] : null,
            'activeMovements' => $activeMovements,
            'history' => $history,
        ]);
    }

    public function open(OpenCashRegisterRequest $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $explicitBranchId = $request->filled('branch_id') ? $request->integer('branch_id') : null;

        $register = $this->cashRegisterService->openRegister(
            actor: $actor,
            openingAmount: (string) $request->validated('opening_amount'),
            notes: $request->filled('opening_notes') ? $request->string('opening_notes')->toString() : null,
            explicitBranchId: $this->branchContext->isGlobal() ? $explicitBranchId : null,
        );

        return redirect()
            ->back()
            ->with('success', "Caja {$register->register_code} abierta con S/ {$register->opening_amount}.");
    }

    public function storeMovement(StoreCashMovementRequest $request, CashRegister $cashRegister): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $movement = $this->cashRegisterService->recordManualMovement(
            actor: $actor,
            cashRegister: $cashRegister,
            data: $request->validated(),
            explicitBranchId: $this->branchContext->isGlobal() ? $cashRegister->branch_id : null,
        );

        return redirect()
            ->back()
            ->with('success', "Movimiento manual por S/ {$movement->amount} registrado en caja {$cashRegister->register_code}.");
    }

    public function close(CloseCashRegisterRequest $request, CashRegister $cashRegister): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $closed = $this->cashRegisterService->closeRegister(
            actor: $actor,
            cashRegister: $cashRegister,
            countedClosingAmount: (string) $request->validated('counted_closing_amount'),
            closingNotes: $request->filled('closing_notes') ? $request->string('closing_notes')->toString() : null,
            explicitBranchId: $this->branchContext->isGlobal() ? $cashRegister->branch_id : null,
        );

        $discrepancyMessage = $closed->discrepancy_amount !== '0.00'
            ? " (descuadre auditado: S/ {$closed->discrepancy_amount})"
            : ' (arqueo cuadrado)';

        return redirect()
            ->back()
            ->with('success', "Caja {$closed->register_code} cerrada correctamente{$discrepancyMessage}.");
    }
}
