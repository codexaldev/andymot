<?php

declare(strict_types=1);

use App\Enums\BranchContextMode;
use App\Enums\FuelLevel;
use App\Enums\ServiceOrderItemApprovalStatus;
use App\Enums\ServiceOrderItemType;
use App\Enums\ServiceOrderPayerType;
use App\Enums\ServiceOrderServiceType;
use App\Enums\ServiceOrderStatus;
use App\Enums\StockReservationStatus;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Client;
use App\Models\Employee;
use App\Models\MaintenanceKit;
use App\Models\Product;
use App\Models\Service;
use App\Models\ServiceOrderItem;
use App\Models\StockReservation;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\InventoryService;
use App\Services\Workshop\ServiceOrderService;
use App\Support\Branch\BranchContext;
use Database\Seeders\BranchSeeder;
use Database\Seeders\CatalogAndSeriesSeeder;
use Database\Seeders\CompanySettingSeeder;
use Database\Seeders\MaintenanceKitSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\TaxRateSeeder;
use Database\Seeders\WorkshopDemoSeeder;

beforeEach(function (): void {
    $this->seed(CompanySettingSeeder::class);
    $this->seed(TaxRateSeeder::class);
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BranchSeeder::class);
    $this->seed(WorkshopDemoSeeder::class);
    $this->seed(CatalogAndSeriesSeeder::class);
    $this->seed(MaintenanceKitSeeder::class);
});

