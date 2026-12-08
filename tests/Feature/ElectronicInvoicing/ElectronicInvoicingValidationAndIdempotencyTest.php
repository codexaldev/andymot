<?php

declare(strict_types=1);

use App\Enums\DocumentSeriesType;
use App\Enums\DocumentType;
use App\Enums\FuelLevel;
use App\Enums\InvoiceElectronicStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentCondition;
use App\Enums\PaymentMethod;
use App\Enums\ServiceOrderItemType;
use App\Enums\ServiceOrderPayerType;
use App\Enums\ServiceOrderServiceType;
use App\Enums\ServiceOrderStatus;
use App\Enums\TaxRegime;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\Client;
use App\Models\CompanySetting;
use App\Models\DocumentSeries;
use App\Models\Employee;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\Cash\CashRegisterService;
use App\Services\CompanySettingsService;
use App\Services\ElectronicInvoicing\Providers\FakeElectronicInvoicingProvider;
use App\Services\InventoryService;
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
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BranchSeeder::class);
    $this->seed(WorkshopDemoSeeder::class);
    $this->seed(CatalogAndSeriesSeeder::class);
    $this->seed(PaymentCatalogSeeder::class);

    $admin = User::factory()->create(['branch_id' => null, 'must_change_password' => false]);
    $admin->assignRole(UserRole::GeneralAdmin->value);

    foreach (Branch::query()->get() as $branch) {
        app(BranchContext::class)->setBranch($branch);
        app(CashRegisterService::class)->openRegister($admin, '5000.00', 'Caja test 09', $branch->id);
    }
    app(BranchContext::class)->reset();
});

afterEach(function (): void {
    FakeElectronicInvoicingProvider::resetSimulation();
});

