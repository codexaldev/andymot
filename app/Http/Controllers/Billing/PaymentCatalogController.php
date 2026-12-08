<?php

declare(strict_types=1);

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\StoreBankRequest;
use App\Http\Requests\Billing\StorePaymentTermRequest;
use App\Http\Requests\Billing\StoreYapeAccountRequest;
use App\Http\Requests\Billing\UpdateBankRequest;
use App\Http\Requests\Billing\UpdatePaymentTermRequest;
use App\Http\Requests\Billing\UpdateYapeAccountRequest;
use App\Models\Bank;
use App\Models\PaymentTerm;
use App\Models\User;
use App\Models\YapeAccount;
use App\Services\Billing\PaymentCatalogService;
use App\Support\Branch\BranchContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class PaymentCatalogController extends Controller
{
    public function __construct(
        private readonly PaymentCatalogService $catalogService,
        private readonly BranchContext $branchContext,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! $actor->can('viewAny', Bank::class)) {
            abort(403, 'No tienes permisos para consultar catálogos de medios de pago.');
        }

        $banks = Bank::query()
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get()
            ->map(static fn (Bank $bank): array => [
                'id' => $bank->id,
                'code' => $bank->code,
                'name' => $bank->name,
                'short_name' => $bank->short_name,
                'account_number' => $bank->account_number ?? '',
                'cci' => $bank->cci ?? '',
                'account_holder' => $bank->account_holder ?? '',
                'currency_code' => $bank->currency_code->value,
                'is_active' => $bank->is_active,
            ])
            ->values()
            ->all();

        $yapeAccounts = YapeAccount::query()
            ->orderByDesc('is_active')
            ->orderBy('provider')
            ->orderBy('alias')
            ->get()
            ->map(static fn (YapeAccount $acc): array => [
                'id' => $acc->id,
                'provider' => $acc->provider->value,
                'alias' => $acc->alias,
                'phone_number' => $acc->phone_number,
                'holder_name' => $acc->holder_name,
                'is_active' => $acc->is_active,
            ])
            ->values()
            ->all();

        $paymentTerms = PaymentTerm::query()
            ->orderByDesc('is_active')
            ->orderBy('days')
            ->orderBy('name')
            ->get()
            ->map(static fn (PaymentTerm $term): array => [
                'id' => $term->id,
                'code' => $term->code,
                'name' => $term->name,
                'days' => $term->days,
                'is_default' => $term->is_default,
                'is_active' => $term->is_active,
            ])
            ->values()
            ->all();

        return Inertia::render('settings/payment-catalogs', [
            'banks' => $banks,
            'yapeAccounts' => $yapeAccounts,
            'paymentTerms' => $paymentTerms,
            'canManage' => $actor->can('manage', Bank::class) && $this->branchContext->isBranchScoped(),
        ]);
    }

    public function storeBank(StoreBankRequest $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $bank = $this->catalogService->createBank($actor, $request->validated());

        return redirect()
            ->route('settings.payment-catalogs.index')
            ->with('success', "Cuenta bancaria {$bank->code} registrada correctamente.");
    }

    public function updateBank(UpdateBankRequest $request, Bank $bank): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $updated = $this->catalogService->updateBank($actor, $bank, $request->validated());

        return redirect()
            ->route('settings.payment-catalogs.index')
            ->with('success', "Cuenta bancaria {$updated->code} actualizada.");
    }

    public function storeYapeAccount(StoreYapeAccountRequest $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $account = $this->catalogService->createYapeAccount($actor, $request->validated());

        return redirect()
            ->route('settings.payment-catalogs.index')
            ->with('success', "Cuenta {$account->alias} registrada correctamente.");
    }

    public function updateYapeAccount(UpdateYapeAccountRequest $request, YapeAccount $yapeAccount): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $updated = $this->catalogService->updateYapeAccount($actor, $yapeAccount, $request->validated());

        return redirect()
            ->route('settings.payment-catalogs.index')
            ->with('success', "Cuenta {$updated->alias} actualizada.");
    }

    public function storePaymentTerm(StorePaymentTermRequest $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $term = $this->catalogService->createPaymentTerm($actor, $request->validated());

        return redirect()
            ->route('settings.payment-catalogs.index')
            ->with('success', "Condición de pago {$term->code} registrada correctamente.");
    }

    public function updatePaymentTerm(UpdatePaymentTermRequest $request, PaymentTerm $paymentTerm): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $updated = $this->catalogService->updatePaymentTerm($actor, $paymentTerm, $request->validated());

        return redirect()
            ->route('settings.payment-catalogs.index')
            ->with('success', "Condición de pago {$updated->code} actualizada.");
    }
}