test('CA-07-01: part_stock in quote or pending_approval does NOT reserve; approving in active order or converting quote->received reserves atomically; reducing/removing releases reservation', function (): void {
    $branchA = Branch::query()->where('code', 'SUC-01')->firstOrFail();
    $vehicle = Vehicle::query()->where('plate', 'B1-4821')->firstOrFail();
    $client = Client::query()->findOrFail($vehicle->current_owner_id);
    $mechanicA = Employee::query()->withoutBranchScope()->where('branch_id', $branchA->id)->firstOrFail();
    $oil = Product::query()->where('sku', 'BAJ-ACE-20W50')->firstOrFail();

    $manager = User::factory()->create([
        'branch_id' => $branchA->id,
        'must_change_password' => false,
    ]);
    $manager->assignRole(UserRole::BranchManager->value);

    // Seed 10 liters of stock in Branch A
    app(BranchContext::class)->setBranch($branchA);
    app(InventoryService::class)->directIn(
        branchId: $branchA->id,
        productId: $oil->id,
        quantity: '10.0000',
        unitCost: '18.5000',
        actor: $manager,
        notes: 'Stock inicial prueba CA-07-01',
    );

    // 1. Create a QUOTE order and add an APPROVED part_stock item -> MUST NOT reserve stock!
    $quote = app(ServiceOrderService::class)->create($manager, [
        'initial_status' => ServiceOrderStatus::Quote->value,
        'client_id' => $client->id,
        'vehicle_id' => $vehicle->id,
        'lead_employee_id' => $mechanicA->id,
        'service_type' => ServiceOrderServiceType::Preventive->value,
        'payer_type' => ServiceOrderPayerType::Client->value,
        'mileage' => 22000,
        'fuel_level' => FuelLevel::Half->value,
        'reported_issue' => 'Presupuesto mantenimiento 5,000 km',
    ]);

    $this->actingAs($manager)
        ->post("/service-orders/{$quote->id}/items", [
            'lock_version' => $quote->lock_version,
            'item_type' => ServiceOrderItemType::PartStock->value,
            'approval_status' => ServiceOrderItemApprovalStatus::Approved->value,
            'product_id' => $oil->id,
            'quantity' => '2',
            'discount_percent' => '0',
        ])
        ->assertRedirect("/service-orders/{$quote->id}");

    $quote->refresh();
    $quoteItem = ServiceOrderItem::query()->withoutBranchScope()->where('service_order_id', $quote->id)->firstOrFail();
    $stockAfterQuote = BranchStock::query()->withoutBranchScope()
        ->where('branch_id', $branchA->id)
        ->where('product_id', $oil->id)
        ->firstOrFail();

    expect($quoteItem->stock_reservation_id)->toBeNull()
        ->and($stockAfterQuote->reserved_stock)->toBe('0.0000')
        ->and($stockAfterQuote->available_stock)->toBe('10.0000');

    // 2. Also add a PENDING_APPROVAL part_stock item on the quote -> MUST NOT reserve even after conversion
    $this->actingAs($manager)
        ->post("/service-orders/{$quote->id}/items", [
            'lock_version' => $quote->lock_version,
            'item_type' => ServiceOrderItemType::PartStock->value,
            'approval_status' => ServiceOrderItemApprovalStatus::PendingApproval->value,
            'product_id' => $oil->id,
            'quantity' => '1',
            'discount_percent' => '0',
        ])
        ->assertRedirect("/service-orders/{$quote->id}");

    $quote->refresh();
    $pendingItem = ServiceOrderItem::query()->withoutBranchScope()
        ->where('service_order_id', $quote->id)
        ->where('approval_status', ServiceOrderItemApprovalStatus::PendingApproval->value)
        ->firstOrFail();

    // 3. Convert Quote -> Received -> ONLY the approved part_stock (2) reserves atomically; pending_approval (1) stays unreserved
    $this->actingAs($manager)
        ->post("/service-orders/{$quote->id}/transition", [
            'to_status' => ServiceOrderStatus::Received->value,
            'lock_version' => $quote->lock_version,
        ])
        ->assertRedirect();

    $quote->refresh();
    $quoteItem->refresh();
    $pendingItem->refresh();
    $stockAfterConvert = BranchStock::query()->withoutBranchScope()
        ->where('branch_id', $branchA->id)
        ->where('product_id', $oil->id)
        ->firstOrFail();

    expect($quote->status)->toBe(ServiceOrderStatus::Received)
        ->and($quoteItem->stock_reservation_id)->not->toBeNull()
        ->and($pendingItem->stock_reservation_id)->toBeNull()
        ->and($stockAfterConvert->reserved_stock)->toBe('2.0000')
        ->and($stockAfterConvert->available_stock)->toBe('8.0000');

    // 4. Approve the pending item in active order -> reserves atomically (total reserved becomes 3.0000)
    $this->actingAs($manager)
        ->patch("/service-orders/{$quote->id}/items/{$pendingItem->id}/approval", [
            'lock_version' => $quote->lock_version,
            'approval_status' => ServiceOrderItemApprovalStatus::Approved->value,
        ])
        ->assertRedirect("/service-orders/{$quote->id}");

    $quote->refresh();
    $pendingItem->refresh();
    $stockAfterApprove = BranchStock::query()->withoutBranchScope()
        ->where('branch_id', $branchA->id)
        ->where('product_id', $oil->id)
        ->firstOrFail();

    expect($pendingItem->approval_status)->toBe(ServiceOrderItemApprovalStatus::Approved)
        ->and($pendingItem->stock_reservation_id)->not->toBeNull()
        ->and($stockAfterApprove->reserved_stock)->toBe('3.0000')
        ->and($stockAfterApprove->available_stock)->toBe('7.0000');

    // 5. Reduce quantity of first item from 2 -> 1 -> releases old reservation and re-reserves 1 (total reserved = 2.0000)
    $oldReservationId = $quoteItem->stock_reservation_id;
    $this->actingAs($manager)
        ->put("/service-orders/{$quote->id}/items/{$quoteItem->id}", [
            'lock_version' => $quote->lock_version,
            'quantity' => '1',
            'discount_percent' => '0',
        ])
        ->assertRedirect("/service-orders/{$quote->id}");

    $quote->refresh();
    $quoteItem->refresh();
    $oldRes = StockReservation::query()->withoutBranchScope()->findOrFail($oldReservationId);
    $stockAfterReduce = BranchStock::query()->withoutBranchScope()
        ->where('branch_id', $branchA->id)
        ->where('product_id', $oil->id)
        ->firstOrFail();

    expect($oldRes->status)->toBe(StockReservationStatus::Released)
        ->and($quoteItem->stock_reservation_id)->not->toBe($oldReservationId)
        ->and($stockAfterReduce->reserved_stock)->toBe('2.0000')
        ->and($stockAfterReduce->available_stock)->toBe('8.0000');

    // 6. Delete the second item -> releases its reservation atomically (total reserved = 1.0000)
    $secondResId = $pendingItem->stock_reservation_id;
    $this->actingAs($manager)
        ->delete("/service-orders/{$quote->id}/items/{$pendingItem->id}", [
            'lock_version' => $quote->lock_version,
        ])
        ->assertRedirect("/service-orders/{$quote->id}");

    $secondRes = StockReservation::query()->withoutBranchScope()->findOrFail($secondResId);
    $stockAfterRemove = BranchStock::query()->withoutBranchScope()
        ->where('branch_id', $branchA->id)
        ->where('product_id', $oil->id)
        ->firstOrFail();

    expect($secondRes->status)->toBe(StockReservationStatus::Released)
        ->and($stockAfterRemove->reserved_stock)->toBe('1.0000')
        ->and($stockAfterRemove->available_stock)->toBe('9.0000');

    // 7. Stale lock_version returns 409 Conflict
    $this->actingAs($manager)
        ->postJson("/service-orders/{$quote->id}/items", [
            'lock_version' => 1,
            'item_type' => ServiceOrderItemType::ClientSupplied->value,
            'description' => 'Filtro traído por cliente',
            'quantity' => '1',
            'discount_percent' => '0',
        ])
        ->assertStatus(409)
        ->assertJsonPath('code', 'stale_lock_version');
});

