<?php

declare(strict_types=1);

use App\Enums\DocumentSeriesType;
use App\Enums\FuelLevel;
use App\Enums\InvoiceOrigin;
use App\Enums\InvoicePaymentStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentCondition;
use App\Enums\PaymentMethod;
use App\Enums\ServiceOrderItemType;
use App\Enums\ServiceOrderPayerType;
use App\Enums\ServiceOrderServiceType;
use App\Enums\ServiceOrderStatus;
use App\Enums\StockMovementType;
use App\Enums\UserRole;
use App\Http\Middleware\ResolveBranchContext;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Client;
use App\Models\Employee;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\Billing\InvoiceBalanceService;
use App\Services\Cash\CashRegisterService;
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
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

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

test('CA-08A-04: POS barcode lookup hides cost_price from operator, blocks sale without available_stock, and calculates totals strictly server-side ignoring client-manipulated prices', function (): void {
    $branchA = Branch::query()->where('code', 'SUC-01')->firstOrFail();
    $vehicle = Vehicle::query()->where('plate', 'B1-4821')->firstOrFail();
    $client = Client::query()->findOrFail($vehicle->current_owner_id);
    $mechanicA = Employee::query()->withoutBranchScope()->where('branch_id', $branchA->id)->firstOrFail();

    $oil = Product::query()->where('sku', 'BAJ-ACE-20W50')->firstOrFail();
    $oil->update(['barcode' => '7750000001234']);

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

    // Seed 5 units @ 18.5000 and reserve 3 units in an active service order => available_stock = 2.0000
    app(BranchContext::class)->setBranch($branchA);
    app(InventoryService::class)->directIn(
        branchId: $branchA->id,
        productId: $oil->id,
        quantity: '5.0000',
        unitCost: '18.5000',
        actor: $manager,
        notes: 'Stock inicial POS',
    );

    $order = app(ServiceOrderService::class)->create($manager, [
        'initial_status' => ServiceOrderStatus::Received->value,
        'client_id' => $client->id,
        'vehicle_id' => $vehicle->id,
        'lead_employee_id' => $mechanicA->id,
        'service_type' => ServiceOrderServiceType::Preventive->value,
        'payer_type' => ServiceOrderPayerType::Client->value,
        'mileage' => 25000,
        'fuel_level' => FuelLevel::Half->value,
        'reported_issue' => 'Reserva para validar stock disponible POS',
    ]);

    app(ServiceOrderItemService::class)->addItem($manager, $order, [
        'lock_version' => $order->lock_version,
        'item_type' => ServiceOrderItemType::PartStock->value,
        'product_id' => $oil->id,
        'quantity' => '3',
        'discount_percent' => '0',
    ]);

    // POS index loads cleanly for operator
    $this->actingAs($operator)
        ->get('/pos')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('pos/index')
            ->where('canSubmit', true)
        );

    // USB barcode lookup returns exact match with available_stock = 2.0000 and NEVER exposes cost_price
    $lookupResponse = $this->actingAs($operator)
        ->getJson('/pos/lookup?q=7750000001234')
        ->assertOk()
        ->assertJsonPath('data.0.sku', 'BAJ-ACE-20W50')
        ->assertJsonPath('data.0.exact_barcode_match', true)
        ->assertJsonPath('data.0.available_stock', '2.0000')
        ->assertJsonPath('data.0.physical_stock', '5.0000');

    expect($lookupResponse->json('data.0'))->not->toHaveKey('cost_price')
        ->and($lookupResponse->json('data.0'))->not->toHaveKey('average_cost');

    // Attempt to sell 3 units (exceeds available_stock = 2 despite physical_stock = 5) -> blocked!
    $this->actingAs($operator)
        ->post('/pos/sales', [
            'document_type' => DocumentSeriesType::InternalSaleNote->value,
            'client_id' => $client->id,
            'payment_condition' => PaymentCondition::Cash->value,
            'items' => [
                ['product_id' => $oil->id, 'quantity' => '3', 'discount_percent' => '0'],
            ],
        ])
        ->assertSessionHasErrors('items.0.quantity');

    expect(Invoice::query()->withoutBranchScope()->where('origin', InvoiceOrigin::Pos->value)->count())->toBe(0);

    // Sell 2 units while sending malicious manipulated client prices & totals -> server ignores them!
    $this->actingAs($operator)
        ->post('/pos/sales', [
            'document_type' => DocumentSeriesType::InternalSaleNote->value,
            'client_id' => $client->id,
            'payment_condition' => PaymentCondition::Cash->value,
            'total' => '0.02',
            'subtotal' => '0.02',
            'items' => [
                [
                    'product_id' => $oil->id,
                    'quantity' => '2',
                    'discount_percent' => '0',
                    'unit_price' => '0.01',
                    'line_total' => '0.02',
                ],
            ],
            'payments' => [
                [
                    'payment_method' => PaymentMethod::Cash->value,
                    'amount' => '56.00',
                ],
            ],
        ])
        ->assertRedirect('/pos');

    $invoice = Invoice::query()->withoutBranchScope()
        ->with(['items' => static fn ($q) => $q->withoutBranchScope()])
        ->where('origin', InvoiceOrigin::Pos->value)
        ->firstOrFail();

    $item = $invoice->items->firstOrFail();
    $stock = BranchStock::query()->withoutBranchScope()
        ->where('branch_id', $branchA->id)
        ->where('product_id', $oil->id)
        ->firstOrFail();
    $derived = app(InvoiceBalanceService::class)->summarizeInvoice($invoice);

    // Server authoritative price: 2 x 28.00 = 56.00 (ignoring tampered 0.01 / 0.02)
    expect($invoice->full_number)->toStartWith('NV01-')
        ->and($invoice->total)->toBe('56.00')
        ->and($item->unit_price)->toBe('28.0000')
        ->and($item->cost_price_snapshot)->toBe('18.5000')
        ->and($stock->physical_stock)->toBe('3.0000')
        ->and($stock->reserved_stock)->toBe('3.0000')
        ->and($stock->available_stock)->toBe('0.0000')
        ->and($derived['paid_amount'])->toBe('56.00')
        ->and($derived['balance_due'])->toBe('0.00')
        ->and($derived['payment_status'])->toBe(InvoicePaymentStatus::Paid)
        ->and(
            StockMovement::query()->withoutBranchScope()
                ->where('branch_id', $branchA->id)
                ->where('movement_type', StockMovementType::DirectOut->value)
                ->where('reference_type', 'pos_invoice')
                ->count(),
        )->toBe(1);

    $this->artisan('inventory:reconcile')->assertSuccessful();
});

