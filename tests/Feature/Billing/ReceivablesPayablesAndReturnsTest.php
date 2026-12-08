<?php

declare(strict_types=1);

use App\Enums\CurrencyCode;
use App\Enums\DocumentSeriesType;
use App\Enums\InvoiceElectronicStatus;
use App\Enums\InvoiceOrigin;
use App\Enums\InvoicePaymentStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentCondition;
use App\Enums\PaymentDirection;
use App\Enums\PaymentMethod;
use App\Enums\PaymentTargetType;
use App\Enums\PurchaseDocumentType;
use App\Enums\StockMovementType;
use App\Enums\TaxAffectation;
use App\Enums\TaxRegime;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Client;
use App\Models\DocumentSeries;
use App\Models\Invoice;
use App\Models\InvoiceReturn;
use App\Models\Payment;
use App\Models\PaymentTerm;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseReturn;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Billing\InvoiceBalanceService;
use App\Services\Cash\CashRegisterService;
use App\Services\InventoryService;
use App\Services\Pos\PosService;
use App\Support\Branch\BranchContext;
use Carbon\CarbonImmutable;
use Database\Seeders\BranchSeeder;
use Database\Seeders\CatalogAndSeriesSeeder;
use Database\Seeders\CompanySettingSeeder;
use Database\Seeders\PaymentCatalogSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\TaxRateSeeder;
use Database\Seeders\WorkshopDemoSeeder;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(CompanySettingSeeder::class);
    $this->seed(TaxRateSeeder::class);
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BranchSeeder::class);
    $this->seed(WorkshopDemoSeeder::class);
    $this->seed(CatalogAndSeriesSeeder::class);
    $this->seed(PaymentCatalogSeeder::class);

    $cashier = User::factory()->create([
        'branch_id' => null,
        'must_change_password' => false,
    ]);
    $cashier->assignRole(UserRole::GeneralAdmin->value);

    foreach (Branch::query()->get() as $branch) {
        app(BranchContext::class)->setBranch($branch);
        app(CashRegisterService::class)->openRegister($cashier, '10000.00', 'Apertura test 08A', $branch->id);
    }
    app(BranchContext::class)->reset();
});

