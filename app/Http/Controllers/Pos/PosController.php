<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pos;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pos\StorePosSaleRequest;
use App\Models\Bank;
use App\Models\CashRegister;
use App\Models\Client;
use App\Models\PaymentTerm;
use App\Models\TaxRate;
use App\Models\User;
use App\Models\YapeAccount;
use App\Services\Cash\CashRegisterService;
use App\Services\CompanySettingsService;
use App\Services\Pos\PosService;
use App\Support\Branch\BranchContext;
use App\Support\Math\DecimalCalculator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class PosController extends Controller
{
    public function __construct(
        private readonly PosService $posService,
        private readonly CompanySettingsService $companySettingsService,
        private readonly CashRegisterService $cashRegisterService,
        private readonly BranchContext $branchContext,
        private readonly DecimalCalculator $calculator,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! $actor->can('pos.use')) {
            abort(403, 'No tienes permisos para acceder al Punto de Venta (POS).');
        }

        $branchId = $this->branchContext->defaultBranchId();
        $isBranchScoped = $this->branchContext->isResolved();
        $canRecordImmediatePayment = $actor->can('payments.create') && ! $actor->isSeller();

        $initialProducts = $branchId !== null
            ? $this->posService->lookupProductsForBranch($branchId, '', 25)
            : [];

        $clients = Client::query()
            ->where('is_active', true)
            ->where('is_anonymized', false)
            ->orderBy('full_name')
            ->limit(150)
            ->get(['id', 'document_type', 'document_number', 'full_name', 'phone_whatsapp'])
            ->map(static fn (Client $client): array => [
                'id' => $client->id,
                'document_type' => $client->document_type->value,
                'document_number' => $client->document_number,
                'full_name' => $client->full_name,
                'phone_whatsapp' => $client->phone_whatsapp ?? '',
            ])
            ->values()
            ->all();

        $banks = Bank::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'code', 'short_name', 'account_number', 'currency_code'])
            ->map(static fn (Bank $bank): array => [
                'id' => $bank->id,
                'code' => $bank->code,
                'short_name' => $bank->short_name,
                'account_number' => $bank->account_number ?? '',
                'currency_code' => $bank->currency_code->value,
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

        $paymentTerms = PaymentTerm::query()
            ->where('is_active', true)
            ->orderBy('days')
            ->get(['id', 'code', 'name', 'days', 'is_default'])
            ->map(static fn (PaymentTerm $term): array => [
                'id' => $term->id,
                'code' => $term->code,
                'name' => $term->name,
                'days' => $term->days,
                'is_default' => $term->is_default,
            ])
            ->values()
            ->all();

        $company = $this->companySettingsService->getSetting();
        $defaultRate = TaxRate::query()->where('is_default', true)->where('is_active', true)->first();
        $defaultIgvRate = $defaultRate instanceof TaxRate ? $this->calculator->roundTotal($defaultRate->rate) : '18.00';

        $lastIssued = $request->session()->get('pos_last_invoice');
        $openRegister = $branchId !== null
            ? $this->cashRegisterService->findOpenRegisterForBranch($branchId)
            : null;

        return Inertia::render('pos/index', [
            'initialProducts' => $initialProducts,
            'clients' => $clients,
            'banks' => $banks,
            'yapeAccounts' => $yapeAccounts,
            'paymentTerms' => $paymentTerms,
            'openCashRegister' => $openRegister instanceof CashRegister ? [
                'id' => $openRegister->id,
                'register_code' => $openRegister->register_code,
            ] : null,
            'canSubmit' => $isBranchScoped,
            'canRecordImmediatePayment' => $canRecordImmediatePayment,
            'maxDiscountPercent' => $this->calculator->roundTotal($actor->maxDiscountPercent()),
            'taxContext' => [
                'tax_regime' => $company->tax_regime->value,
                'discriminates_igv' => $company->tax_regime->discriminatesIgv(),
                'default_igv_rate' => $defaultIgvRate,
                'currency_symbol' => $company->currency_symbol,
            ],
            'lastIssued' => is_array($lastIssued) ? $lastIssued : null,
        ]);
    }

    public function lookup(Request $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! $actor->can('pos.use')) {
            abort(403, 'No tienes permisos para buscar productos en el POS.');
        }

        $requestedBranchId = is_numeric($request->query('branch_id')) ? (int) $request->query('branch_id') : null;
        $branchId = $requestedBranchId ?? $this->branchContext->defaultBranchId();
        if ($branchId === null) {
            return response()->json(['data' => []]);
        }

        $search = is_string($request->query('q')) ? $request->query('q') : '';

        return response()->json([
            'data' => $this->posService->lookupProductsForBranch($branchId, $search, 20),
        ]);
    }

    public function store(StorePosSaleRequest $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $explicitBranchId = $this->branchContext->isGlobal() && $request->filled('branch_id')
            ? $request->integer('branch_id')
            : null;

        $invoice = $this->posService->createSaleOrQuote($actor, $request->validated(), $explicitBranchId);

        return redirect()
            ->route('pos.index')
            ->with('success', "Documento POS {$invoice->full_number} emitido correctamente por {$invoice->currency_code->symbol()} {$invoice->total}.")
            ->with('pos_last_invoice', [
                'id' => $invoice->id,
                'full_number' => $invoice->full_number,
                'document_type' => $invoice->document_type->value,
                'total' => $invoice->total,
                'show_url' => route('invoices.show', $invoice),
                'pdf_a4_url' => route('invoices.pdf', ['invoice' => $invoice->id, 'format' => 'a4']),
                'pdf_80mm_url' => route('invoices.pdf', ['invoice' => $invoice->id, 'format' => '80mm']),
            ]);
    }
}
