<?php

declare(strict_types=1);

use App\Enums\DocumentSeriesType;
use App\Enums\DocumentType;
use App\Enums\ElectronicVoidType;
use App\Enums\FuelLevel;
use App\Enums\InvoiceElectronicStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentCondition;
use App\Enums\ServiceOrderItemType;
use App\Enums\ServiceOrderPayerType;
use App\Enums\ServiceOrderServiceType;
use App\Enums\ServiceOrderStatus;
use App\Enums\SunatCreditNoteReason;
use App\Enums\SunatDebitNoteReason;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Client;
use App\Models\ElectronicDocument;
use App\Models\ElectronicInvoicingSetting;
use App\Models\ElectronicVoidRequest;
use App\Models\Employee;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\Billing\InvoiceBalanceService;
use App\Services\Cash\CashRegisterService;
use App\Services\ElectronicInvoicing\Providers\FakeElectronicInvoicingProvider;
use App\Services\InventoryService;
use App\Services\Pos\PosService;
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
use Illuminate\Support\Facades\Storage;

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
        app(CashRegisterService::class)->openRegister($admin, '5000.00', 'Caja test 09 notes', $branch->id);
    }
    app(BranchContext::class)->reset();
});

afterEach(function (): void {
    FakeElectronicInvoicingProvider::resetSimulation();
});

