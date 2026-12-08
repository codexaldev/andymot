<?php

declare(strict_types=1);

use App\Enums\CurrencyCode;
use App\Enums\DocumentSeriesType;
use App\Enums\FuelLevel;
use App\Enums\InvoicePaymentStatus;
use App\Enums\PaymentCondition;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ServiceOrderItemType;
use App\Enums\ServiceOrderPayerType;
use App\Enums\ServiceOrderServiceType;
use App\Enums\ServiceOrderStatus;
use App\Enums\UserRole;
use App\Enums\YapeAccountProvider;
use App\Exceptions\InvoiceException;
use App\Exceptions\PaymentException;
use App\Http\Middleware\ResolveBranchContext;
use App\Models\Bank;
use App\Models\Branch;
use App\Models\Client;
use App\Models\Employee;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\PaymentTerm;
use App\Models\Product;
use App\Models\Service;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\YapeAccount;
use App\Services\Billing\InvoiceBalanceService;
use App\Services\Cash\CashRegisterService;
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
use Illuminate\Support\Facades\DB;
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

test('shared payment catalogs seed idempotently, allow general_admin CRUD in active branch, and block operator and global operational writes', function (): void {
    $branchA = Branch::query()->where('code', 'SUC-01')->firstOrFail();

    // Idempotent second seed
    $initialBanks = Bank::query()->count();
    $initialYape = YapeAccount::query()->count();
    $initialTerms = PaymentTerm::query()->count();
    $this->seed(PaymentCatalogSeeder::class);

    expect(Bank::query()->count())->toBe($initialBanks)
        ->and(YapeAccount::query()->count())->toBe($initialYape)
        ->and(PaymentTerm::query()->count())->toBe($initialTerms);

    $admin = User::factory()->create([
        'branch_id' => null,
        'must_change_password' => false,
    ]);
    $admin->assignRole(UserRole::GeneralAdmin->value);

    $operator = User::factory()->create([
        'branch_id' => $branchA->id,
        'must_change_password' => false,
    ]);
    $operator->assignRole(UserRole::Operator->value);

    // Operator can view payment catalogs but cannot mutate them
    $this->actingAs($operator)
        ->get('/settings/payment-catalogs')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/payment-catalogs')
            ->where('canManage', false)
        );

    $this->actingAs($operator)
        ->post('/settings/payment-catalogs/banks', [
            'code' => 'IBK-USD',
            'name' => 'Interbank Cuenta Dólares',
            'short_name' => 'Interbank',
            'currency_code' => CurrencyCode::Usd->value,
            'is_active' => true,
        ])
        ->assertForbidden();

    // General admin in active branch can create & update banks, Yape/Plin accounts, and payment terms
    $this->actingAs($admin)
        ->withSession([ResolveBranchContext::SESSION_MODE_KEY => 'branch', ResolveBranchContext::SESSION_BRANCH_ID_KEY => $branchA->id])
        ->post('/settings/payment-catalogs/banks', [
            'code' => 'SCOTIA-PEN',
            'name' => 'Scotiabank Perú Soles',
            'short_name' => 'Scotiabank',
            'account_number' => '000-4455667',
            'currency_code' => CurrencyCode::Pen->value,
            'is_active' => true,
        ])
        ->assertRedirect('/settings/payment-catalogs');

    $bank = Bank::query()->where('code', 'SCOTIA-PEN')->firstOrFail();

    $this->actingAs($admin)
        ->withSession([ResolveBranchContext::SESSION_MODE_KEY => 'branch', ResolveBranchContext::SESSION_BRANCH_ID_KEY => $branchA->id])
        ->put("/settings/payment-catalogs/banks/{$bank->id}", [
            'code' => 'SCOTIA-PEN',
            'name' => 'Scotiabank Perú Cuenta Corriente',
            'short_name' => 'Scotiabank',
            'account_number' => '000-4455668',
            'currency_code' => CurrencyCode::Pen->value,
            'is_active' => true,
        ])
        ->assertRedirect('/settings/payment-catalogs');

    expect($bank->fresh()->account_number)->toBe('000-4455668');

    $this->actingAs($admin)
        ->withSession([ResolveBranchContext::SESSION_MODE_KEY => 'branch', ResolveBranchContext::SESSION_BRANCH_ID_KEY => $branchA->id])
        ->post('/settings/payment-catalogs/yape-accounts', [
            'provider' => YapeAccountProvider::Plin->value,
            'alias' => 'Plin Taller Secundario',
            'phone_number' => '987654399',
            'holder_name' => 'Tesorería Taller',
            'is_active' => true,
        ])
        ->assertRedirect('/settings/payment-catalogs');

    $this->actingAs($admin)
        ->withSession([ResolveBranchContext::SESSION_MODE_KEY => 'branch', ResolveBranchContext::SESSION_BRANCH_ID_KEY => $branchA->id])
        ->post('/settings/payment-catalogs/payment-terms', [
            'code' => 'CRED-45',
            'name' => 'Crédito 45 días',
            'days' => 45,
            'is_default' => true,
            'is_active' => true,
        ])
        ->assertRedirect('/settings/payment-catalogs');

    expect(PaymentTerm::query()->where('code', 'CRED-45')->firstOrFail()->is_default)->toBeTrue()
        ->and(PaymentTerm::query()->where('is_default', true)->count())->toBe(1);

    // General admin in Global Operational mode is blocked from operational writes (403)
    $this->actingAs($admin)
        ->withSession([ResolveBranchContext::SESSION_MODE_KEY => 'global_operational', ResolveBranchContext::SESSION_BRANCH_ID_KEY => null])
        ->post('/settings/payment-catalogs/banks', [
            'code' => 'GLOB-BLK',
            'name' => 'Banco Bloqueado Global',
            'short_name' => 'Bloqueado',
            'currency_code' => CurrencyCode::Pen->value,
            'is_active' => true,
        ])
        ->assertForbidden();
});

