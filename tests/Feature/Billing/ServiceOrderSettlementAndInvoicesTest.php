<?php

declare(strict_types=1);

use App\Enums\CurrencyCode;
use App\Enums\DocumentSeriesType;
use App\Enums\FuelLevel;
use App\Enums\InvoiceElectronicStatus;
use App\Enums\InvoicePaymentStatus;
use App\Enums\InvoiceStatus;
use App\Enums\ServiceOrderItemApprovalStatus;
use App\Enums\ServiceOrderItemType;
use App\Enums\ServiceOrderPayerType;
use App\Enums\ServiceOrderServiceType;
use App\Enums\ServiceOrderStatus;
use App\Enums\StockMovementType;
use App\Enums\StockReservationStatus;
use App\Enums\TaxRegime;
use App\Enums\UserRole;
use App\Exceptions\InvoiceException;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Client;
use App\Models\Employee;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Product;
use App\Models\Service;
use App\Models\ServiceOrderItem;
use App\Models\StockMovement;
use App\Models\StockReservation;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\InventoryService;
use App\Services\Workshop\ServiceOrderItemService;
use App\Services\Workshop\ServiceOrderService;
use App\Support\Branch\BranchContext;
use Database\Seeders\BranchSeeder;
use Database\Seeders\CatalogAndSeriesSeeder;
use Database\Seeders\CompanySettingSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\TaxRateSeeder;
use Database\Seeders\WorkshopDemoSeeder;
use Illuminate\Database\QueryException;

beforeEach(function (): void {
    $this->seed(CompanySettingSeeder::class);
    $this->seed(TaxRateSeeder::class);
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BranchSeeder::class);
    $this->seed(WorkshopDemoSeeder::class);
    $this->seed(CatalogAndSeriesSeeder::class);
});

test('CA-07-02: cancelling an order releases 100% of active stock reservations atomically', function (): void {
    $branchA = Branch::query()->where('code', 'SUC-01')->firstOrFail();
    $vehicle = Vehicle::query()->where('plate', 'B1-4821')->firstOrFail();
    $client = Client::query()->findOrFail($vehicle->current_owner_id);
    $mechanicA = Employee::query()->withoutBranchScope()->where('branch_id', $branchA->id)->firstOrFail();
    $oil = Product::query()->where('sku', 'BAJ-ACE-20W50')->firstOrFail();
    $clutch = Product::query()->where('sku', 'BAJ-EMB-TOR4T')->firstOrFail();

    $manager = User::factory()->create([
        'branch_id' => $branchA->id,
        'must_change_password' => false,
    ]);
    $manager->assignRole(UserRole::BranchManager->value);

    app(BranchContext::class)->setBranch($branchA);
    $inventory = app(InventoryService::class);
    $inventory->directIn(branchId: $branchA->id, productId: $oil->id, quantity: '10.0000', unitCost: '18.5000', actor: $manager, notes: 'Stock oil');
    $inventory->directIn(branchId: $branchA->id, productId: $clutch->id, quantity: '5.0000', unitCost: '56.0000', actor: $manager, notes: 'Stock clutch');

    $order = app(ServiceOrderService::class)->create($manager, [
        'initial_status' => ServiceOrderStatus::Received->value,
        'client_id' => $client->id,
        'vehicle_id' => $vehicle->id,
        'lead_employee_id' => $mechanicA->id,
        'service_type' => ServiceOrderServiceType::Corrective->value,
        'payer_type' => ServiceOrderPayerType::Client->value,
        'mileage' => 30000,
        'fuel_level' => FuelLevel::Half->value,
        'reported_issue' => 'Cambio de embrague y aceite',
    ]);

    $itemService = app(ServiceOrderItemService::class);
    $order = $itemService->addItem($manager, $order, [
        'lock_version' => $order->lock_version,
        'item_type' => ServiceOrderItemType::PartStock->value,
        'product_id' => $oil->id,
        'quantity' => '2',
        'discount_percent' => '0',
    ]);
    $order = $itemService->addItem($manager, $order, [
        'lock_version' => $order->lock_version,
        'item_type' => ServiceOrderItemType::PartStock->value,
        'product_id' => $clutch->id,
        'quantity' => '1',
        'discount_percent' => '0',
    ]);

    expect(StockReservation::query()->withoutBranchScope()->where('status', StockReservationStatus::Active->value)->count())
        ->toBe(2);

    // Cancel order with mandatory reason
    $this->actingAs($manager)
        ->post("/service-orders/{$order->id}/transition", [
            'to_status' => ServiceOrderStatus::Cancelled->value,
            'lock_version' => $order->lock_version,
            'reason' => 'Cliente desistió del trabajo antes de iniciar',
        ])
        ->assertRedirect();

    $oilStock = BranchStock::query()->withoutBranchScope()
        ->where('branch_id', $branchA->id)
        ->where('product_id', $oil->id)
        ->firstOrFail();
    $clutchStock = BranchStock::query()->withoutBranchScope()
        ->where('branch_id', $branchA->id)
        ->where('product_id', $clutch->id)
        ->firstOrFail();

    expect(StockReservation::query()->withoutBranchScope()->where('status', StockReservationStatus::Active->value)->count())
        ->toBe(0)
        ->and($oilStock->reserved_stock)->toBe('0.0000')
        ->and($oilStock->available_stock)->toBe('10.0000')
        ->and($clutchStock->reserved_stock)->toBe('0.0000')
        ->and($clutchStock->available_stock)->toBe('5.0000');

    $this->artisan('inventory:reconcile')->assertSuccessful();
});