test('CA-07-01 & Kits: shared Bajaj maintenance kit loads in 1 click applying branch price overrides and reserving stock in active order', function (): void {
    $branchB = Branch::query()->where('code', 'SUC-02')->firstOrFail();
    $vehicle = Vehicle::query()->where('plate', 'B1-4821')->firstOrFail();
    $client = Client::query()->findOrFail($vehicle->current_owner_id);
    $mechanicB = Employee::query()->withoutBranchScope()->where('branch_id', $branchB->id)->firstOrFail();
    $kit = MaintenanceKit::query()->where('code', 'KIT-MANT-5K')->firstOrFail();
    $oil = Product::query()->where('sku', 'BAJ-ACE-20W50')->firstOrFail();
    $sparkPlug = Product::query()->where('sku', 'BAJ-BUJ-DTSI1')->firstOrFail();

    $managerB = User::factory()->create([
        'branch_id' => $branchB->id,
        'must_change_password' => false,
    ]);
    $managerB->assignRole(UserRole::BranchManager->value);

    // Seed sufficient stock in Branch B
    app(BranchContext::class)->setBranch($branchB);
    $inventory = app(InventoryService::class);
    $inventory->directIn(branchId: $branchB->id, productId: $oil->id, quantity: '10.0000', unitCost: '19.0000', actor: $managerB, notes: 'Stock oil B');
    $inventory->directIn(branchId: $branchB->id, productId: $sparkPlug->id, quantity: '10.0000', unitCost: '9.5000', actor: $managerB, notes: 'Stock bujia B');

    $order = app(ServiceOrderService::class)->create($managerB, [
        'initial_status' => ServiceOrderStatus::Received->value,
        'client_id' => $client->id,
        'vehicle_id' => $vehicle->id,
        'lead_employee_id' => $mechanicB->id,
        'service_type' => ServiceOrderServiceType::Preventive->value,
        'payer_type' => ServiceOrderPayerType::Client->value,
        'mileage' => 25000,
        'fuel_level' => FuelLevel::ThreeQuarters->value,
        'reported_issue' => 'Mantenimiento 5,000 km con kit',
    ]);

    $this->actingAs($managerB)
        ->post("/service-orders/{$order->id}/apply-kit", [
            'lock_version' => $order->lock_version,
            'maintenance_kit_id' => $kit->id,
            'approval_status' => ServiceOrderItemApprovalStatus::Approved->value,
            'employee_id' => $mechanicB->id,
        ])
        ->assertRedirect("/service-orders/{$order->id}");

    $items = ServiceOrderItem::query()->withoutBranchScope()
        ->where('service_order_id', $order->id)
        ->orderBy('sort_order')
        ->get();

    // Branch B has branch overrides seeded: oil = 30.0000 (qty 1.5 => 45.00), service SRV-MANT-5K = 50.0000 (qty 1 => 50.00)
    $oilItem = $items->firstWhere('product_id', $oil->id);
    $laborItem = $items->firstWhere('item_type', ServiceOrderItemType::Labor);

    expect($items)->toHaveCount(3)
        ->and($oilItem)->not->toBeNull()
        ->and($oilItem?->unit_price)->toBe('30.0000')
        ->and($oilItem?->client_amount)->toBe('45.00')
        ->and($oilItem?->stock_reservation_id)->not->toBeNull()
        ->and($laborItem)->not->toBeNull()
        ->and($laborItem?->unit_price)->toBe('50.0000')
        ->and($laborItem?->employee_id)->toBe($mechanicB->id);

    $oilStockB = BranchStock::query()->withoutBranchScope()
        ->where('branch_id', $branchB->id)
        ->where('product_id', $oil->id)
        ->firstOrFail();

    expect($oilStockB->reserved_stock)->toBe('1.5000')
        ->and($oilStockB->available_stock)->toBe('8.5000');
});