test('CA-08A-01 & CA-08A-02: advance on in_progress order auto-allocates on settlement without mutating invoice row, and cross-branch payment returns 403', function (): void {
    $branchA = Branch::query()->where('code', 'SUC-01')->firstOrFail();
    $branchB = Branch::query()->where('code', 'SUC-02')->firstOrFail();
    $vehicle = Vehicle::query()->where('plate', 'B1-4821')->firstOrFail();
    $client = Client::query()->findOrFail($vehicle->current_owner_id);
    $mechanicA = Employee::query()->withoutBranchScope()->where('branch_id', $branchA->id)->firstOrFail();
    $oil = Product::query()->where('sku', 'BAJ-ACE-20W50')->firstOrFail();
    $service = Service::query()->where('code', 'SRV-MANT-5K')->firstOrFail();
    $yapeAccount = YapeAccount::query()->where('provider', YapeAccountProvider::Yape->value)->firstOrFail();
    $credit15 = PaymentTerm::query()->where('code', 'CREDITO-15')->firstOrFail();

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

    app(BranchContext::class)->setBranch($branchA);
    app(InventoryService::class)->directIn(
        branchId: $branchA->id,
        productId: $oil->id,
        quantity: '10.0000',
        unitCost: '18.5000',
        actor: $managerA,
        notes: 'Stock inicial orden',
    );

    $orderService = app(ServiceOrderService::class);
    $order = $orderService->create($managerA, [
        'initial_status' => ServiceOrderStatus::Received->value,
        'client_id' => $client->id,
        'vehicle_id' => $vehicle->id,
        'lead_employee_id' => $mechanicA->id,
        'service_type' => ServiceOrderServiceType::Preventive->value,
        'payer_type' => ServiceOrderPayerType::Client->value,
        'mileage' => 32000,
        'fuel_level' => FuelLevel::Half->value,
        'reported_issue' => 'Mantenimiento preventivo con adelanto',
    ]);
    $order = $orderService->transitionStatus($managerA, $order, ServiceOrderStatus::InProgress, $order->lock_version);

    // 2 x 28.00 = 56.00 + 1 x 45.00 = 45.00 => Total = 101.00
    $itemService = app(ServiceOrderItemService::class);
    $order = $itemService->addItem($managerA, $order, [
        'lock_version' => $order->lock_version,
        'item_type' => ServiceOrderItemType::PartStock->value,
        'product_id' => $oil->id,
        'quantity' => '2',
        'discount_percent' => '0',
    ]);
    $order = $itemService->addItem($managerA, $order, [
        'lock_version' => $order->lock_version,
        'item_type' => ServiceOrderItemType::Labor->value,
        'service_id' => $service->id,
        'employee_id' => $mechanicA->id,
        'quantity' => '1',
        'discount_percent' => '0',
    ]);

    // Cross-branch managerB attempting to record an advance on SUC-01 order -> 403
    $this->actingAs($managerB)
        ->post('/payments/customer', [
            'service_order_id' => $order->id,
            'payment_method' => PaymentMethod::Cash->value,
            'amount' => '30.00',
        ])
        ->assertForbidden();

    // Record S/ 40.00 Yape advance on in_progress order in SUC-01
    $this->actingAs($managerA)
        ->post('/payments/customer', [
            'service_order_id' => $order->id,
            'payment_method' => PaymentMethod::Yape->value,
            'yape_account_id' => $yapeAccount->id,
            'amount' => '40.00',
            'reference_number' => 'YAPE-998877',
            'notes' => 'Adelanto inicial para repuestos',
        ])
        ->assertRedirect();

    $advancePayment = Payment::query()->withoutBranchScope()
        ->where('service_order_id', $order->id)
        ->firstOrFail();

    expect($advancePayment->amount_pen)->toBe('40.00')
        ->and($advancePayment->branch_id)->toBe($branchA->id);

    // Settle order on credit (15 days) -> auto-allocates the 40.00 advance to the new invoice
    $this->actingAs($managerA)
        ->post("/service-orders/{$order->id}/settle", [
            'lock_version' => $order->lock_version,
            'document_type' => DocumentSeriesType::InternalSaleNote->value,
            'payment_condition' => PaymentCondition::Credit->value,
            'payment_term_id' => $credit15->id,
        ])
        ->assertRedirect("/service-orders/{$order->id}");

    $invoice = Invoice::query()->withoutBranchScope()
        ->where('service_order_id', $order->id)
        ->firstOrFail();

    $balanceService = app(InvoiceBalanceService::class);
    $afterSettle = $balanceService->summarizeInvoice($invoice);

    expect($invoice->total)->toBe('101.00')
        ->and($invoice->payment_condition)->toBe(PaymentCondition::Credit)
        ->and($invoice->due_date)->not->toBeNull()
        ->and(PaymentAllocation::query()->withoutBranchScope()->where('invoice_id', $invoice->id)->count())->toBe(1)
        ->and($afterSettle['paid_amount'])->toBe('40.00')
        ->and($afterSettle['balance_due'])->toBe('61.00')
        ->and($afterSettle['payment_status'])->toBe(InvoicePaymentStatus::Partial)
        // Raw DB columns on invoices were NEVER mutated by auto-allocation (CA-08A-02)
        ->and($invoice->getRawOriginal('paid_amount'))->toBe('0.00')
        ->and($invoice->getRawOriginal('payment_status'))->toBe(InvoicePaymentStatus::Unpaid->value);

    // Cross-branch managerB attempting to allocate a payment to SUC-01 invoice -> 403
    $this->actingAs($managerB)
        ->post('/payments/customer', [
            'payment_method' => PaymentMethod::Cash->value,
            'amount' => '61.00',
            'allocations' => [
                ['invoice_id' => $invoice->id, 'amount' => '61.00'],
            ],
        ])
        ->assertForbidden();

    // Pay remaining 61.00 and prove ZERO UPDATE queries hit the `invoices` table (CA-08A-02)
    $invoiceUpdates = [];
    DB::listen(static function ($query) use (&$invoiceUpdates): void {
        if (preg_match('/^\s*update\s+`?invoices`?\b/i', $query->sql) === 1) {
            $invoiceUpdates[] = $query->sql;
        }
    });

    $originalUpdatedAt = $invoice->updated_at?->toIso8601String();

    $this->actingAs($managerA)
        ->post('/payments/customer', [
            'payment_method' => PaymentMethod::Cash->value,
            'amount' => '61.00',
            'allocations' => [
                ['invoice_id' => $invoice->id, 'amount' => '61.00'],
            ],
        ])
        ->assertRedirect();

    $invoice->refresh();
    $afterFinalPay = $balanceService->summarizeInvoice($invoice);

    expect($invoiceUpdates)->toBe([])
        ->and($invoice->updated_at?->toIso8601String())->toBe($originalUpdatedAt)
        ->and($afterFinalPay['paid_amount'])->toBe('101.00')
        ->and($afterFinalPay['balance_due'])->toBe('0.00')
        ->and($afterFinalPay['payment_status'])->toBe(InvoicePaymentStatus::Paid);

    // Direct mutation attempt on issued invoice payment_status/balance_due is blocked by model guard
    expect(static function () use ($invoice): void {
        $invoice->payment_status = InvoicePaymentStatus::Paid;
        $invoice->save();
    })->toThrow(InvoiceException::class);
});

