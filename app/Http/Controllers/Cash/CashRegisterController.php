<?php

declare(strict_types=1);

namespace App\Http\Controllers\Cash;

use App\Enums\CashRegisterStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Http\Requests\Cash\CloseCashRegisterRequest;
use App\Http\Requests\Cash\OpenCashRegisterRequest;
use App\Http\Requests\Cash\StoreCashMovementRequest;
use App\Models\Bank;
use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Payment;
use App\Models\User;
use App\Models\YapeAccount;
use App\Services\Billing\InvoiceBalanceService;
use App\Services\Billing\PaymentService;
use App\Services\Cash\CashRegisterService;
use App\Support\Branch\BranchContext;
use App\Support\Math\DecimalCalculator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class CashRegisterController extends Controller
{
    public function __construct(
        private readonly CashRegisterService $cashRegisterService,
        private readonly InvoiceBalanceService $invoiceBalanceService,
        private readonly PaymentService $paymentService,
        private readonly BranchContext $branchContext,
        private readonly DecimalCalculator $calculator,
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

        $timezone = (string) config('app.timezone', 'America/Lima');

        $issuedInvoices = Invoice::query()
            ->with([
                'branch:id,code,name',
                'issuer:id,name',
                'serviceOrder' => static fn ($q) => $q->withoutBranchScope()->with('vehicle:id,plate,brand,model'),
                'items',
            ])
            ->where('status', InvoiceStatus::Issued->value)
            ->orderByDesc('issued_at')
            ->orderByDesc('id')
            ->limit(60)
            ->get();

        $invoiceSummaries = $this->invoiceBalanceService->summarizeInvoices($issuedInvoices);

        $pendingInvoices = $issuedInvoices
            ->filter(function (Invoice $inv) use ($invoiceSummaries): bool {
                $summary = $invoiceSummaries[$inv->id] ?? null;

                return $summary !== null && $this->calculator->isPositive($summary['balance_due']);
            })
            ->map(static function (Invoice $inv) use ($invoiceSummaries, $timezone): array {
                $summary = $invoiceSummaries[$inv->id];

                return [
                    'id' => $inv->id,
                    'branch_id' => $inv->branch_id,
                    'branch_code' => $inv->branch->code,
                    'branch_name' => $inv->branch->name,
                    'full_number' => $inv->full_number,
                    'document_type' => $inv->document_type->value,
                    'price_tier' => $inv->price_tier->value,
                    'client_name' => $inv->client_name,
                    'vehicle_plate' => $inv->serviceOrder?->vehicle->plate,
                    'issued_by_name' => $inv->issuer->name,
                    'issued_at' => $inv->issued_at->copy()->timezone($timezone)->format('d/m/Y H:i'),
                    'total' => $inv->total,
                    'paid_amount' => $summary['paid_amount'],
                    'balance_due' => $summary['balance_due'],
                    'items' => $inv->items->map(static fn (InvoiceItem $item): array => [
                        'id' => $item->id,
                        'code' => $item->code,
                        'description' => $item->description,
                        'quantity' => $item->quantity,
                        'unit_price' => $item->unit_price,
                        'line_total' => $item->line_total,
                    ])->values()->all(),
                ];
            })
            ->values()
            ->all();

        $banks = Bank::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'code', 'short_name'])
            ->map(static fn (Bank $b): array => [
                'id' => $b->id,
                'code' => $b->code,
                'short_name' => $b->short_name,
            ])
            ->values()
            ->all();

        $yapeAccounts = YapeAccount::query()
            ->where('is_active', true)
            ->orderBy('provider')
            ->orderBy('alias')
            ->get(['id', 'provider', 'alias', 'phone_number'])
            ->map(static fn (YapeAccount $acc): array => [
                'id' => $acc->id,
                'provider' => $acc->provider->value,
                'alias' => $acc->alias,
                'phone_number' => $acc->phone_number,
            ])
            ->values()
            ->all();

        return Inertia::render('cash/index', [
            'isGlobalReadOnly' => false,
            'canCollect' => $actor->can('create', Payment::class),
            'pendingInvoices' => $pendingInvoices,
            'banks' => $banks,
            'yapeAccounts' => $yapeAccounts,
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

    public function collectInvoice(Request $request, Invoice $invoice): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! $actor->can('create', Payment::class) || ! $actor->can('view', $invoice)) {
            abort(403, 'No tienes permisos para cobrar esta boleta en Caja.');
        }

        $validated = $request->validate([
            'payment_method' => ['required', 'string', Rule::enum(PaymentMethod::class)],
            'bank_id' => ['nullable', 'integer', Rule::exists('banks', 'id')],
            'yape_account_id' => ['nullable', 'integer', Rule::exists('yape_accounts', 'id')],
            'reference_number' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $summary = $this->invoiceBalanceService->summarizeInvoice($invoice);
        $balanceDue = $summary['balance_due'];

        if (! $this->calculator->isPositive($balanceDue)) {
            throw ValidationException::withMessages([
                'invoice' => "La boleta #{$invoice->full_number} ya se encuentra cobrada.",
            ]);
        }

        $this->paymentService->recordCustomerPayment(
            actor: $actor,
            data: [
                'client_id' => $invoice->client_id,
                'payment_method' => $validated['payment_method'],
                'bank_id' => $validated['bank_id'] ?? null,
                'yape_account_id' => $validated['yape_account_id'] ?? null,
                'reference_number' => $validated['reference_number'] ?? null,
                'notes' => isset($validated['notes']) && is_string($validated['notes']) && trim($validated['notes']) !== ''
                    ? trim($validated['notes'])
                    : "Cobro en Caja de Boleta #{$invoice->full_number}",
                'amount' => $balanceDue,
                'allocations' => [
                    [
                        'invoice_id' => $invoice->id,
                        'amount' => $balanceDue,
                    ],
                ],
            ],
            explicitBranchId: $invoice->branch_id,
        );

        return redirect()
            ->back()
            ->with('success', "Boleta #{$invoice->full_number} cobrada y cerrada correctamente por S/ {$balanceDue}.");
    }
}