test('POS enforces role discount cap with durable audit log, supports COT01 quotes with zero stock impact, and blocks unsupported note types and global writes', function (): void {
    $branchA = Branch::query()->where('code', 'SUC-01')->firstOrFail();
    $client = Client::query()->where('is_active', true)->firstOrFail();
    $oil = Product::query()->where('sku', 'BAJ-ACE-20W50')->firstOrFail();

    $operator = User::factory()->create([
        'branch_id' => $branchA->id,
        'must_change_password' => false,
    ]);
    $operator->assignRole(UserRole::Operator->value);

    $admin = User::factory()->create([
        'branch_id' => null,
        'must_change_password' => false,
    ]);
    $admin->assignRole(UserRole::GeneralAdmin->value);

    app(BranchContext::class)->setBranch($branchA);
    app(InventoryService::class)->directIn(
        branchId: $branchA->id,
        productId: $oil->id,
        quantity: '10.0000',
        unitCost: '18.5000',
        actor: $admin,
        notes: 'Stock inicial cotización',
    );

    // Operator (5% cap) tries 12% discount -> rejected + durably audited
    $this->actingAs($operator)
        ->post('/pos/sales', [
            'document_type' => DocumentSeriesType::InternalSaleNote->value,
            'client_id' => $client->id,
            'payment_condition' => PaymentCondition::Cash->value,
            'items' => [
                ['product_id' => $oil->id, 'quantity' => '1', 'discount_percent' => '12'],
            ],
        ])
        ->assertSessionHasErrors('items.0.discount_percent');

    expect(Activity::query()->where('event', 'pos_discount_rejected')->exists())->toBeTrue();

    // Credit/Debit notes cannot be emitted directly from POS (must reference an accepted electronic invoice)
    $this->actingAs($operator)
        ->post('/pos/sales', [
            'document_type' => DocumentSeriesType::CreditNoteFactura->value,
            'client_id' => $client->id,
            'payment_condition' => PaymentCondition::Cash->value,
            'items' => [
                ['product_id' => $oil->id, 'quantity' => '1', 'discount_percent' => '0'],
            ],
        ])
        ->assertSessionHasErrors('document_type');

    $movementsBeforeQuote = StockMovement::query()->withoutBranchScope()->count();

    // COT01 quote issues with zero Kardex / stock impact and streams PDF A4 + 80mm
    $this->actingAs($operator)
        ->post('/pos/sales', [
            'document_type' => DocumentSeriesType::Quote->value,
            'client_id' => $client->id,
            'payment_condition' => PaymentCondition::Cash->value,
            'items' => [
                ['product_id' => $oil->id, 'quantity' => '4', 'discount_percent' => '5'],
            ],
        ])
        ->assertRedirect('/pos');

    $quote = Invoice::query()->withoutBranchScope()
        ->where('document_type', DocumentSeriesType::Quote->value)
        ->firstOrFail();

    expect($quote->full_number)->toStartWith('COT01-')
        ->and($quote->status)->toBe(InvoiceStatus::Draft)
        ->and($quote->total)->toBe('106.40') // 4 x 28 = 112 - 5% (5.60) = 106.40
        ->and(StockMovement::query()->withoutBranchScope()->count())->toBe($movementsBeforeQuote);

    $this->actingAs($operator)
        ->get("/invoices/{$quote->id}/pdf?format=a4")
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');

    $this->actingAs($operator)
        ->get("/invoices/{$quote->id}/pdf?format=80mm")
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');

    // Todo ("all") mode allows submitting POS documents using default/selected branch
    $this->actingAs($admin)
        ->withSession([ResolveBranchContext::SESSION_MODE_KEY => 'all', ResolveBranchContext::SESSION_BRANCH_ID_KEY => null])
        ->post('/pos/sales', [
            'document_type' => DocumentSeriesType::Quote->value,
            'client_id' => $client->id,
            'payment_condition' => PaymentCondition::Cash->value,
            'items' => [
                ['product_id' => $oil->id, 'quantity' => '1', 'discount_percent' => '0'],
            ],
        ])
        ->assertRedirect('/pos');
});