test('CA-07-04: one service order supports 2 labor items with different same-branch mechanics and 1 client_supplied part at 0.00 without stock impact', function (): void {
    $branchA = Branch::query()->where('code', 'SUC-01')->firstOrFail();
    $branchB = Branch::query()->where('code', 'SUC-02')->firstOrFail();
    $vehicle = Vehicle::query()->where('plate', 'B1-4821')->firstOrFail();
    $client = Client::query()->findOrFail($vehicle->current_owner_id);

    $mechanicsA = Employee::query()->withoutBranchScope()->where('branch_id', $branchA->id)->orderBy('id')->get();
    $mechanicA1 = $mechanicsA[0];
    $mechanicA2 = $mechanicsA[1] ?? Employee::factory()->create([
        'branch_id' => $branchA->id,
        'full_name' => 'Segundo Mecánico Sede A',
        'is_active' => true,
    ]);
    $mechanicB = Employee::query()->withoutBranchScope()->where('branch_id', $branchB->id)->firstOrFail();

    $operator = User::factory()->create([
        'branch_id' => $branchA->id,
        'must_change_password' => false,
    ]);
    $operator->assignRole(UserRole::Operator->value);

    app(BranchContext::class)->setBranch($branchA);
    $order = app(ServiceOrderService::class)->create($operator, [
        'initial_status' => ServiceOrderStatus::Received->value,
        'client_id' => $client->id,
        'vehicle_id' => $vehicle->id,
        'lead_employee_id' => $mechanicA1->id,
        'service_type' => ServiceOrderServiceType::Corrective->value,
        'payer_type' => ServiceOrderPayerType::Client->value,
        'mileage' => 28000,
        'fuel_level' => FuelLevel::Half->value,
        'reported_issue' => 'Revisión de motor y sistema eléctrico',
    ]);

    $serviceBrakes = Service::query()->where('code', 'SRV-FREN-01')->firstOrFail();

    // Labor 1 -> Mechanic A1
    $this->actingAs($operator)
        ->post("/service-orders/{$order->id}/items", [
            'lock_version' => $order->lock_version,
            'item_type' => ServiceOrderItemType::Labor->value,
            'service_id' => $serviceBrakes->id,
            'employee_id' => $mechanicA1->id,
            'quantity' => '1',
            'discount_percent' => '0',
        ])
        ->assertRedirect("/service-orders/{$order->id}");

    $order->refresh();

    // Labor 2 -> Mechanic A2 (different mechanic in same branch)
    $this->actingAs($operator)
        ->post("/service-orders/{$order->id}/items", [
            'lock_version' => $order->lock_version,
            'item_type' => ServiceOrderItemType::Labor->value,
            'description' => 'Diagnóstico de cableado y luces',
            'employee_id' => $mechanicA2->id,
            'quantity' => '1',
            'unit_price' => '35.00',
            'discount_percent' => '0',
        ])
        ->assertRedirect("/service-orders/{$order->id}");

    $order->refresh();

    // Client-supplied part -> strictly 0.00 price/client_amount/internal_cost and zero stock reservation
    $this->actingAs($operator)
        ->post("/service-orders/{$order->id}/items", [
            'lock_version' => $order->lock_version,
            'item_type' => ServiceOrderItemType::ClientSupplied->value,
            'description' => 'Pastillas de freno traídas por el cliente',
            'quantity' => '2',
            'unit_price' => '99.00',
            'discount_percent' => '0',
        ])
        ->assertRedirect("/service-orders/{$order->id}");

    $order->refresh();

    // Cross-branch mechanic on labor item MUST be rejected with 422
    $this->actingAs($operator)
        ->post("/service-orders/{$order->id}/items", [
            'lock_version' => $order->lock_version,
            'item_type' => ServiceOrderItemType::Labor->value,
            'description' => 'Trabajo con mecánico de otra sucursal',
            'employee_id' => $mechanicB->id,
            'quantity' => '1',
            'unit_price' => '20.00',
            'discount_percent' => '0',
        ])
        ->assertSessionHasErrors('employee_id');

    $items = ServiceOrderItem::query()->withoutBranchScope()
        ->where('service_order_id', $order->id)
        ->orderBy('sort_order')
        ->get();

    $laborItems = $items->where('item_type', ServiceOrderItemType::Labor)->values();
    $clientPart = $items->firstWhere('item_type', ServiceOrderItemType::ClientSupplied);

    expect($laborItems)->toHaveCount(2)
        ->and($laborItems[0]->employee_id)->toBe($mechanicA1->id)
        ->and($laborItems[1]->employee_id)->toBe($mechanicA2->id)
        ->and($laborItems[0]->employee_id)->not->toBe($laborItems[1]->employee_id)
        ->and($clientPart)->not->toBeNull()
        ->and($clientPart?->unit_price)->toBe('0.0000')
        ->and($clientPart?->client_amount)->toBe('0.00')
        ->and($clientPart?->internal_cost)->toBe('0.0000')
        ->and($clientPart?->stock_reservation_id)->toBeNull();
});