test('CA-09-01: rejects Factura under NRUS or without valid RUC; allows generic Boleta at S/ 700.00 and requires full name + SUNAT document at S/ 700.01', function (): void {
    $branchA = Branch::query()->where('code', 'SUC-01')->firstOrFail();

    $manager = User::factory()->create([
        'branch_id' => $branchA->id,
        'must_change_password' => false,
    ]);
    $manager->assignRole(UserRole::BranchManager->value);

    // Create two products priced specifically to test exact 700.00 vs 700.01 boundary
    $product700 = Product::query()->create([
        'sku' => 'TEST-BOL-700',
        'name' => 'Kit Motor Exacto 700',
        'origin' => 'original',
        'sunat_unit_code' => 'NIU',
        'is_fractional' => false,
        'tax_affectation' => 'taxed',
        'base_sale_price' => '700.0000',
        'cost_price' => '400.0000',
        'minimum_stock' => '1.0000',
        'is_active' => true,
    ]);

    $product70001 = Product::query()->create([
        'sku' => 'TEST-BOL-70001',
        'name' => 'Kit Motor Limite 700.01',
        'origin' => 'original',
        'sunat_unit_code' => 'NIU',
        'is_fractional' => false,
        'tax_affectation' => 'taxed',
        'base_sale_price' => '700.0100',
        'cost_price' => '400.0000',
        'minimum_stock' => '1.0000',
        'is_active' => true,
    ]);

    app(BranchContext::class)->setBranch($branchA);
    app(InventoryService::class)->directIn($branchA->id, $product700->id, '10.0000', '400.0000', $manager);
    app(InventoryService::class)->directIn($branchA->id, $product70001->id, '10.0000', '400.0000', $manager);
    app(BranchContext::class)->reset();

    $dniClient = Client::query()->create([
        'document_type' => DocumentType::Dni,
        'document_number' => '44556677',
        'full_name' => 'Carlos Alberto Rojas Vega',
        'is_active' => true,
    ]);

    $singleWordClient = Client::query()->create([
        'document_type' => DocumentType::Dni,
        'document_number' => '44556688',
        'full_name' => 'Carlos',
        'is_active' => true,
    ]);

    $rucClient = Client::query()->create([
        'document_type' => DocumentType::Ruc,
        'document_number' => '20601234565',
        'full_name' => 'Transportes Mototaxis Lima S.A.C.',
        'is_active' => true,
    ]);

    // 1. Under NRUS -> Factura MUST be rejected (422) even with valid RUC client and correlative stays 0
    $company = CompanySetting::query()->firstOrFail();
    $company->update(['tax_regime' => TaxRegime::Nrus]);
    app(CompanySettingsService::class)->forgetCache();

    $this->actingAs($manager)
        ->postJson('/pos/sales', [
            'document_type' => DocumentSeriesType::Factura->value,
            'client_id' => $rucClient->id,
            'payment_condition' => PaymentCondition::Cash->value,
            'items' => [['product_id' => $product700->id, 'quantity' => '1', 'discount_percent' => '0']],
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['document_type']);

    $facturaSeries = DocumentSeries::query()->withoutBranchScope()
        ->where('branch_id', $branchA->id)
        ->where('document_type', DocumentSeriesType::Factura->value)
        ->firstOrFail();
    expect($facturaSeries->current_number)->toBe(0);

    // Switch back to RMT -> Factura with DNI client (not RUC) MUST be rejected (422)
    $company->update(['tax_regime' => TaxRegime::Rmt]);
    app(CompanySettingsService::class)->forgetCache();

    $this->actingAs($manager)
        ->postJson('/pos/sales', [
            'document_type' => DocumentSeriesType::Factura->value,
            'client_id' => $dniClient->id,
            'payment_condition' => PaymentCondition::Cash->value,
            'items' => [['product_id' => $product700->id, 'quantity' => '1', 'discount_percent' => '0']],
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['client_id']);

    // 2. Boleta S/ 700.00 (exact threshold) PASSES as generic consumer (no client_id) + immediate cash payment
    $this->actingAs($manager)
        ->post('/pos/sales', [
            'document_type' => DocumentSeriesType::Boleta->value,
            'client_id' => null,
            'generic_consumer' => true,
            'payment_condition' => PaymentCondition::Cash->value,
            'items' => [['product_id' => $product700->id, 'quantity' => '1', 'discount_percent' => '0']],
            'payments' => [['payment_method' => PaymentMethod::Cash->value, 'amount' => '700.00']],
        ])
        ->assertRedirect();

    $genericBoleta = Invoice::query()->withoutBranchScope()
        ->where('document_type', DocumentSeriesType::Boleta->value)
        ->latest('id')
        ->firstOrFail();

    expect($genericBoleta->client_id)->toBeNull()
        ->and($genericBoleta->client_document_type)->toBe(DocumentType::None)
        ->and($genericBoleta->client_document_number)->toBe('00000000')
        ->and($genericBoleta->client_name)->toBe('CLIENTES VARIOS')
        ->and($genericBoleta->total)->toBe('700.00')
        ->and($genericBoleta->electronic_status)->toBe(InvoiceElectronicStatus::Accepted);

    // 3. Boleta S/ 700.01 generic -> MUST be rejected (422)
    $this->actingAs($manager)
        ->postJson('/pos/sales', [
            'document_type' => DocumentSeriesType::Boleta->value,
            'client_id' => null,
            'generic_consumer' => true,
            'payment_condition' => PaymentCondition::Cash->value,
            'items' => [['product_id' => $product70001->id, 'quantity' => '1', 'discount_percent' => '0']],
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['client_id']);

    // 4. Boleta S/ 700.01 with incomplete 1-word name -> MUST be rejected (422)
    $this->actingAs($manager)
        ->postJson('/pos/sales', [
            'document_type' => DocumentSeriesType::Boleta->value,
            'client_id' => $singleWordClient->id,
            'payment_condition' => PaymentCondition::Cash->value,
            'items' => [['product_id' => $product70001->id, 'quantity' => '1', 'discount_percent' => '0']],
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['client_id']);

    // 5. Boleta S/ 700.01 with full name + valid SUNAT DNI -> PASSES
    $this->actingAs($manager)
        ->post('/pos/sales', [
            'document_type' => DocumentSeriesType::Boleta->value,
            'client_id' => $dniClient->id,
            'payment_condition' => PaymentCondition::Cash->value,
            'items' => [['product_id' => $product70001->id, 'quantity' => '1', 'discount_percent' => '0']],
        ])
        ->assertRedirect();

    $identifiedBoleta = Invoice::query()->withoutBranchScope()
        ->where('client_id', $dniClient->id)
        ->where('document_type', DocumentSeriesType::Boleta->value)
        ->firstOrFail();

    expect($identifiedBoleta->total)->toBe('700.01')
        ->and($identifiedBoleta->electronic_status)->toBe(InvoiceElectronicStatus::Accepted);
});

test('CA-09-02: idempotency_key prevents duplicate correlatives and simulated PSE outage queues pending without blocking POS sale or workshop delivery', function (): void {
    $branchA = Branch::query()->where('code', 'SUC-01')->firstOrFail();
    $vehicle = Vehicle::query()->where('plate', 'B1-4821')->firstOrFail();
    $mechanic = Employee::query()->withoutBranchScope()->where('branch_id', $branchA->id)->firstOrFail();
    $oil = Product::query()->where('sku', 'BAJ-ACE-20W50')->firstOrFail();

    $rucClient = Client::query()->create([
        'document_type' => DocumentType::Ruc,
        'document_number' => '20601234565',
        'full_name' => 'Moto Servicios Andinos S.A.C.',
        'is_active' => true,
    ]);

    $manager = User::factory()->create([
        'branch_id' => $branchA->id,
        'must_change_password' => false,
    ]);
    $manager->assignRole(UserRole::BranchManager->value);

    app(BranchContext::class)->setBranch($branchA);
    app(InventoryService::class)->directIn($branchA->id, $oil->id, '10.0000', '18.0000', $manager);

    // 1. Simulate provider outage BEFORE POS Factura checkout
    FakeElectronicInvoicingProvider::simulateTransientOutage();
    $idemKey = 'pos-retry-key-001';

    $this->actingAs($manager)
        ->post('/pos/sales', [
            'document_type' => DocumentSeriesType::Factura->value,
            'client_id' => $rucClient->id,
            'idempotency_key' => $idemKey,
            'payment_condition' => PaymentCondition::Cash->value,
            'items' => [['product_id' => $oil->id, 'quantity' => '1', 'discount_percent' => '0']],
        ])
        ->assertRedirect();

    $seriesAfterFirst = DocumentSeries::query()->withoutBranchScope()
        ->where('branch_id', $branchA->id)
        ->where('document_type', DocumentSeriesType::Factura->value)
        ->firstOrFail();
    $correlativeAfterFirst = $seriesAfterFirst->current_number;

    $firstInvoice = Invoice::query()->withoutBranchScope()->where('idempotency_key', $idemKey)->firstOrFail();
    expect($firstInvoice->status)->toBe(InvoiceStatus::Issued)
        ->and($firstInvoice->electronic_status)->toBe(InvoiceElectronicStatus::Pending)
        ->and($firstInvoice->electronicDocument?->next_retry_at)->not->toBeNull();

    // 2. Retry SAME request with SAME idempotency_key -> MUST NOT create second invoice or consume correlative
    $this->actingAs($manager)
        ->post('/pos/sales', [
            'document_type' => DocumentSeriesType::Factura->value,
            'client_id' => $rucClient->id,
            'idempotency_key' => $idemKey,
            'payment_condition' => PaymentCondition::Cash->value,
            'items' => [['product_id' => $oil->id, 'quantity' => '1', 'discount_percent' => '0']],
        ])
        ->assertRedirect();

    $seriesAfterSecond = $seriesAfterFirst->refresh();
    expect($seriesAfterSecond->current_number)->toBe($correlativeAfterFirst)
        ->and(Invoice::query()->withoutBranchScope()->where('idempotency_key', $idemKey)->count())->toBe(1);

    // 3. Workshop settlement during PSE outage ALSO succeeds and delivers order without blocking
    app(BranchContext::class)->setBranch($branchA);
    $order = app(ServiceOrderService::class)->create($manager, [
        'initial_status' => ServiceOrderStatus::Received->value,
        'client_id' => $rucClient->id,
        'vehicle_id' => $vehicle->id,
        'lead_employee_id' => $mechanic->id,
        'service_type' => ServiceOrderServiceType::Preventive->value,
        'payer_type' => ServiceOrderPayerType::Client->value,
        'mileage' => 15000,
        'fuel_level' => FuelLevel::Half->value,
        'reported_issue' => 'Cambio de aceite',
    ]);

    app(ServiceOrderService::class)->transitionStatus($manager, $order, ServiceOrderStatus::InProgress, $order->lock_version);
    $order->refresh();

    app(ServiceOrderItemService::class)->addItem($manager, $order, [
        'lock_version' => $order->lock_version,
        'item_type' => ServiceOrderItemType::PartStock->value,
        'product_id' => $oil->id,
        'quantity' => '1',
    ]);
    $order->refresh();
    app(BranchContext::class)->reset();

    $this->actingAs($manager)
        ->post("/service-orders/{$order->id}/settle", [
            'lock_version' => $order->lock_version,
            'document_type' => DocumentSeriesType::Factura->value,
            'idempotency_key' => 'settle-retry-001',
            'payment_condition' => PaymentCondition::Cash->value,
        ])
        ->assertRedirect();

    $order->refresh();
    $orderInvoice = Invoice::query()->withoutBranchScope()->where('service_order_id', $order->id)->firstOrFail();

    expect($order->status)->toBe(ServiceOrderStatus::Delivered)
        ->and($orderInvoice->electronic_status)->toBe(InvoiceElectronicStatus::Pending);

    // 4. Restore connectivity and recover via controlled manual resend
    FakeElectronicInvoicingProvider::resetSimulation();

    $this->actingAs($manager)
        ->post("/invoices/{$orderInvoice->id}/electronic/resend")
        ->assertRedirect();

    $orderInvoice->refresh();
    expect($orderInvoice->electronic_status)->toBe(InvoiceElectronicStatus::Accepted);
});