test('CA-08A-03: customer return re-enters inventory at original cost_price_snapshot recalculating CPP preserving value = stock * CPP, adjusts AR and refunds overpayment, and rejects electronic Boleta/Factura', function (): void {
    $branchA = Branch::query()->where('code', 'SUC-01')->firstOrFail();
    $client = Client::query()->where('is_active', true)->firstOrFail();
    $clutch = Product::query()->where('sku', 'BAJ-EMB-TOR4T')->firstOrFail();
    $credit15 = PaymentTerm::query()->where('code', 'CREDITO-15')->firstOrFail();

    $managerA = User::factory()->create([
        'branch_id' => $branchA->id,
        'must_change_password' => false,
    ]);
    $managerA->assignRole(UserRole::BranchManager->value);

    app(BranchContext::class)->setBranch($branchA);
    $inventory = app(InventoryService::class);

    // 1. Seed initial batch: 10 units @ 50.0000 (value = 500.00, CPP = 50.0000)
    $inventory->directIn(
        branchId: $branchA->id,
        productId: $clutch->id,
        quantity: '10.0000',
        unitCost: '50.0000',
        actor: $managerA,
        notes: 'Lote inicial CPP 50',
    );

    // 2. POS credit sale of 4 units @ 85.00 = 340.00 -> cost_price_snapshot = 50.0000; remaining stock = 6 @ 50.00 = 300.00
    $invoice = app(PosService::class)->createSaleOrQuote($managerA, [
        'document_type' => DocumentSeriesType::InternalSaleNote->value,
        'client_id' => $client->id,
        'payment_condition' => PaymentCondition::Credit->value,
        'payment_term_id' => $credit15->id,
        'items' => [
            ['product_id' => $clutch->id, 'quantity' => '4', 'discount_percent' => '0'],
        ],
    ], $branchA->id);

    $invoiceItem = $invoice->items()->withoutBranchScope()->firstOrFail();
    expect($invoice->total)->toBe('340.00')
        ->and($invoiceItem->cost_price_snapshot)->toBe('50.0000');

    // 3. New inbound at higher cost: 6 units @ 70.0000 -> total stock = 12, value = 300 + 420 = 720.00, CPP = 60.0000
    $inventory->directIn(
        branchId: $branchA->id,
        productId: $clutch->id,
        quantity: '6.0000',
        unitCost: '70.0000',
        actor: $managerA,
        notes: 'Nuevo lote CPP 70',
    );

    $stock = BranchStock::query()->withoutBranchScope()
        ->where('branch_id', $branchA->id)
        ->where('product_id', $clutch->id)
        ->firstOrFail();
    expect($stock->physical_stock)->toBe('12.0000')
        ->and($stock->average_cost)->toBe('60.0000');

    // 4. Customer pays S/ 255.00 -> open balance_due becomes S/ 85.00
    $this->actingAs($managerA)
        ->post('/payments/customer', [
            'payment_method' => PaymentMethod::Cash->value,
            'amount' => '255.00',
            'allocations' => [
                ['invoice_id' => $invoice->id, 'amount' => '255.00'],
            ],
        ])
        ->assertRedirect();

    // 5. Customer returns 2 units (2 x 85.00 = 170.00):
    //    - Stock re-enters at ORIGINAL cost_price_snapshot = 50.0000 (NOT current CPP 60.0000) -> R-INV-04 #3
    //    - New stock = 14.0000, value = 720 + (2 * 50) = 820.00, new CPP = 820 / 14 = 58.5714
    //    - Financial split: cancels remaining 85.00 AR + creates 85.00 customer_refund payment
    //    - Zero UPDATE queries on `invoices`!
    $invoiceUpdates = [];
    DB::listen(static function ($query) use (&$invoiceUpdates): void {
        if (preg_match('/^\s*update\s+`?invoices`?\b/i', $query->sql) === 1) {
            $invoiceUpdates[] = $query->sql;
        }
    });

    $this->actingAs($managerA)
        ->post("/invoices/{$invoice->id}/returns", [
            'reason' => 'Cliente devolvió 2 discos por cambio de modelo',
            'refund_method' => PaymentMethod::Cash->value,
            'items' => [
                ['invoice_item_id' => $invoiceItem->id, 'quantity' => '2'],
            ],
        ])
        ->assertRedirect("/invoices/{$invoice->id}");

    $stock->refresh();
    $invoiceReturn = InvoiceReturn::query()->withoutBranchScope()
        ->with(['items' => static fn ($q) => $q->withoutBranchScope()])
        ->where('invoice_id', $invoice->id)
        ->firstOrFail();
    $refundPayment = Payment::query()->withoutBranchScope()->findOrFail($invoiceReturn->refund_payment_id);
    $derived = app(InvoiceBalanceService::class)->summarizeInvoice($invoice);

    expect($invoiceUpdates)->toBe([])
        ->and($stock->physical_stock)->toBe('14.0000')
        ->and($stock->average_cost)->toBe('58.5714')
        ->and($invoiceReturn->total_amount)->toBe('170.00')
        ->and($invoiceReturn->credit_applied_amount)->toBe('85.00')
        ->and($invoiceReturn->refund_amount)->toBe('85.00')
        ->and($refundPayment->direction)->toBe(PaymentDirection::Out)
        ->and($refundPayment->target_type)->toBe(PaymentTargetType::CustomerRefund)
        ->and($refundPayment->amount_pen)->toBe('85.00')
        ->and($derived['returned_total'])->toBe('170.00')
        ->and($derived['credit_applied_total'])->toBe('85.00')
        ->and($derived['refunded_total'])->toBe('85.00')
        ->and($derived['balance_due'])->toBe('0.00')
        ->and($derived['payment_status'])->toBe(InvoicePaymentStatus::Paid)
        ->and(
            StockMovement::query()->withoutBranchScope()
                ->where('branch_id', $branchA->id)
                ->where('movement_type', StockMovementType::CustomerReturnIn->value)
                ->where('unit_cost', '50.0000')
                ->count(),
        )->toBe(1);

    // Over-returning beyond remaining 2 units is rejected
    $this->actingAs($managerA)
        ->post("/invoices/{$invoice->id}/returns", [
            'reason' => 'Intento de devolver más de lo vendido',
            'items' => [
                ['invoice_item_id' => $invoiceItem->id, 'quantity' => '3'],
            ],
        ])
        ->assertSessionHasErrors('items.0.quantity');

    // Electronic Boleta / Factura rejects internal returns requiring Phase 09 SUNAT Credit Note (R-TAX-03)
    $boletaSeries = DocumentSeries::query()->withoutBranchScope()
        ->where('branch_id', $branchA->id)
        ->where('document_type', DocumentSeriesType::Boleta->value)
        ->firstOrFail();

    $boleta = Invoice::query()->create([
        'branch_id' => $branchA->id,
        'origin' => InvoiceOrigin::Pos,
        'document_series_id' => $boletaSeries->id,
        'document_type' => DocumentSeriesType::Boleta,
        'series' => $boletaSeries->series,
        'correlative' => 1,
        'full_number' => "{$boletaSeries->series}-00000001",
        'client_id' => $client->id,
        'client_document_type' => $client->document_type,
        'client_document_number' => $client->document_number,
        'client_name' => $client->full_name,
        'status' => InvoiceStatus::Issued,
        'payment_status' => InvoicePaymentStatus::Unpaid,
        'electronic_status' => InvoiceElectronicStatus::Accepted,
        'payment_condition' => PaymentCondition::Cash,
        'tax_regime_snapshot' => TaxRegime::Rmt,
        'currency_code' => CurrencyCode::Pen,
        'exchange_rate' => '1.0000',
        'tax_rate_percent' => '18.0000',
        'taxable_amount' => '72.03',
        'exempt_amount' => '0.00',
        'unaffected_amount' => '0.00',
        'discount_total' => '0.00',
        'subtotal' => '72.03',
        'tax_amount' => '12.97',
        'total' => '85.00',
        'internal_cost_total' => '50.00',
        'paid_amount' => '0.00',
        'balance_due' => '85.00',
        'issued_by' => $managerA->id,
        'issued_at' => now(),
    ]);

    $this->actingAs($managerA)
        ->post("/invoices/{$boleta->id}/returns", [
            'reason' => 'Intento de devolución directa sobre Boleta electrónica',
            'items' => [
                ['invoice_item_id' => $invoiceItem->id, 'quantity' => '1'],
            ],
        ])
        ->assertSessionHasErrors('invoice');

    // Verify invoice show page displays return history and zero discrepancies on inventory:reconcile
    $this->actingAs($managerA)
        ->get("/invoices/{$invoice->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('invoices/show')
            ->where('invoice.balance_due', '0.00')
            ->has('invoice.returns', 1)
        );

    $this->artisan('inventory:reconcile', ['--branch' => $branchA->id])
        ->expectsOutputToContain('0 discrepancias detectadas')
        ->assertSuccessful();
});