test('Maintenance Kits CRUD respects RBAC, shared catalog access, and Global Operational read-only mode', function (): void {
    $branchA = Branch::query()->where('code', 'SUC-01')->firstOrFail();
    $oil = Product::query()->where('sku', 'BAJ-ACE-20W50')->firstOrFail();
    $service = Service::query()->where('code', 'SRV-ACEI-01')->firstOrFail();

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

    $admin = User::factory()->generalAdmin()->create([
        'must_change_password' => false,
    ]);

    // Operator can view kits, but cannot create/edit kits (403)
    $this->actingAs($operator)->get('/maintenance-kits')->assertOk();
    $this->actingAs($operator)
        ->post('/maintenance-kits', [
            'code' => 'KIT-OP-01',
            'name' => 'Kit bloqueado',
            'service_type' => ServiceOrderServiceType::Preventive->value,
            'estimated_minutes' => 30,
            'items' => [
                ['item_type' => 'part_stock', 'product_id' => $oil->id, 'quantity' => '1'],
            ],
        ])
        ->assertForbidden();

    // Branch manager can create and update a shared maintenance kit
    $this->actingAs($manager)
        ->post('/maintenance-kits', [
            'code' => 'KIT-TEST-01',
            'name' => 'Kit Aceite Rápido Torito',
            'description' => 'Combo rápido de lubricación.',
            'service_type' => ServiceOrderServiceType::Preventive->value,
            'compatible_models' => ['Torito RE 4T'],
            'recommended_interval_km' => 3000,
            'estimated_minutes' => 30,
            'is_active' => true,
            'items' => [
                ['item_type' => 'part_stock', 'product_id' => $oil->id, 'quantity' => '1.5'],
                ['item_type' => 'labor', 'service_id' => $service->id, 'quantity' => '1'],
            ],
        ])
        ->assertRedirect('/maintenance-kits');

    $createdKit = MaintenanceKit::query()->where('code', 'KIT-TEST-01')->firstOrFail();
    expect($createdKit->items()->count())->toBe(2);

    $this->actingAs($manager)
        ->put("/maintenance-kits/{$createdKit->id}", [
            'code' => 'KIT-TEST-01',
            'name' => 'Kit Aceite Rápido Torito Actualizado',
            'service_type' => ServiceOrderServiceType::Preventive->value,
            'estimated_minutes' => 35,
            'is_active' => true,
            'items' => [
                ['item_type' => 'part_stock', 'product_id' => $oil->id, 'quantity' => '2'],
            ],
        ])
        ->assertRedirect('/maintenance-kits');

    expect($createdKit->refresh()->name)->toBe('Kit Aceite Rápido Torito Actualizado')
        ->and($createdKit->items()->count())->toBe(1);

    // General Admin in Global Operational read-only view cannot create kits (403)
    $this->actingAs($admin)
        ->put(route('branch-context.update'), [
            'mode' => BranchContextMode::GlobalOperational->value,
            'branch_id' => null,
        ])
        ->assertRedirect();

    $this->actingAs($admin)
        ->post('/maintenance-kits', [
            'code' => 'KIT-GLOBAL-NO',
            'name' => 'Bloqueado en modo global',
            'service_type' => ServiceOrderServiceType::Preventive->value,
            'estimated_minutes' => 30,
            'items' => [
                ['item_type' => 'part_stock', 'product_id' => $oil->id, 'quantity' => '1'],
            ],
        ])
        ->assertForbidden();
});