test('CA-09-03: blocks simple cancellation of a service order that has an accepted electronic invoice demanding Credit Note or SUNAT Void', function (): void {
    $branchA = Branch::query()->where('code', 'SUC-01')->firstOrFail();
    $vehicle = Vehicle::query()->where('plate', 'B1-4821')->firstOrFail();
    $mechanic = Employee::query()->withoutBranchScope()->where('branch_id', $branchA->id)->firstOrFail();
    $oil = Product::query()->where('sku', 'BAJ-ACE-20W50')->firstOrFail();
    $client = Client::query()->where('is_active', true)->firstOrFail();

    $manager = User::factory()->create([
        'branch_id' => $branchA->id,
        'must_change_password' => false,
    ]);
    $manager->assignRole(UserRole::BranchManager->value);

    app(BranchContext::class)->setBranch($branchA);
    app(InventoryService::class)->directIn($branchA->id, $oil->id, '5.0000', '18.0000', $manager);

    $order = app(ServiceOrderService::class)->create($manager, [
        'initial_status' => ServiceOrderStatus::Received->value,
        'client_id' => $client->id,
        'vehicle_id' => $vehicle->id,
        'lead_employee_id' => $mechanic->id,
        'service_type' => ServiceOrderServiceType::Preventive->value,
        'payer_type' => ServiceOrderPayerType::Client->value,
        'mileage' => 16000,
        'fuel_level' => FuelLevel::Full->value,
        'reported_issue' => 'Servicio completo',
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
            'document_type' => DocumentSeriesType::Boleta->value,
            'payment_condition' => PaymentCondition::Cash->value,
        ])
        ->assertRedirect();

    $order->refresh();
    $invoice = Invoice::query()->withoutBranchScope()->where('service_order_id', $order->id)->firstOrFail();
    expect($invoice->electronic_status)->toBe(InvoiceElectronicStatus::Accepted);

    // Attempt simple cancellation -> MUST be rejected 422 explicitly mentioning Nota de Crédito / Baja
    $response = $this->actingAs($manager)
        ->postJson("/service-orders/{$order->id}/transition", [
            'to_status' => ServiceOrderStatus::Cancelled->value,
            'lock_version' => $order->lock_version,
            'reason' => 'Intento de anulación simple',
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['to_status']);

    expect((string) $response->json('errors.to_status.0'))->toContain('Nota de Crédito');
});

test('CA-09-04: validates full lifecycle with FakeElectronicInvoicingProvider for Factura, Boleta, NC, ND, Baja Factura (RA), Resumen Baja Boleta (RC), rejection, recovery, and archived XML/CDR/PDF', function (): void {
    $branchA = Branch::query()->where('code', 'SUC-01')->firstOrFail();
    $branchB = Branch::query()->where('code', 'SUC-02')->firstOrFail();
    $clutch = Product::query()->where('sku', 'BAJ-EMB-TOR4T')->firstOrFail();

    $rucClient = Client::query()->create([
        'document_type' => DocumentType::Ruc,
        'document_number' => '20601234565',
        'full_name' => 'Flota Torito Express S.A.C.',
        'is_active' => true,
    ]);

    $dniClient = Client::query()->create([
        'document_type' => DocumentType::Dni,
        'document_number' => '41223344',
        'full_name' => 'Miguel Angel Torres Castro',
        'is_active' => true,
    ]);

    $managerA = User::factory()->create(['branch_id' => $branchA->id, 'must_change_password' => false]);
    $managerA->assignRole(UserRole::BranchManager->value);

    $managerB = User::factory()->create(['branch_id' => $branchB->id, 'must_change_password' => false]);
    $managerB->assignRole(UserRole::BranchManager->value);

    app(BranchContext::class)->setBranch($branchA);
    app(InventoryService::class)->directIn($branchA->id, $clutch->id, '10.0000', '50.0000', $managerA);

    // 1. FACTURA issued & accepted + XML/CDR/Legal PDF archived on private disk
    $factura = app(PosService::class)->createSaleOrQuote($managerA, [
        'document_type' => DocumentSeriesType::Factura->value,
        'client_id' => $rucClient->id,
        'payment_condition' => PaymentCondition::Credit->value,
        'items' => [['product_id' => $clutch->id, 'quantity' => '2', 'discount_percent' => '0']],
    ], $branchA->id);

    $factura->refresh()->load('electronicDocument');
    $doc = $factura->electronicDocument;

    expect($factura->electronic_status)->toBe(InvoiceElectronicStatus::Accepted)
        ->and($doc)->toBeInstanceOf(ElectronicDocument::class)
        ->and($doc?->digest_hash)->not->toBeNull()
        ->and($doc?->qr_payload)->toContain($factura->series)
        ->and($doc?->xml_path)->not->toBeNull()
        ->and($doc?->cdr_path)->not->toBeNull()
        ->and($doc?->legal_pdf_a4_path)->not->toBeNull()
        ->and($doc?->legal_pdf_80mm_path)->not->toBeNull()
        ->and(Storage::disk('local')->exists((string) $doc?->xml_path))->toBeTrue()
        ->and(Storage::disk('local')->exists((string) $doc?->cdr_path))->toBeTrue()
        ->and(Storage::disk('local')->exists((string) $doc?->legal_pdf_a4_path))->toBeTrue()
        ->and(Storage::disk('local')->exists((string) $doc?->legal_pdf_80mm_path))->toBeTrue();

    app(BranchContext::class)->reset();

    // Authorized XML/CDR download works for Branch A, blocked 403 for Branch B
    $this->actingAs($managerA)->get("/invoices/{$factura->id}/electronic/xml")->assertOk();
    $this->actingAs($managerA)->get("/invoices/{$factura->id}/electronic/cdr")->assertOk();
    $this->actingAs($managerB)->get("/invoices/{$factura->id}/electronic/xml")->assertForbidden();

    // 2. CREDIT NOTE (FC01) partial item return -> restores 1 unit to Kardex + reduces derived AR balance
    $facturaItem = $factura->items()->withoutBranchScope()->firstOrFail();
    $this->actingAs($managerA)
        ->post("/invoices/{$factura->id}/electronic/credit-notes", [
            'reason_code' => SunatCreditNoteReason::PartialItemReturn->value,
            'reason_description' => 'Devolución de 1 kit por incompatibilidad de modelo',
            'items' => [
                ['invoice_item_id' => $facturaItem->id, 'quantity' => '1'],
            ],
        ])
        ->assertRedirect();

    $creditNote = Invoice::query()->withoutBranchScope()
        ->where('related_invoice_id', $factura->id)
        ->where('document_type', DocumentSeriesType::CreditNoteFactura->value)
        ->firstOrFail();

    $stockAfterNc = BranchStock::query()->withoutBranchScope()
        ->where('branch_id', $branchA->id)
        ->where('product_id', $clutch->id)
        ->firstOrFail();

    $balanceAfterNc = app(InvoiceBalanceService::class)->summarizeInvoice($factura->refresh());

    expect($creditNote->electronic_status)->toBe(InvoiceElectronicStatus::Accepted)
        ->and($creditNote->series)->toStartWith('FC')
        ->and($creditNote->total)->toBe('85.00')
        ->and($stockAfterNc->physical_stock)->toBe('9.0000')
        ->and($balanceAfterNc['balance_due'])->toBe('85.00');

    // 3. DEBIT NOTE (FD01) on Factura -> accepted
    $this->actingAs($managerA)
        ->post("/invoices/{$factura->id}/electronic/debit-notes", [
            'reason_code' => SunatDebitNoteReason::ValueIncrease->value,
            'reason_description' => 'Cargo adicional por envío expreso de repuesto',
            'amount' => '20.00',
        ])
        ->assertRedirect();

    $debitNote = Invoice::query()->withoutBranchScope()
        ->where('related_invoice_id', $factura->id)
        ->where('document_type', DocumentSeriesType::DebitNoteFactura->value)
        ->firstOrFail();

    expect($debitNote->electronic_status)->toBe(InvoiceElectronicStatus::Accepted)
        ->and($debitNote->series)->toStartWith('FD')
        ->and($debitNote->total)->toBe('20.00');

    // 4. FACTURA COMUNICACIÓN DE BAJA (RA) on a fresh accepted Factura
    app(BranchContext::class)->setBranch($branchA);
    $facturaForVoid = app(PosService::class)->createSaleOrQuote($managerA, [
        'document_type' => DocumentSeriesType::Factura->value,
        'client_id' => $rucClient->id,
        'payment_condition' => PaymentCondition::Credit->value,
        'items' => [['product_id' => $clutch->id, 'quantity' => '1', 'discount_percent' => '0']],
    ], $branchA->id);
    app(BranchContext::class)->reset();

    $this->actingAs($managerA)
        ->post("/invoices/{$facturaForVoid->id}/electronic/void", [
            'reason' => 'Error administrativo en emisión de Factura',
        ])
        ->assertRedirect();

    $facturaForVoid->refresh();
    $voidRa = ElectronicVoidRequest::query()->withoutBranchScope()->where('invoice_id', $facturaForVoid->id)->firstOrFail();

    expect($voidRa->void_type)->toBe(ElectronicVoidType::CommunicationVoidFactura)
        ->and($voidRa->batch_code)->toStartWith('RA-')
        ->and($voidRa->status)->toBe('accepted')
        ->and($facturaForVoid->electronic_status)->toBe(InvoiceElectronicStatus::Voided)
        ->and($facturaForVoid->status)->toBe(InvoiceStatus::Cancelled);

    // 5. BOLETA RESUMEN DIARIO DE BAJA (RC) on a fresh accepted Boleta
    app(BranchContext::class)->setBranch($branchA);
    $boletaForVoid = app(PosService::class)->createSaleOrQuote($managerA, [
        'document_type' => DocumentSeriesType::Boleta->value,
        'client_id' => $dniClient->id,
        'payment_condition' => PaymentCondition::Credit->value,
        'items' => [['product_id' => $clutch->id, 'quantity' => '1', 'discount_percent' => '0']],
    ], $branchA->id);
    app(BranchContext::class)->reset();

    $this->actingAs($managerA)
        ->post("/invoices/{$boletaForVoid->id}/electronic/void", [
            'reason' => 'Error de emisión en boleta electrónica',
        ])
        ->assertRedirect();

    $boletaForVoid->refresh();
    $voidRc = ElectronicVoidRequest::query()->withoutBranchScope()->where('invoice_id', $boletaForVoid->id)->firstOrFail();

    expect($voidRc->void_type)->toBe(ElectronicVoidType::DailySummaryVoidBoleta)
        ->and($voidRc->batch_code)->toStartWith('RC-')
        ->and($voidRc->status)->toBe('accepted')
        ->and($boletaForVoid->electronic_status)->toBe(InvoiceElectronicStatus::Voided)
        ->and($boletaForVoid->status)->toBe(InvoiceStatus::Cancelled);

    // 6. Void deadline exceeded -> rejected 422 instructing Credit Note
    app(BranchContext::class)->setBranch($branchA);
    $oldBoleta = app(PosService::class)->createSaleOrQuote($managerA, [
        'document_type' => DocumentSeriesType::Boleta->value,
        'client_id' => $dniClient->id,
        'payment_condition' => PaymentCondition::Credit->value,
        'items' => [['product_id' => $clutch->id, 'quantity' => '1', 'discount_percent' => '0']],
    ], $branchA->id);
    app(BranchContext::class)->reset();

    ElectronicInvoicingSetting::query()->update(['void_deadline_days' => 3]);
    Invoice::query()->withoutBranchScope()->whereKey($oldBoleta->id)->toBase()->update([
        'issued_at' => now()->subDays(10),
    ]);

    $this->actingAs($managerA)
        ->postJson("/invoices/{$oldBoleta->id}/electronic/void", [
            'reason' => 'Intento fuera de plazo legal',
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['invoice']);

    // 7. SUNAT REJECTION & RECOVERY via controlled manual resend
    FakeElectronicInvoicingProvider::simulateRejection('2022', 'Error temporal de validación simulada.');

    app(BranchContext::class)->setBranch($branchA);
    $rejectedBoleta = app(PosService::class)->createSaleOrQuote($managerA, [
        'document_type' => DocumentSeriesType::Boleta->value,
        'client_id' => $dniClient->id,
        'payment_condition' => PaymentCondition::Credit->value,
        'items' => [['product_id' => $clutch->id, 'quantity' => '1', 'discount_percent' => '0']],
    ], $branchA->id);
    app(BranchContext::class)->reset();

    $rejectedBoleta->refresh();
    expect($rejectedBoleta->electronic_status)->toBe(InvoiceElectronicStatus::Rejected);

    FakeElectronicInvoicingProvider::resetSimulation();

    $this->actingAs($managerA)
        ->post("/invoices/{$rejectedBoleta->id}/electronic/resend")
        ->assertRedirect();

    $rejectedBoleta->refresh();
    expect($rejectedBoleta->electronic_status)->toBe(InvoiceElectronicStatus::Accepted);
});
