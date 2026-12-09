<?php

declare(strict_types=1);

use App\Enums\FuelLevel;
use App\Enums\ServiceOrderPayerType;
use App\Enums\ServiceOrderServiceType;
use App\Enums\ServiceOrderStatus;
use App\Enums\UserRole;
use App\Exceptions\ServiceOrderException;
use App\Models\Branch;
use App\Models\Client;
use App\Models\Employee;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderStatusLog;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\Workshop\ServiceOrderService;
use App\Services\Workshop\ServiceOrderStateMachine;
use App\Support\Branch\BranchContext;
use Database\Seeders\BranchSeeder;
use Database\Seeders\CatalogAndSeriesSeeder;
use Database\Seeders\CompanySettingSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\WorkshopDemoSeeder;

beforeEach(function (): void {
    $this->seed(CompanySettingSeeder::class);
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BranchSeeder::class);
    $this->seed(WorkshopDemoSeeder::class);
    $this->seed(CatalogAndSeriesSeeder::class);
});

test('CA-06-01: ServiceOrderStateMachine enforces full valid lifecycle, rejects invalid transitions, and requires reason for cancellation/withdrawal', function (): void {
    $machine = app(ServiceOrderStateMachine::class);

    // Invalid direct skips and terminal exits are rejected
    expect($machine->canTransition(ServiceOrderStatus::Quote, ServiceOrderStatus::InProgress))->toBeFalse()
        ->and($machine->canTransition(ServiceOrderStatus::Quote, ServiceOrderStatus::Ready))->toBeFalse()
        ->and($machine->canTransition(ServiceOrderStatus::Received, ServiceOrderStatus::Ready))->toBeFalse()
        ->and($machine->canTransition(ServiceOrderStatus::Received, ServiceOrderStatus::Delivered))->toBeFalse()
        ->and($machine->canTransition(ServiceOrderStatus::InProgress, ServiceOrderStatus::Delivered))->toBeFalse()
        ->and($machine->canTransition(ServiceOrderStatus::WaitingParts, ServiceOrderStatus::Ready))->toBeFalse()
        ->and($machine->canTransition(ServiceOrderStatus::WaitingApproval, ServiceOrderStatus::Delivered))->toBeFalse()
        ->and($machine->canTransition(ServiceOrderStatus::Delivered, ServiceOrderStatus::InProgress))->toBeFalse()
        ->and($machine->canTransition(ServiceOrderStatus::Cancelled, ServiceOrderStatus::Received))->toBeFalse()
        ->and($machine->canTransition(ServiceOrderStatus::Rejected, ServiceOrderStatus::Received))->toBeFalse()
        ->and($machine->canTransition(ServiceOrderStatus::WithdrawnUnfinished, ServiceOrderStatus::InProgress))->toBeFalse();

    // Valid bidirectional waiting loops and lifecycle steps
    expect($machine->canTransition(ServiceOrderStatus::Quote, ServiceOrderStatus::Received))->toBeTrue()
        ->and($machine->canTransition(ServiceOrderStatus::Quote, ServiceOrderStatus::Rejected))->toBeTrue()
        ->and($machine->canTransition(ServiceOrderStatus::Received, ServiceOrderStatus::InProgress))->toBeTrue()
        ->and($machine->canTransition(ServiceOrderStatus::InProgress, ServiceOrderStatus::WaitingParts))->toBeTrue()
        ->and($machine->canTransition(ServiceOrderStatus::WaitingParts, ServiceOrderStatus::InProgress))->toBeTrue()
        ->and($machine->canTransition(ServiceOrderStatus::InProgress, ServiceOrderStatus::WaitingApproval))->toBeTrue()
        ->and($machine->canTransition(ServiceOrderStatus::WaitingApproval, ServiceOrderStatus::InProgress))->toBeTrue()
        ->and($machine->canTransition(ServiceOrderStatus::InProgress, ServiceOrderStatus::Ready))->toBeTrue()
        ->and($machine->canTransition(ServiceOrderStatus::Ready, ServiceOrderStatus::Delivered))->toBeTrue();

    // Reason mandatory for cancelled and withdrawn_unfinished
    expect(static fn () => $machine->assertCanTransition(ServiceOrderStatus::Received, ServiceOrderStatus::Cancelled, '   '))
        ->toThrow(ServiceOrderException::class);

    expect(static fn () => $machine->assertCanTransition(ServiceOrderStatus::InProgress, ServiceOrderStatus::WithdrawnUnfinished, null))
        ->toThrow(ServiceOrderException::class);
});

