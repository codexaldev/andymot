<?php

declare(strict_types=1);

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\StoreInvoiceReturnRequest;
use App\Models\Invoice;
use App\Models\User;
use App\Services\Billing\InternalReturnService;
use Illuminate\Http\RedirectResponse;

final class InvoiceReturnController extends Controller
{
    public function __construct(
        private readonly InternalReturnService $returnService,
    ) {}

    public function store(StoreInvoiceReturnRequest $request, Invoice $invoice): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $invoiceReturn = $this->returnService->returnCustomerInvoiceItems($actor, $invoice, $request->validated());

        return redirect()
            ->route('invoices.show', $invoice)
            ->with(
                'success',
                "Devolución interna {$invoiceReturn->return_code} registrada por S/ {$invoiceReturn->total_amount} (Ajuste CxC: S/ {$invoiceReturn->credit_applied_amount}, Reembolso: S/ {$invoiceReturn->refund_amount}).",
            );
    }
}
