<?php

declare(strict_types=1);

namespace App\Http\Controllers\Workshop;

use App\Enums\DocumentSeriesType;
use App\Enums\PaymentCondition;
use App\Enums\ServiceOrderItemApprovalStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workshop\ApplyMaintenanceKitRequest;
use App\Http\Requests\Workshop\ApproveServiceOrderItemRequest;
use App\Http\Requests\Workshop\SettleServiceOrderRequest;
use App\Http\Requests\Workshop\StoreServiceOrderItemRequest;
use App\Http\Requests\Workshop\UpdateServiceOrderItemRequest;
use App\Models\MaintenanceKit;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderItem;
use App\Models\User;
use App\Services\Billing\ServiceOrderSettlementService;
use App\Services\Workshop\ServiceOrderItemService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class ServiceOrderItemController extends Controller
{
    public function __construct(
        private readonly ServiceOrderItemService $itemService,
        private readonly ServiceOrderSettlementService $settlementService,
    ) {}

    public function store(StoreServiceOrderItemRequest $request, ServiceOrder $serviceOrder): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $updated = $this->itemService->addItem($actor, $serviceOrder, $request->validated());

        return redirect()
            ->route('service-orders.show', $updated)
            ->with('success', "Ítem agregado correctamente a la orden {$updated->order_code}.");
    }

    public function update(
        UpdateServiceOrderItemRequest $request,
        ServiceOrder $serviceOrder,
        ServiceOrderItem $item,
    ): RedirectResponse {
        $this->assertItemBelongsToOrder($serviceOrder, $item);

        /** @var User $actor */
        $actor = $request->user();

        $updated = $this->itemService->updateItem($actor, $serviceOrder, $item, $request->validated());

        return redirect()
            ->route('service-orders.show', $updated)
            ->with('success', "Ítem actualizado en la orden {$updated->order_code}.");
    }

    public function updateApproval(
        ApproveServiceOrderItemRequest $request,
        ServiceOrder $serviceOrder,
        ServiceOrderItem $item,
    ): RedirectResponse {
        $this->assertItemBelongsToOrder($serviceOrder, $item);

        /** @var User $actor */
        $actor = $request->user();

        $nextApproval = ServiceOrderItemApprovalStatus::from($request->string('approval_status')->toString());

        $updated = $this->itemService->setApprovalStatus(
            actor: $actor,
            serviceOrder: $serviceOrder,
            item: $item,
            nextApproval: $nextApproval,
            expectedLockVersion: $request->integer('lock_version'),
        );

        return redirect()
            ->route('service-orders.show', $updated)
            ->with('success', "Estado de aprobación del ítem actualizado en {$updated->order_code}.");
    }

    public function destroy(Request $request, ServiceOrder $serviceOrder, ServiceOrderItem $item): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! $actor->can('update', $serviceOrder)) {
            abort(403, 'No tienes permisos para modificar ítems de esta orden.');
        }

        $this->assertItemBelongsToOrder($serviceOrder, $item);

        $validated = $request->validate([
            'lock_version' => ['required', 'integer', 'min:1'],
        ]);

        $updated = $this->itemService->removeItem(
            actor: $actor,
            serviceOrder: $serviceOrder,
            item: $item,
            expectedLockVersion: (int) $validated['lock_version'],
        );

        return redirect()
            ->route('service-orders.show', $updated)
            ->with('success', "Ítem eliminado y reserva liberada en {$updated->order_code}.");
    }

    public function applyKit(ApplyMaintenanceKitRequest $request, ServiceOrder $serviceOrder): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $kit = MaintenanceKit::query()->findOrFail($request->integer('maintenance_kit_id'));
        $approvalStatus = ServiceOrderItemApprovalStatus::from(
            $request->string('approval_status', ServiceOrderItemApprovalStatus::Approved->value)->toString(),
        );
        $employeeId = $request->filled('employee_id') ? $request->integer('employee_id') : null;

        $updated = $this->itemService->applyMaintenanceKit(
            actor: $actor,
            serviceOrder: $serviceOrder,
            kit: $kit,
            expectedLockVersion: $request->integer('lock_version'),
            approvalStatus: $approvalStatus,
            defaultMechanicId: $employeeId,
        );

        return redirect()
            ->route('service-orders.show', $updated)
            ->with('success', "Kit {$kit->code} cargado en la orden {$updated->order_code}.");
    }

    public function settle(SettleServiceOrderRequest $request, ServiceOrder $serviceOrder): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $documentType = DocumentSeriesType::from($request->string('document_type')->toString());
        $paymentCondition = PaymentCondition::from($request->string('payment_condition', PaymentCondition::Cash->value)->toString());
        $paymentTermId = $request->filled('payment_term_id') ? $request->integer('payment_term_id') : null;
        $dueDate = $request->filled('due_date') ? $request->string('due_date')->toString() : null;
        $notes = $request->filled('notes') ? $request->string('notes')->toString() : null;

        $invoice = $this->settlementService->settle(
            actor: $actor,
            serviceOrder: $serviceOrder,
            documentType: $documentType,
            expectedLockVersion: $request->integer('lock_version'),
            notes: $notes,
            paymentCondition: $paymentCondition,
            paymentTermId: $paymentTermId,
            dueDate: $dueDate,
            idempotencyKey: $request->filled('idempotency_key') ? $request->string('idempotency_key')->toString() : null,
            genericConsumer: $request->boolean('generic_consumer'),
        );

        return redirect()
            ->route('service-orders.show', $serviceOrder)
            ->with('success', "Orden {$serviceOrder->order_code} liquidada correctamente. Comprobante emitido: {$invoice->full_number}.");
    }

    private function assertItemBelongsToOrder(ServiceOrder $serviceOrder, ServiceOrderItem $item): void
    {
        if ($item->branch_id !== $serviceOrder->branch_id) {
            abort(403, 'Acceso denegado: el ítem pertenece a otra sucursal.');
        }

        if ($item->service_order_id !== $serviceOrder->id) {
            abort(404, 'El ítem no corresponde a la orden de servicio indicada.');
        }
    }
}
