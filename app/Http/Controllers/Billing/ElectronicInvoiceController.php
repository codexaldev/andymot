<?php

declare(strict_types=1);

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Http\Requests\ElectronicInvoicing\StoreCreditNoteRequest;
use App\Http\Requests\ElectronicInvoicing\StoreDebitNoteRequest;
use App\Http\Requests\ElectronicInvoicing\StoreElectronicVoidRequest;
use App\Models\ElectronicDocument;
use App\Models\Invoice;
use App\Models\User;
use App\Services\ElectronicInvoicing\ElectronicArchiveService;
use App\Services\ElectronicInvoicing\ElectronicDispatchService;
use App\Services\ElectronicInvoicing\ElectronicNoteService;
use App\Services\ElectronicInvoicing\ElectronicVoidService;
use App\Support\Branch\BranchContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;

final class ElectronicInvoiceController extends Controller
{
    public function __construct(
        private readonly ElectronicDispatchService $dispatchService,
        private readonly ElectronicNoteService $noteService,
        private readonly ElectronicVoidService $voidService,
        private readonly ElectronicArchiveService $archiveService,
        private readonly BranchContext $branchContext,
    ) {}

    public function resend(Request $request, Invoice $invoice): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! $actor->can('electronic_invoicing.resend') || ! $actor->can('view', $invoice)) {
            abort(403, 'No tienes permisos para reenviar comprobantes electrónicos.');
        }

        if (! $this->branchContext->isGlobal() && $this->branchContext->branchId() !== $invoice->branch_id) {
            abort(403, 'No puedes reenviar comprobantes de otra sucursal.');
        }

        $doc = $this->dispatchService->resend($actor, $invoice);

        return redirect()
            ->route('invoices.show', $invoice)
            ->with('success', "Reenvío ejecutado para {$invoice->full_number}. Estado actual: {$doc->status->value}.");
    }

    public function downloadXml(Request $request, Invoice $invoice): HttpResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! $actor->can('view', $invoice)) {
            abort(403, 'No tienes permisos para descargar el XML de otra sucursal.');
        }

        $doc = $invoice->electronicDocument()->withoutBranchScope()->first();
        if (! $doc instanceof ElectronicDocument || $doc->xml_path === null) {
            abort(404, 'El archivo XML aún no está disponible para este comprobante.');
        }

        $content = $this->archiveService->read($doc->xml_path);
        if ($content === null) {
            abort(404, 'Archivo XML no encontrado en almacenamiento privado.');
        }

        return response($content, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$invoice->full_number}.xml\"",
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function downloadCdr(Request $request, Invoice $invoice): HttpResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! $actor->can('view', $invoice)) {
            abort(403, 'No tienes permisos para descargar el CDR de otra sucursal.');
        }

        $doc = $invoice->electronicDocument()->withoutBranchScope()->first();
        if (! $doc instanceof ElectronicDocument || $doc->cdr_path === null) {
            abort(404, 'La Constancia de Recepción (CDR) aún no está disponible para este comprobante.');
        }

        $content = $this->archiveService->read($doc->cdr_path);
        if ($content === null) {
            abort(404, 'Archivo CDR no encontrado en almacenamiento privado.');
        }

        return response($content, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"R-{$invoice->full_number}.xml\"",
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function storeCreditNote(StoreCreditNoteRequest $request, Invoice $invoice): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $creditNote = $this->noteService->issueCreditNote($actor, $invoice, $request->validated());

        return redirect()
            ->route('invoices.show', $creditNote)
            ->with('success', "Nota de Crédito {$creditNote->full_number} emitida y encolada para SUNAT.");
    }

    public function storeDebitNote(StoreDebitNoteRequest $request, Invoice $invoice): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $debitNote = $this->noteService->issueDebitNote($actor, $invoice, $request->validated());

        return redirect()
            ->route('invoices.show', $debitNote)
            ->with('success', "Nota de Débito {$debitNote->full_number} emitida y encolada para SUNAT.");
    }

    public function storeVoid(StoreElectronicVoidRequest $request, Invoice $invoice): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $branchId = $this->branchContext->isGlobal()
            ? $invoice->branch_id
            : $this->branchContext->requireBranchId();

        $voidRequest = $this->voidService->requestVoid(
            actor: $actor,
            invoice: $invoice,
            reason: $request->string('reason')->toString(),
            branchId: $branchId,
        );

        return redirect()
            ->route('invoices.show', $invoice)
            ->with('success', "Solicitud de baja {$voidRequest->batch_code} registrada y enviada a SUNAT.");
    }
}
