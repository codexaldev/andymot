<?php

declare(strict_types=1);

use App\Enums\CommissionEntryType;
use App\Enums\DocumentSeriesType;
use App\Enums\FuelLevel;
use App\Enums\PaymentCondition;
use App\Enums\PaymentMethod;
use App\Enums\ServiceOrderItemType;
use App\Enums\ServiceOrderPayerType;
use App\Enums\ServiceOrderServiceType;
use App\Enums\ServiceOrderStatus;
use App\Enums\SunatCreditNoteReason;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\Client;
use App\Models\Employee;
use App\Models\Invoice;
use App\Models\MechanicCommission;
use App\Models\Service;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\Cash\CashRegisterService;
use App\Services\ElectronicInvoicing\ElectronicNoteService;
use App\Services\ElectronicInvoicing\Providers\FakeElectronicInvoicingProvider;
use App\Services\Workshop\ServiceOrderItemService;
use App\Services\Workshop\ServiceOrderService;
use App\Support\Branch\BranchContext;
use Database\Seeders\BranchSeeder;
use Database\Seeders\CatalogAndSeriesSeeder;
use Database\Seeders\CompanySettingSeeder;
use Database\Seeders\PaymentCatalogSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\TaxRateSeeder;
use Database\Seeders\WorkshopDemoSeeder;

beforeEach(function (): void {
    FakeElectronicInvoicingProvider::resetSimulation();
    $this->seed(CompanySettingSeeder::class);
    $this->seed(TaxRateSeeder::class);
    $this->seed(PaymentCatalogSeeder::class);
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BranchSeeder::class);
    $this->seed(WorkshopDemoSeeder::class);
    $this->seed(CatalogAndSeriesSeeder::class);
});

test('CA-10-03: accrues mechanic commission on 100% payment and inserts immutable negative reversal upon Credit Note cancellation', function (): void {
    $branch = Branch::query()->where('code', 'SUC-01')->firstOrFail();
    $vehicle = Vehicle::query()->firstOrFail();
    $client = Client::query()->where('is_active', true)->firstOrFail();
    // Carlos Quispe has percentage_labor = 30.0000%
    $mechanic = Employee::query()->withoutBranchScope()
        ->where('branch_id', $branch->id)
        ->where('document_number', '45218734')
        ->firstOrFail();
    $laborService = Service::query()->where('is_active', true)->firstOrFail();

    $manager = User::factory()->create(['branch_id' => $branch->id, 'must_change_password' => false]);
    $manager->assignRole(UserRole::BranchManager->value);

    // Open cash register for cash payment
    app(BranchContext::class)->setBranch($branch);
    app(CashRegisterService::class)->openRegister($manager, '100.00', 'Apertura prueba', $branch->id);

    $order = app(ServiceOrderService::class)->create($manager, [
        'initial_status' => ServiceOrderStatus::Received->value,
        'client_id' => $client->id,
        'vehicle_id' => $vehicle->id,
        'lead_employee_id' => $mechanic->id,
        'service_type' => ServiceOrderServiceType::Preventive->value,
        'payer_type' => ServiceOrderPayerType::Client->value,
        'mileage' => 14500,
        'fuel_level' => FuelLevel::Half->value,
        'reported_issue' => 'Afinamiento general',
    ]);

    app(ServiceOrderService::class)->transitionStatus($manager, $order, ServiceOrderStatus::InProgress, $order->lock_version);
    $order->refresh();

    app(ServiceOrderItemService::class)->addItem($manager, $order, [
        'lock_version' => $order->lock_version,
        'item_type' => ServiceOrderItemType::Labor->value,
        'service_id' => $laborService->id,
        'employee_id' => $mechanic->id,
        'quantity' => '1',
        'unit_price' => '100.00',
    ]);
    $order->refresh();
    app(BranchContext::class)->reset();

    // Settle as electronic Boleta (total = S/ 100.00, unpaid initially -> NO commission accrued yet)
    $this->actingAs($manager)
        ->post("/service-orders/{$order->id}/settle", [
            'lock_version' => $order->lock_version,
            'document_type' => DocumentSeriesType::Boleta->value,
            'payment_condition' => PaymentCondition::Cash->value,
        ])
        ->assertRedirect();

    $invoice = Invoice::query()->withoutBranchScope()->where('service_order_id', $order->id)->firstOrFail();
    expect(MechanicCommission::query()->withoutBranchScope()->where('invoice_id', $invoice->id)->count())->toBe(0);

    // Pay 100% of invoice -> accrues 30% of S/ 100.00 = S/ 30.00
    $this->actingAs($manager)
        ->post('/payments/customer', [
            'client_id' => $client->id,
            'payment_method' => PaymentMethod::Cash->value,
            'amount' => $invoice->total,
            'allocations' => [
                ['invoice_id' => $invoice->id, 'amount' => $invoice->total],
            ],
        ])
        ->assertRedirect();

    $accrual = MechanicCommission::query()->withoutBranchScope()
        ->where('invoice_id', $invoice->id)
        ->where('entry_type', CommissionEntryType::Accrual->value)
        ->firstOrFail();

    expect($accrual->commission_amount)->toBe('30.00')
        ->and($accrual->employee_id)->toBe($mechanic->id);

    // Ledger immutability: updating or deleting commission row MUST throw DomainException
    expect(static fn () => $accrual->update(['commission_amount' => '0.00']))->toThrow(DomainException::class)
        ->and(static fn () => $accrual->delete())->toThrow(DomainException::class);

    // Emit full SUNAT Credit Note cancelling the operation -> MUST insert negative compensating reversal (-30.00)
    app(BranchContext::class)->setBranch($branch);
    app(ElectronicNoteService::class)->issueCreditNote($manager, $invoice, [
        'reason_code' => SunatCreditNoteReason::OperationAnnulment->value,
        'reason_description' => 'Anulación de servicio por reclamo del cliente',
    ], $branch->id);
    app(BranchContext::class)->reset();

    $reversal = MechanicCommission::query()->withoutBranchScope()
        ->where('invoice_id', $invoice->id)
        ->where('entry_type', CommissionEntryType::Reversal->value)
        ->firstOrFail();

    expect($reversal->commission_amount)->toBe('-30.00')
        ->and($reversal->reversed_commission_id)->toBe($accrual->id);

    // Report page loads cleanly
    $this->actingAs($manager)->get('/commissions')->assertOk();
});
