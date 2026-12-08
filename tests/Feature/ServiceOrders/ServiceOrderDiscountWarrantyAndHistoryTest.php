<?php

declare(strict_types=1);

use App\Enums\DocumentSeriesType;
use App\Enums\FuelLevel;
use App\Enums\InvoicePaymentStatus;
use App\Enums\ServiceOrderItemType;
use App\Enums\ServiceOrderPayerType;
use App\Enums\ServiceOrderServiceType;
use App\Enums\ServiceOrderStatus;
use App\Enums\StockMovementType;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\Client;
use App\Models\Employee;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\Service;
use App\Models\ServiceOrderItem;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\Billing\ServiceOrderSettlementService;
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
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    $this->seed(CompanySettingSeeder::class);
    $this->seed(TaxRateSeeder::class);
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BranchSeeder::class);
    $this->seed(WorkshopDemoSeeder::class);
    $this->seed(CatalogAndSeriesSeeder::class);
});

test('CA-07-03: discount exceeding role cap is rejected (422) and durably audited; authorized discount succeeds; warranty separates client_amount=0.00, internal_cost, and Kardex warranty_out', function (): void {
    $branchA = Branch::query()->where('code', 'SUC-01')->firstOrFail();
    $vehicle = Vehicle::query()->where('plate', 'B1-4821')->firstOrFail();
    $client = Client::query()->findOrFail($vehicle->current_owner_id);
    $mechanicA = Employee::query()->withoutBranchScope()->where('branch_id', $branchA->id)->firstOrFail();
    $oil = Product::query()->where('sku', 'BAJ-ACE-20W50')->firstOrFail();
    $service = Service::query()->where('code', 'SRV-FREN-01')->firstOrFail();

    $operator = User::factory()->create([
        'branch_id' => $branchA->id,
        'must_change_password' => false,
    ]);
    $operator->assignRole(UserRole::Operator->value);

    $manager = User::factory()->create([
        'branch_id' => $branchA->id,
        'must_change_password' => false,
    ]);
    $manager->assignRole(UserRole::BranchManager->value);

    app(BranchContext::class)->setBranch($branchA);
    app(InventoryService::class)->directIn(
        branchId: $branchA->id,
        productId: $oil->id,
        quantity: '10.0000',
        unitCost: '18.5000',
        actor: $manager,
        notes: 'Stock inicial CA-07-03',
    );

    $order = app(ServiceOrderService::class)->create($operator, [
        'initial_status' => ServiceOrderStatus::Received->value,
        'client_id' => $client->id,
        'vehicle_id' => $vehicle->id,
        'lead_employee_id' => $mechanicA->id,
        'service_type' => ServiceOrderServiceType::Corrective->value,
        'payer_type' => ServiceOrderPayerType::Client->value,
        'mileage' => 35000,
        'fuel_level' => FuelLevel::Half->value,
        'reported_issue' => 'Revisión frenos y garantía de lubricación',
    ]);

    // 1. Operator cap is 5%: requesting 8% MUST fail with 422 and persist audit log 'service_order_discount_rejected'
    $this->actingAs($operator)
        ->postJson("/service-orders/{$order->id}/items", [
            'lock_version' => $order->lock_version,
            'item_type' => ServiceOrderItemType::Labor->value,
            'service_id' => $service->id,
            'employee_id' => $mechanicA->id,
            'quantity' => '1',
            'discount_percent' => '8',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('discount_percent');

    $rejectedOperatorAudit = Activity::query()
        ->where('log_name', 'service_orders')
        ->where('event', 'service_order_discount_rejected')
        ->where('causer_id', $operator->id)
        ->latest('id')
        ->first();

    expect($rejectedOperatorAudit)->not->toBeNull()
        ->and($rejectedOperatorAudit?->properties['requested_discount_percent'])->toBe('8.0000')
        ->and($rejectedOperatorAudit?->properties['max_allowed_discount_percent'])->toBe('5.0000');

    // 2. Branch manager cap is 15%: requesting 20% MUST fail with 422 and be audited
    $this->actingAs($manager)
        ->postJson("/service-orders/{$order->id}/items", [
            'lock_version' => $order->lock_version,
            'item_type' => ServiceOrderItemType::Labor->value,
            'service_id' => $service->id,
            'employee_id' => $mechanicA->id,
            'quantity' => '1',
            'discount_percent' => '20',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('discount_percent');

    expect(Activity::query()
        ->where('event', 'service_order_discount_rejected')
        ->where('causer_id', $manager->id)
        ->exists())->toBeTrue();

    // 3. Operator discount within cap (5%) succeeds and is audited
    $this->actingAs($operator)
        ->post("/service-orders/{$order->id}/items", [
            'lock_version' => $order->lock_version,
            'item_type' => ServiceOrderItemType::Labor->value,
            'service_id' => $service->id,
            'employee_id' => $mechanicA->id,
            'quantity' => '1',
            'discount_percent' => '5',
        ])
        ->assertRedirect("/service-orders/{$order->id}");

    expect(Activity::query()
        ->where('event', 'service_order_discount_applied')
        ->where('causer_id', $operator->id)
        ->exists())->toBeTrue();

    // 4. Warranty order separates client_amount = 0.00, internal_cost > 0, and Kardex movement warranty_out
    $warrantyOrder = app(ServiceOrderService::class)->create($manager, [
        'initial_status' => ServiceOrderStatus::Received->value,
        'client_id' => $client->id,
        'vehicle_id' => $vehicle->id,
        'lead_employee_id' => $mechanicA->id,
        'service_type' => ServiceOrderServiceType::Warranty->value,
        'payer_type' => ServiceOrderPayerType::WorkshopWarranty->value,
        'mileage' => 35200,
        'fuel_level' => FuelLevel::Half->value,
        'reported_issue' => 'Reposición de aceite por garantía de taller',
    ]);

    $warrantyOrder = app(ServiceOrderService::class)->transitionStatus(
        $manager,
        $warrantyOrder,
        ServiceOrderStatus::InProgress,
        $warrantyOrder->lock_version,
    );

    $warrantyOrder = app(ServiceOrderItemService::class)->addItem($manager, $warrantyOrder, [
        'lock_version' => $warrantyOrder->lock_version,
        'item_type' => ServiceOrderItemType::PartStock->value,
        'product_id' => $oil->id,
        'quantity' => '2',
        'discount_percent' => '0',
    ]);

    $warrantyItem = ServiceOrderItem::query()->withoutBranchScope()
        ->where('service_order_id', $warrantyOrder->id)
        ->firstOrFail();

    expect($warrantyItem->is_warranty_covered)->toBeTrue()
        ->and($warrantyItem->client_amount)->toBe('0.00')
        ->and($warrantyItem->internal_cost)->toBe('37.0000');

    // Settle warranty order -> must record Kardex movement_type = warranty_out and invoice total = 0.00 (paid)
    $warrantyInvoice = app(ServiceOrderSettlementService::class)->settle(
        actor: $manager,
        serviceOrder: $warrantyOrder,
        documentType: DocumentSeriesType::InternalSaleNote,
        expectedLockVersion: $warrantyOrder->lock_version,
    );

    $warrantyMovement = StockMovement::query()->withoutBranchScope()
        ->where('branch_id', $branchA->id)
        ->where('product_id', $oil->id)
        ->where('reference_type', 'service_order_item')
        ->where('reference_id', $warrantyItem->id)
        ->firstOrFail();

    expect($warrantyMovement->movement_type)->toBe(StockMovementType::WarrantyOut)
        ->and($warrantyMovement->total_cost)->toBe('37.0000')
        ->and($warrantyInvoice->total)->toBe('0.00')
        ->and($warrantyInvoice->internal_cost_total)->toBe('37.00')
        ->and($warrantyInvoice->payment_status)->toBe(InvoicePaymentStatus::Paid);

    // 5. Operator NEVER receives internal_cost or cost_price_snapshot in /service-orders/{id} or /invoices/{id} (R-RBAC-03)
    $this->actingAs($operator)
        ->get("/service-orders/{$warrantyOrder->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('canViewCosts', false)
            ->missing('order.items_summary.internal_cost_total')
            ->missing('order.items.0.internal_cost')
            ->missing('order.items.0.cost_price_snapshot'),
        );

    $this->actingAs($operator)
        ->get("/invoices/{$warrantyInvoice->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('canViewCosts', false)
            ->missing('invoice.internal_cost_total')
            ->missing('invoice.items.0.internal_cost')
            ->missing('invoice.items.0.cost_price_snapshot'),
        );

    // Manager (has costs.view) DOES see internal_cost_total
    $this->actingAs($manager)
        ->get("/invoices/{$warrantyInvoice->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('canViewCosts', true)
            ->where('invoice.internal_cost_total', '37.00'),
        );
});

test('CA-07-05: cross-branch technical history shows technical data (date, km, fault, parts incl. client_supplied, labor & mechanics) while strictly hiding costs and amounts', function (): void {
    $branchA = Branch::query()->where('code', 'SUC-01')->firstOrFail();
    $branchB = Branch::query()->where('code', 'SUC-02')->firstOrFail();
    $vehicle = Vehicle::query()->where('plate', 'B1-4821')->firstOrFail();
    $client = Client::query()->findOrFail($vehicle->current_owner_id);

    $mechanicsA = Employee::query()->withoutBranchScope()->where('branch_id', $branchA->id)->orderBy('id')->get();
    $mechanicA1 = $mechanicsA[0];
    $mechanicA2 = $mechanicsA[1] ?? Employee::factory()->create([
        'branch_id' => $branchA->id,
        'full_name' => 'Luis Electricista Sede A',
        'is_active' => true,
    ]);

    $managerA = User::factory()->create([
        'branch_id' => $branchA->id,
        'must_change_password' => false,
    ]);
    $managerA->assignRole(UserRole::BranchManager->value);

    $operatorB = User::factory()->create([
        'branch_id' => $branchB->id,
        'must_change_password' => false,
    ]);
    $operatorB->assignRole(UserRole::Operator->value);

    app(BranchContext::class)->setBranch($branchA);
    $oil = Product::query()->where('sku', 'BAJ-ACE-20W50')->firstOrFail();
    app(InventoryService::class)->directIn(branchId: $branchA->id, productId: $oil->id, quantity: '10.0000', unitCost: '18.5000', actor: $managerA, notes: 'Stock A');

    // Create and populate order in Branch A
    $orderA = app(ServiceOrderService::class)->create($managerA, [
        'initial_status' => ServiceOrderStatus::Received->value,
        'client_id' => $client->id,
        'vehicle_id' => $vehicle->id,
        'lead_employee_id' => $mechanicA1->id,
        'service_type' => ServiceOrderServiceType::Corrective->value,
        'payer_type' => ServiceOrderPayerType::Client->value,
        'mileage' => 42300,
        'fuel_level' => FuelLevel::Half->value,
        'reported_issue' => 'Fuga de aceite y revisión de alternador',
        'diagnosis_notes' => 'Empaque desgastado y regulador sulfatado',
    ]);

    $itemService = app(ServiceOrderItemService::class);
    $orderA = $itemService->addItem($managerA, $orderA, [
        'lock_version' => $orderA->lock_version,
        'item_type' => ServiceOrderItemType::PartStock->value,
        'product_id' => $oil->id,
        'quantity' => '1.5',
        'discount_percent' => '0',
    ]);
    $orderA = $itemService->addItem($managerA, $orderA, [
        'lock_version' => $orderA->lock_version,
        'item_type' => ServiceOrderItemType::ClientSupplied->value,
        'description' => 'Empaque de culata traído por propietario',
        'quantity' => '1',
        'discount_percent' => '0',
    ]);
    $orderA = $itemService->addItem($managerA, $orderA, [
        'lock_version' => $orderA->lock_version,
        'item_type' => ServiceOrderItemType::Labor->value,
        'description' => 'Cambio de empaque y aceite',
        'employee_id' => $mechanicA1->id,
        'quantity' => '1',
        'unit_price' => '70.00',
        'discount_percent' => '0',
    ]);
    $orderA = $itemService->addItem($managerA, $orderA, [
        'lock_version' => $orderA->lock_version,
        'item_type' => ServiceOrderItemType::Labor->value,
        'description' => 'Mantenimiento de alternador',
        'employee_id' => $mechanicA2->id,
        'quantity' => '1',
        'unit_price' => '55.00',
        'discount_percent' => '0',
    ]);

    // Branch B views /vehicles/{id} -> sees full technical history of Branch A order, with ZERO financial fields
    $this->actingAs($operatorB)
        ->get("/vehicles/{$vehicle->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('vehicles/show')
            ->has('technicalHistory', fn (Assert $history) => $history
                ->first(fn (Assert $entry) => $entry
                    ->where('order_code', $orderA->order_code)
                    ->where('branch_code', 'SUC-01')
                    ->where('is_same_branch', false)
                    ->where('can_open_order', false)
                    ->where('mileage', 42300)
                    ->where('reported_issue', 'Fuga de aceite y revisión de alternador')
                    ->where('diagnosis_notes', 'Empaque desgastado y regulador sulfatado')
                    ->where('mechanic_name', $mechanicA1->full_name)
                    ->has('parts_summary', 2)
                    ->where('parts_summary.0.item_type', 'part_stock')
                    ->where('parts_summary.1.item_type', 'client_supplied')
                    ->where('parts_summary.1.description', 'Empaque de culata traído por propietario')
                    ->has('labor_summary', 2)
                    ->where('labor_summary.0.mechanic_name', $mechanicA1->full_name)
                    ->where('labor_summary.1.mechanic_name', $mechanicA2->full_name)
                    ->missing('total')
                    ->missing('client_amount')
                    ->missing('internal_cost')
                    ->missing('unit_price')
                    ->missing('parts_summary.0.unit_price')
                    ->missing('parts_summary.0.client_amount')
                    ->missing('parts_summary.0.internal_cost')
                    ->etc(),
                ),
            ),
        );

    // Branch B still CANNOT open Branch A's full service order directly (403)
    $this->actingAs($operatorB)
        ->get("/service-orders/{$orderA->id}")
        ->assertForbidden();
});