test('1 payment allocates across 2 same-branch invoices, payment and allocation are immutable, and audited void restores derived balances without mutating invoices', function (): void {
    $branchA = Branch::query()->where('code', 'SUC-01')->firstOrFail();
    $client = Client::query()->where('is_active', true)->firstOrFail();
    $oil = Product::query()->where('sku', 'BAJ-ACE-20W50')->firstOrFail();
    $bank = Bank::query()->where('is_active', true)->firstOrFail();
    $credit15 = PaymentTerm::query()->where('code', 'CREDITO-15')->firstOrFail();

    $managerA = User::factory()->create([
        'branch_id' => $branchA->id,
        'must_change_password' => false,
    ]);
    $managerA->assignRole(UserRole::BranchManager->value);

    app(BranchContext::class)->setBranch($branchA);
    app(InventoryService::class)->directIn(
        branchId: $branchA->id,
        productId: $oil->id,
        quantity: '20.0000',
        unitCost: '18.5000',
        actor: $managerA,
        notes: 'Stock POS multi-imputación',
    );

    $posService = app(PosService::class);
    // Two credit invoices of 2 x 28.00 = 56.00 each
    $inv1 = $posService->createSaleOrQuote($managerA, [
        'document_type' => DocumentSeriesType::InternalSaleNote->value,
        'client_id' => $client->id,
        'payment_condition' => PaymentCondition::Credit->value,
        'payment_term_id' => $credit15->id,
        'items' => [['product_id' => $oil->id, 'quantity' => '2', 'discount_percent' => '0']],
    ], $branchA->id);

    $inv2 = $posService->createSaleOrQuote($managerA, [
        'document_type' => DocumentSeriesType::InternalSaleNote->value,
        'client_id' => $client->id,
        'payment_condition' => PaymentCondition::Credit->value,
        'payment_term_id' => $credit15->id,
        'items' => [['product_id' => $oil->id, 'quantity' => '2', 'discount_percent' => '0']],
    ], $branchA->id);

    // 1 single bank transfer of 86.00 allocated across both invoices (56.00 + 30.00)
    $this->actingAs($managerA)
        ->post('/payments/customer', [
            'payment_method' => PaymentMethod::BankTransfer->value,
            'bank_id' => $bank->id,
            'amount' => '86.00',
            'reference_number' => 'BCP-123456',
            'allocations' => [
                ['invoice_id' => $inv1->id, 'amount' => '56.00'],
                ['invoice_id' => $inv2->id, 'amount' => '30.00'],
            ],
        ])
        ->assertRedirect();

    $payment = Payment::query()->withoutBranchScope()->where('reference_number', 'BCP-123456')->firstOrFail();
    $allocation = PaymentAllocation::query()->withoutBranchScope()->where('payment_id', $payment->id)->firstOrFail();
    $balanceService = app(InvoiceBalanceService::class);

    expect($balanceService->summarizeInvoice($inv1)['payment_status'])->toBe(InvoicePaymentStatus::Paid)
        ->and($balanceService->summarizeInvoice($inv1)['balance_due'])->toBe('0.00')
        ->and($balanceService->summarizeInvoice($inv2)['payment_status'])->toBe(InvoicePaymentStatus::Partial)
        ->and($balanceService->summarizeInvoice($inv2)['balance_due'])->toBe('26.00');

    // Payments & PaymentAllocations are immutable and cannot be deleted
    expect(static function () use ($payment): void {
        $payment->amount = '99.00';
        $payment->save();
    })->toThrow(PaymentException::class);

    expect(static function () use ($payment): void {
        $payment->delete();
    })->toThrow(PaymentException::class);

    expect(static function () use ($allocation): void {
        $allocation->amount = '10.00';
        $allocation->save();
    })->toThrow(PaymentException::class);

    // Modern /invoices & /payments Inertia pages render with derived fields and preview arrays
    $this->actingAs($managerA)
        ->get('/invoices')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('invoices/index')
            ->has('invoices.data', 2)
            ->has('invoices.data.0.items_preview')
            ->has('invoices.data.0.payments_preview')
        );

    $this->actingAs($managerA)
        ->get('/payments')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('billing/payments')
            ->has('payments.data', 1)
        );

    // Voiding the payment with mandatory reason reverts derived balances without updating `invoices`
    $invoiceUpdates = [];
    DB::listen(static function ($query) use (&$invoiceUpdates): void {
        if (preg_match('/^\s*update\s+`?invoices`?\b/i', $query->sql) === 1) {
            $invoiceUpdates[] = $query->sql;
        }
    });

    $this->actingAs($managerA)
        ->post("/payments/{$payment->id}/void", [
            'void_reason' => 'Transferencia rechazada por el banco emisor',
        ])
        ->assertRedirect();

    $payment->refresh();

    expect($invoiceUpdates)->toBe([])
        ->and($payment->status)->toBe(PaymentStatus::Voided)
        ->and($payment->void_reason)->toBe('Transferencia rechazada por el banco emisor')
        ->and($balanceService->summarizeInvoice($inv1)['payment_status'])->toBe(InvoicePaymentStatus::Unpaid)
        ->and($balanceService->summarizeInvoice($inv1)['balance_due'])->toBe('56.00')
        ->and($balanceService->summarizeInvoice($inv2)['payment_status'])->toBe(InvoicePaymentStatus::Unpaid)
        ->and($balanceService->summarizeInvoice($inv2)['balance_due'])->toBe('56.00')
        ->and(Activity::query()->where('event', 'payment_voided')->exists())->toBeTrue();
});