test('CA-06-01: HTTP transitions enforce state machine, 1-click quote conversion, immutable logs, cancel RBAC, and 409 Conflict on stale lock_version', function (): void {
    $branchA = Branch::query()->where('code', 'SUC-01')->firstOrFail();
    $branchB = Branch::query()->where('code', 'SUC-02')->firstOrFail();
    $vehicle = Vehicle::query()->where('plate', 'B1-4821')->firstOrFail();
    $client = Client::query()->findOrFail($vehicle->current_owner_id);
    $mechanicA = Employee::query()->withoutBranchScope()->where('branch_id', $branchA->id)->firstOrFail();
    $mechanicB = Employee::query()->withoutBranchScope()->where('branch_id', $branchB->id)->firstOrFail();

    $operator = User::factory()->create([
        'branch_id' => $branchA->id,
        'must_change_password' => false,
    ]);
    $operator->assignRole(UserRole::Mechanic->value);

    $manager = User::factory()->create([
        'branch_id' => $branchA->id,
        'must_change_password' => false,
    ]);
    $manager->assignRole(UserRole::BranchManager->value);

    // 1. Cross-branch mechanic assignment is rejected
    $this->actingAs($operator)
        ->post('/service-orders', [
            'initial_status' => ServiceOrderStatus::Quote->value,
            'client_id' => $client->id,
            'vehicle_id' => $vehicle->id,
            'lead_employee_id' => $mechanicB->id,
            'service_type' => ServiceOrderServiceType::Corrective->value,
            'payer_type' => ServiceOrderPayerType::Client->value,
            'mileage' => 19000,
            'fuel_level' => FuelLevel::Half->value,
            'reported_issue' => 'Revisión general de embrague.',
        ])
        ->assertSessionHasErrors('lead_employee_id');

    // 2. Create quote order cleanly with Branch A mechanic
    $this->actingAs($operator)
        ->post('/service-orders', [
            'initial_status' => ServiceOrderStatus::Quote->value,
            'client_id' => $client->id,
            'vehicle_id' => $vehicle->id,
            'lead_employee_id' => $mechanicA->id,
            'service_type' => ServiceOrderServiceType::Corrective->value,
            'payer_type' => ServiceOrderPayerType::Client->value,
            'mileage' => 19050,
            'fuel_level' => FuelLevel::Half->value,
            'gas_level' => FuelLevel::Quarter->value,
            'reported_issue' => 'Embrague patina en pendiente.',
        ])
        ->assertRedirect();

    $order = ServiceOrder::query()->withoutBranchScope()->latest('id')->firstOrFail();
    expect($order->order_code)->toStartWith('OS01-')
        ->and($order->status)->toBe(ServiceOrderStatus::Quote)
        ->and($order->lock_version)->toBe(1)
        ->and($vehicle->refresh()->current_odometer_km)->toBe(19050);

    // 3. Invalid transition quote -> in_progress rejected with 422
    $this->actingAs($operator)
        ->postJson("/service-orders/{$order->id}/transition", [
            'to_status' => ServiceOrderStatus::InProgress->value,
            'lock_version' => 1,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('to_status');

    // 4. 1-click conversion quote -> received succeeds and increments lock_version to 2
    $this->actingAs($operator)
        ->post("/service-orders/{$order->id}/transition", [
            'to_status' => ServiceOrderStatus::Received->value,
            'lock_version' => 1,
        ])
        ->assertRedirect();

    $order->refresh();
    expect($order->status)->toBe(ServiceOrderStatus::Received)
        ->and($order->lock_version)->toBe(2);

    // 5. Stale lock_version = 1 on update, inspection update, and transition MUST return 409 Conflict
    $this->actingAs($operator)
        ->put("/service-orders/{$order->id}", [
            'lock_version' => 1,
            'lead_employee_id' => $mechanicA->id,
            'service_type' => ServiceOrderServiceType::Corrective->value,
            'payer_type' => ServiceOrderPayerType::Client->value,
            'mileage' => 19050,
            'fuel_level' => FuelLevel::Half->value,
            'reported_issue' => 'Edición obsoleta',
        ])
        ->assertStatus(409)
        ->assertJsonPath('code', 'stale_lock_version')
        ->assertJsonPath('current_lock_version', 2);

    $this->actingAs($operator)
        ->put("/service-orders/{$order->id}/inspection", [
            'lock_version' => 1,
            'spare_tire' => 'ok',
            'jack_and_wrench' => 'ok',
            'canopy_roof' => 'ok',
            'windshield' => 'ok',
            'wiper' => 'ok',
            'doors_curtains' => 'ok',
            'mirrors' => 'ok',
            'radio_speakers' => 'not_applicable',
            'battery' => 'ok',
            'gas_tank_valve' => 'ok',
            'ownership_card_soat' => 'ok',
        ])
        ->assertStatus(409)
        ->assertJsonPath('current_lock_version', 2);

    $this->actingAs($operator)
        ->post("/service-orders/{$order->id}/transition", [
            'to_status' => ServiceOrderStatus::InProgress->value,
            'lock_version' => 1,
        ])
        ->assertStatus(409)
        ->assertJsonPath('current_lock_version', 2);

    // 6. Valid edit with lock_version = 2 succeeds and bumps lock_version to 3
    $this->actingAs($operator)
        ->put("/service-orders/{$order->id}", [
            'lock_version' => 2,
            'lead_employee_id' => $mechanicA->id,
            'service_type' => ServiceOrderServiceType::Corrective->value,
            'payer_type' => ServiceOrderPayerType::Client->value,
            'mileage' => 19060,
            'fuel_level' => FuelLevel::Half->value,
            'reported_issue' => 'Embrague patina en pendiente.',
            'diagnosis_notes' => 'Confirmado desgaste de discos de embrague.',
        ])
        ->assertRedirect("/service-orders/{$order->id}");

    expect($order->refresh()->lock_version)->toBe(3);

    // 7. Operator cannot cancel (403); branch_manager requires non-empty reason (422) then succeeds
    $this->actingAs($operator)
        ->post("/service-orders/{$order->id}/transition", [
            'to_status' => ServiceOrderStatus::Cancelled->value,
            'lock_version' => 3,
            'reason' => 'Intento sin permiso',
        ])
        ->assertForbidden();

    $this->actingAs($manager)
        ->postJson("/service-orders/{$order->id}/transition", [
            'to_status' => ServiceOrderStatus::Cancelled->value,
            'lock_version' => 3,
            'reason' => '',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('reason');

    $this->actingAs($manager)
        ->post("/service-orders/{$order->id}/transition", [
            'to_status' => ServiceOrderStatus::Cancelled->value,
            'lock_version' => 3,
            'reason' => 'Cliente desistió del ingreso antes de desarmar.',
        ])
        ->assertRedirect();

    $order->refresh();
    expect($order->status)->toBe(ServiceOrderStatus::Cancelled)
        ->and($order->closed_at)->not->toBeNull()
        ->and($order->cancellation_reason)->toBe('Cliente desistió del ingreso antes de desarmar.');

    // 8. Status logs are strictly immutable
    $logs = ServiceOrderStatusLog::query()->withoutBranchScope()->where('service_order_id', $order->id)->get();
    expect($logs)->toHaveCount(3);

    $firstLog = $logs->firstOrFail();
    expect(static function () use ($firstLog): void {
        $firstLog->reason = 'Alterado';
        $firstLog->save();
    })->toThrow(ServiceOrderException::class);

    expect(static function () use ($firstLog): void {
        $firstLog->delete();
    })->toThrow(ServiceOrderException::class);
});

test('full repair loop with waiting_parts and waiting_approval logs every transition cleanly', function (): void {
    $branchA = Branch::query()->where('code', 'SUC-01')->firstOrFail();
    $vehicle = Vehicle::query()->where('plate', 'A4-9102')->firstOrFail();
    $client = Client::query()->findOrFail($vehicle->current_owner_id);
    $operator = User::factory()->create(['branch_id' => $branchA->id, 'must_change_password' => false]);
    $operator->assignRole(UserRole::Operator->value);

    $service = app(ServiceOrderService::class);
    $order = app(BranchContext::class)->runForBranch($branchA->id, static fn (): ServiceOrder => $service->create($operator, [
        'initial_status' => ServiceOrderStatus::Received->value,
        'client_id' => $client->id,
        'vehicle_id' => $vehicle->id,
        'service_type' => ServiceOrderServiceType::Corrective->value,
        'payer_type' => ServiceOrderPayerType::Client->value,
        'mileage' => 32200,
        'fuel_level' => FuelLevel::Quarter->value,
        'reported_issue' => 'Fuga de aceite por retenedor.',
    ]));

    $steps = [
        ServiceOrderStatus::InProgress,
        ServiceOrderStatus::WaitingParts,
        ServiceOrderStatus::InProgress,
        ServiceOrderStatus::WaitingApproval,
        ServiceOrderStatus::InProgress,
        ServiceOrderStatus::Ready,
        ServiceOrderStatus::Delivered,
    ];

    foreach ($steps as $nextStatus) {
        $order = $service->transitionStatus($operator, $order, $nextStatus, $order->lock_version);
    }

    expect($order->status)->toBe(ServiceOrderStatus::Delivered)
        ->and($order->delivered_at)->not->toBeNull()
        ->and($order->closed_at)->not->toBeNull()
        ->and($order->lock_version)->toBe(8)
        ->and(ServiceOrderStatusLog::query()->withoutBranchScope()->where('service_order_id', $order->id)->count())->toBe(8);
});