test('CxC exposes CRÉDITO AL badge and overdue alerts, and CxP applies supplier returns and supplier payments with RBAC and cross-branch isolation', function (): void {
    $branchA = Branch::query()->where('code', 'SUC-01')->firstOrFail();
    $branchB = Branch::query()->where('code', 'SUC-02')->firstOrFail();
    $client = Client::query()->where('is_active', true)->firstOrFail();
    $supplier = Supplier::query()->where('ruc', '20604512892')->firstOrFail();
    $oil = Product::query()->where('sku', 'BAJ-ACE-20W50')->firstOrFail();
    $clutch = Product::query()->where('sku', 'BAJ-EMB-TOR4T')->firstOrFail();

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

    $operatorA = User::factory()->create([
        'branch_id' => $branchA->id,
        'must_change_password' => false,
    ]);
    $operatorA->assignRole(UserRole::Operator->value);

    app(BranchContext::class)->setBranch($branchA);
    app(InventoryService::class)->directIn(
        branchId: $branchA->id,
        productId: $oil->id,
        quantity: '10.0000',
        unitCost: '18.5000',
        actor: $managerA,
        notes: 'Stock para prueba CxC',
    );

    // 1. Overdue credit invoice (due 5 days ago) in SUC-01
    $overdueDate = CarbonImmutable::now((string) config('app.timezone', 'America/Lima'))->subDays(5);
    $expectedBadge = 'CRÉDITO AL: '.$overdueDate->format('d-m-Y');

    app(PosService::class)->createSaleOrQuote($managerA, [
        'document_type' => DocumentSeriesType::InternalSaleNote->value,
        'client_id' => $client->id,
        'payment_condition' => PaymentCondition::Credit->value,
        'due_date' => $overdueDate->toDateString(),
        'items' => [
            ['product_id' => $oil->id, 'quantity' => '3', 'discount_percent' => '0'],
        ],
    ], $branchA->id);

    $this->actingAs($managerA)
        ->get('/accounts-receivable')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('billing/accounts-receivable')
            ->where('kpis.overdue_count', 1)
            ->where('kpis.total_receivable', '84.00')
            ->where('receivables.0.credit_badge', $expectedBadge)
            ->where('receivables.0.is_overdue', true)
            ->where('receivables.0.days_overdue', 5)
        );

    // 2. Credit Purchase in SUC-01: 10 units @ 50.00 net + 18% IGV = 590.00 PEN (due 2 days ago)
    $apDueDate = CarbonImmutable::now((string) config('app.timezone', 'America/Lima'))->subDays(2);
    $this->actingAs($managerA)
        ->post('/purchases', [
            'supplier_id' => $supplier->id,
            'document_type' => PurchaseDocumentType::Factura->value,
            'document_series' => 'F001',
            'document_number' => '00088001',
            'currency_code' => CurrencyCode::Pen->value,
            'exchange_rate' => '1.0000',
            'issued_at' => $apDueDate->subDays(15)->toDateString(),
            'payment_condition' => PaymentCondition::Credit->value,
            'due_date' => $apDueDate->toDateString(),
            'is_tax_credit_eligible' => true,
            'items' => [
                [
                    'product_id' => $clutch->id,
                    'quantity' => '10',
                    'unit_cost' => '50.00',
                    'tax_affectation' => TaxAffectation::Taxed->value,
                ],
            ],
        ])
        ->assertRedirect('/purchases');

    $purchase = Purchase::query()->withoutBranchScope()->where('document_number', '00088001')->firstOrFail();
    $purchaseItem = $purchase->items()->withoutBranchScope()->firstOrFail();

    // 3. Return 2 units to supplier -> reduces Kardex by 2 @ 50.00 AND creates PurchaseReturn reducing CxP by 118.00 (remaining AP = 472.00)
    $this->actingAs($managerA)
        ->post("/purchases/{$purchase->id}/return-item", [
            'purchase_item_id' => $purchaseItem->id,
            'quantity' => '2',
            'return_date' => now()->toDateString(),
            'reason' => 'Piezas defectuosas devueltas al distribuidor',
        ])
        ->assertRedirect('/purchases');

    $purchaseReturn = PurchaseReturn::query()->withoutBranchScope()->where('purchase_id', $purchase->id)->firstOrFail();
    expect($purchaseReturn->return_total_pen)->toBe('118.00');

    // Operator cannot access or pay CxP (403)
    $this->actingAs($operatorA)->get('/accounts-payable')->assertForbidden();
    $this->actingAs($operatorA)
        ->post('/payments/supplier', [
            'supplier_id' => $supplier->id,
            'payment_method' => PaymentMethod::Cash->value,
            'amount' => '100.00',
            'allocations' => [['purchase_id' => $purchase->id, 'amount' => '100.00']],
        ])
        ->assertForbidden();

    // Cross-branch managerB cannot pay SUC-01 purchase (403)
    $this->actingAs($managerB)
        ->post('/payments/supplier', [
            'supplier_id' => $supplier->id,
            'payment_method' => PaymentMethod::Cash->value,
            'amount' => '472.00',
            'allocations' => [['purchase_id' => $purchase->id, 'amount' => '472.00']],
        ])
        ->assertForbidden();

    // Check /accounts-payable shows derived returned_total_pen = 118.00 & balance_due_pen = 472.00
    $this->actingAs($managerA)
        ->get('/accounts-payable')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('billing/accounts-payable')
            ->where('kpis.total_payable', '472.00')
            ->where('kpis.overdue_count', 1)
            ->where('payables.0.returned_total_pen', '118.00')
            ->where('payables.0.balance_due_pen', '472.00')
        );

    // Pay remaining 472.00 to supplier -> AP balance becomes 0.00 (paid)
    $this->actingAs($managerA)
        ->post('/payments/supplier', [
            'supplier_id' => $supplier->id,
            'payment_method' => PaymentMethod::Cash->value,
            'amount' => '472.00',
            'allocations' => [
                ['purchase_id' => $purchase->id, 'amount' => '472.00'],
            ],
        ])
        ->assertRedirect();

    $apSummary = app(InvoiceBalanceService::class)->summarizePurchase($purchase);
    expect($apSummary['returned_total_pen'])->toBe('118.00')
        ->and($apSummary['paid_amount_pen'])->toBe('472.00')
        ->and($apSummary['balance_due_pen'])->toBe('0.00')
        ->and($apSummary['payment_status'])->toBe(InvoicePaymentStatus::Paid);

    $this->artisan('inventory:reconcile')->assertSuccessful();
});