test('CA-07-02: settling commits Kardex outbound with cost_price_snapshot, issues immutable NV01 invoice, prevents duplicate active invoice, generates A4 & 80mm PDFs, and isolates cross-branch access', function (): void {
    $branchA = Branch::query()->where('code', 'SUC-01')->firstOrFail();
    $branchB = Branch::query()->where('code', 'SUC-02')->firstOrFail();
    $vehicle = Vehicle::query()->where('plate', 'B1-4821')->firstOrFail();
    $client = Client::query()->findOrFail($vehicle->current_owner_id);
    $mechanicA = Employee::query()->withoutBranchScope()->where('branch_id', $branchA->id)->firstOrFail();
    $oil = Product::query()->where('sku', 'BAJ-ACE-20W50')->firstOrFail();
    $service = Service::query()->where('code', 'SRV-MANT-5K')->firstOrFail();

    $managerA = User::factory()->create([
        'branch_id' => $branchA->id,
        'must_change_password' => false,
    ]);
    $managerA->assignRole(UserRole::BranchManager->value);

    $managerB = User::factory()->create([
        'branch_id' => $branchB->id,
        'must_change_password' => false,
    ]);
    $managerB->assignRole(UserRole::BranchManager->value);

    // Seed stock at weighted average cost 18.5000
    app(BranchContext::class)->setBranch($branchA);
    app(InventoryService::class)->directIn(
        branchId: $branchA->id,
        productId: $oil->id,
        quantity: '10.0000',
        unitCost: '18.5000',
        actor: $managerA,
        notes: 'Stock inicial para liquidación',
    );

    $orderService = app(ServiceOrderService::class);
    $order = $orderService->create($managerA, [
        'initial_status' => ServiceOrderStatus::Received->value,
        'client_id' => $client->id,
        'vehicle_id' => $vehicle->id,
        'lead_employee_id' => $mechanicA->id,
        'service_type' => ServiceOrderServiceType::Preventive->value,
        'payer_type' => ServiceOrderPayerType::Client->value,
        'mileage' => 31500,
        'fuel_level' => FuelLevel::Half->value,
        'reported_issue' => 'Mantenimiento 5,000 km completo',
    ]);

    $order = $orderService->transitionStatus($managerA, $order, ServiceOrderStatus::InProgress, $order->lock_version);

    $itemService = app(ServiceOrderItemService::class);
    // Approved part_stock: 2 x 28.00 = 56.00 (cost 2 x 18.50 = 37.00)
    $order = $itemService->addItem($managerA, $order, [
        'lock_version' => $order->lock_version,
        'item_type' => ServiceOrderItemType::PartStock->value,
        'product_id' => $oil->id,
        'quantity' => '2',
        'discount_percent' => '0',
    ]);
    // Approved labor: 1 x 45.00 = 45.00
    $order = $itemService->addItem($managerA, $order, [
        'lock_version' => $order->lock_version,
        'item_type' => ServiceOrderItemType::Labor->value,
        'service_id' => $service->id,
        'employee_id' => $mechanicA->id,
        'quantity' => '1',
        'discount_percent' => '0',
    ]);
    // Pending approval additional item -> MUST block settlement until approved or rejected
    $order = $itemService->addItem($managerA, $order, [
        'lock_version' => $order->lock_version,
        'item_type' => ServiceOrderItemType::PartExternal->value,
        'approval_status' => ServiceOrderItemApprovalStatus::PendingApproval->value,
        'description' => 'Foco halógeno adicional',
        'quantity' => '1',
        'unit_price' => '15.00',
        'discount_percent' => '0',
    ]);

    $this->actingAs($managerA)
        ->post("/service-orders/{$order->id}/settle", [
            'lock_version' => $order->lock_version,
            'document_type' => DocumentSeriesType::InternalSaleNote->value,
        ])
        ->assertSessionHasErrors('items');

    // Reject the pending item so settlement can proceed
    $pendingItem = ServiceOrderItem::query()->withoutBranchScope()
        ->where('service_order_id', $order->id)
        ->where('approval_status', ServiceOrderItemApprovalStatus::PendingApproval->value)
        ->firstOrFail();

    $order = $itemService->setApprovalStatus(
        $managerA,
        $order,
        $pendingItem,
        ServiceOrderItemApprovalStatus::Rejected,
        $order->lock_version,
    );

    // Unsupported direct settlement document types (e.g. Credit Note without origin) are rejected
    $this->actingAs($managerA)
        ->post("/service-orders/{$order->id}/settle", [
            'lock_version' => $order->lock_version,
            'document_type' => DocumentSeriesType::CreditNoteFactura->value,
        ])
        ->assertSessionHasErrors('document_type');

    // Settle with InternalSaleNote (NV01-...)
    $this->actingAs($managerA)
        ->post("/service-orders/{$order->id}/settle", [
            'lock_version' => $order->lock_version,
            'document_type' => DocumentSeriesType::InternalSaleNote->value,
            'notes' => 'Entrega conforme con prueba de ruta',
        ])
        ->assertRedirect("/service-orders/{$order->id}");

    $order->refresh();
    $invoice = Invoice::query()->withoutBranchScope()
        ->with(['items' => static fn ($q) => $q->withoutBranchScope()])
        ->where('service_order_id', $order->id)
        ->firstOrFail();

    $oilStock = BranchStock::query()->withoutBranchScope()
        ->where('branch_id', $branchA->id)
        ->where('product_id', $oil->id)
        ->firstOrFail();

    $kardexOut = StockMovement::query()->withoutBranchScope()
        ->where('branch_id', $branchA->id)
        ->where('product_id', $oil->id)
        ->where('movement_type', StockMovementType::ReservationCommitOut->value)
        ->firstOrFail();

    $partOrderItem = ServiceOrderItem::query()->withoutBranchScope()
        ->where('service_order_id', $order->id)
        ->where('item_type', ServiceOrderItemType::PartStock->value)
        ->firstOrFail();

    // Verify atomic settlement invariants
    expect($order->status)->toBe(ServiceOrderStatus::Delivered)
        ->and($order->delivered_at)->not->toBeNull()
        ->and($invoice->full_number)->toStartWith('NV01-')
        ->and($invoice->status)->toBe(InvoiceStatus::Issued)
        ->and($invoice->payment_status)->toBe(InvoicePaymentStatus::Unpaid)
        ->and($invoice->electronic_status)->toBe(InvoiceElectronicStatus::NotApplicable)
        ->and($invoice->total)->toBe('101.00')
        ->and($invoice->balance_due)->toBe('101.00')
        ->and($invoice->internal_cost_total)->toBe('37.00')
        ->and($invoice->items)->toHaveCount(2)
        ->and($oilStock->physical_stock)->toBe('8.0000')
        ->and($oilStock->reserved_stock)->toBe('0.0000')
        ->and($oilStock->available_stock)->toBe('8.0000')
        ->and($kardexOut->unit_cost)->toBe('18.5000')
        ->and($kardexOut->total_cost)->toBe('37.0000')
        ->and($partOrderItem->cost_price_snapshot)->toBe('18.5000');

    // Verify 6-decimal unit_base on invoice items
    $firstInvoiceItem = $invoice->items->first();
    expect($firstInvoiceItem)->toBeInstanceOf(InvoiceItem::class)
        ->and((string) $firstInvoiceItem?->unit_base)->toMatch('/^\d+\.\d{6}$/');

    // Reconcile inventory with 0 discrepancies
    $this->artisan('inventory:reconcile')->assertSuccessful();

    // Prevent duplicate active invoice at service/HTTP level (422 validation error)
    $this->actingAs($managerA)
        ->postJson("/service-orders/{$order->id}/settle", [
            'lock_version' => $order->lock_version,
            'document_type' => DocumentSeriesType::InternalSaleNote->value,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('service_order');

    // Prevent duplicate active invoice directly at DB level (UNIQUE active_service_order_id)
    expect(static function () use ($invoice, $managerA): void {
        Invoice::query()->create([
            'branch_id' => $invoice->branch_id,
            'service_order_id' => $invoice->service_order_id,
            'document_series_id' => $invoice->document_series_id,
            'document_type' => DocumentSeriesType::InternalSaleNote,
            'series' => $invoice->series,
            'correlative' => $invoice->correlative + 99,
            'full_number' => $invoice->series.'-00000099',
            'client_id' => $invoice->client_id,
            'client_document_type' => $invoice->client_document_type,
            'client_document_number' => $invoice->client_document_number,
            'client_name' => $invoice->client_name,
            'status' => InvoiceStatus::Issued,
            'payment_status' => InvoicePaymentStatus::Unpaid,
            'electronic_status' => InvoiceElectronicStatus::NotApplicable,
            'tax_regime_snapshot' => TaxRegime::Rmt,
            'currency_code' => CurrencyCode::Pen,
            'exchange_rate' => '1.0000',
            'tax_rate_percent' => '18.0000',
            'taxable_amount' => '85.59',
            'exempt_amount' => '0.00',
            'unaffected_amount' => '0.00',
            'discount_total' => '0.00',
            'subtotal' => '85.59',
            'tax_amount' => '15.41',
            'total' => '101.00',
            'internal_cost_total' => '37.00',
            'paid_amount' => '0.00',
            'balance_due' => '101.00',
            'issued_by' => $managerA->id,
            'issued_at' => now(),
        ]);
    })->toThrow(QueryException::class);

    // Immutability guards: editing commercial fields or deleting issued invoice/items throws InvoiceException
    expect(static function () use ($invoice): void {
        $invoice->total = '1.00';
        $invoice->save();
    })->toThrow(InvoiceException::class);

    expect(static function () use ($invoice): void {
        $invoice->delete();
    })->toThrow(InvoiceException::class);

    expect(static function () use ($firstInvoiceItem): void {
        $firstInvoiceItem?->delete();
    })->toThrow(InvoiceException::class);

    // PDF A4 and 80 mm generation succeed with valid PDF binary header
    $pdfA4 = $this->actingAs($managerA)->get("/invoices/{$invoice->id}/pdf?format=a4");
    $pdfA4->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($pdfA4->getContent())->toStartWith('%PDF-');

    $pdf80 = $this->actingAs($managerA)->get("/invoices/{$invoice->id}/pdf?format=80mm");
    $pdf80->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($pdf80->getContent())->toStartWith('%PDF-');

    // Cross-branch isolation: Branch B manager gets 403 on Branch A invoice & PDF
    $this->actingAs($managerB)->get("/invoices/{$invoice->id}")->assertForbidden();
    $this->actingAs($managerB)->get("/invoices/{$invoice->id}/pdf?format=a4")->assertForbidden();
});
