<?php

declare(strict_types=1);

use App\Enums\BranchContextMode;
use App\Enums\CashRegisterStatus;
use App\Enums\CommissionType;
use App\Enums\DocumentSeriesType;
use App\Enums\DocumentType;
use App\Enums\FuelType;
use App\Enums\InvoicePaymentStatus;
use App\Enums\MechanicSpecialty;
use App\Enums\PaymentCondition;
use App\Enums\PaymentMethod;
use App\Enums\ProductOrigin;
use App\Enums\ServiceOrderPayerType;
use App\Enums\ServiceOrderServiceType;
use App\Enums\SunatUnitCode;
use App\Enums\TaxAffectation;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\CashRegister;
use App\Models\Client;
use App\Models\DocumentSeries;
use App\Models\Employee;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\Billing\InvoiceBalanceService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Hash;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->branchMain = Branch::query()->create([
        'code' => 'SUC-01',
        'name' => 'Sede Principal',
        'address' => 'Av. Principal 100',
        'fiscal_address' => 'Av. Principal 100, Lima',
        'ubigeo' => '150101',
        'sunat_establishment_code' => '0000',
        'phone' => '999000111',
        'is_main' => true,
        'is_active' => true,
    ]);

    $this->branchNorth = Branch::query()->create([
        'code' => 'SUC-02',
        'name' => 'Sede Lima Norte',
        'address' => 'Av. Norte 200',
        'fiscal_address' => 'Av. Norte 200, Lima',
        'ubigeo' => '150117',
        'sunat_establishment_code' => '0001',
        'phone' => '999000222',
        'is_main' => false,
        'is_active' => true,
    ]);

    foreach ([$this->branchMain, $this->branchNorth] as $idx => $branch) {
        DocumentSeries::query()->create([
            'branch_id' => $branch->id,
            'document_type' => DocumentSeriesType::InternalSaleNote,
            'series' => 'NV0'.($idx + 1),
            'current_number' => 0,
            'padding_length' => 8,
            'is_default' => true,
            'is_active' => true,
        ]);
        DocumentSeries::query()->create([
            'branch_id' => $branch->id,
            'document_type' => DocumentSeriesType::Boleta,
            'series' => 'B00'.($idx + 1),
            'current_number' => 0,
            'padding_length' => 8,
            'is_default' => true,
            'is_active' => true,
        ]);
    }

    $this->category = ProductCategory::query()->create([
        'slug' => 'repuestos-motor',
        'name' => 'Repuestos Motor',
        'is_active' => true,
    ]);

    $this->product = Product::query()->create([
        'product_category_id' => $this->category->id,
        'sku' => 'REP-001',
        'barcode' => '775000000001',
        'name' => 'Aceite 20W50 Bajaj 1L',
        'origin' => ProductOrigin::Original,
        'sunat_unit_code' => SunatUnitCode::Ltr,
        'tax_affectation' => TaxAffectation::Taxed,
        'base_sale_price' => '35.0000',
        'cost_price' => '20.0000',
        'minimum_stock' => '2.0000',
        'is_active' => true,
    ]);

    foreach ([$this->branchMain, $this->branchNorth] as $branch) {
        BranchStock::query()->create([
            'branch_id' => $branch->id,
            'product_id' => $this->product->id,
            'physical_stock' => '20.0000',
            'reserved_stock' => '0.0000',
            'average_cost' => '20.0000',
        ]);
    }

    $this->client = Client::query()->create([
        'document_type' => DocumentType::Dni,
        'document_number' => '45678912',
        'full_name' => 'Juan Carlos Quispe Ramos',
        'phone_whatsapp' => '987654321',
        'is_active' => true,
    ]);

    $this->vehicle = Vehicle::query()->create([
        'current_owner_id' => $this->client->id,
        'plate' => 'A1B-234',
        'brand' => 'Bajaj',
        'model' => 'Torito RE 4S',
        'year' => 2023,
        'fuel_type' => FuelType::Gasoline,
        'current_odometer_km' => 15000,
        'is_active' => true,
    ]);

    $makeUser = function (string $name, string $email, UserRole $role, ?int $branchId): User {
        $user = User::query()->create([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make('Secret#2026!'),
            'branch_id' => $branchId,
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $user->syncRoles([$role->value]);

        return $user;
    };

    $this->admin = $makeUser('Admin Principal', 'admin@test.local', UserRole::GeneralAdmin, null);
    $this->seller = $makeUser('Vendedor Mostrador', 'seller@test.local', UserRole::Seller, $this->branchMain->id);
    $this->mechanic = $makeUser('Mecanico Taller', 'mechanic@test.local', UserRole::Mechanic, $this->branchMain->id);
    $this->cashier = $makeUser('Cajero Principal', 'cashier@test.local', UserRole::Cashier, $this->branchMain->id);
    $this->accountant = $makeUser('Contador Global', 'accountant@test.local', UserRole::Accountant, null);
});

it('allows switching to Todo mode with consolidated read and unrestricted write while preserving existing record branch_id', function (): void {
    $northEmployee = Employee::query()->create([
        'branch_id' => $this->branchNorth->id,
        'document_type' => DocumentType::Dni,
        'document_number' => '70123456',
        'full_name' => 'Carlos Norte',
        'job_title' => 'Asistente',
        'is_mechanic' => false,
        'is_active' => true,
    ]);

    $this->actingAs($this->admin)
        ->put(route('branch-context.update'), [
            'mode' => BranchContextMode::All->value,
            'branch_id' => null,
        ])
        ->assertRedirect();

    expect(session('branch_context.mode'))->toBe('all');

    // Consolidated fiscal overview works in Todo mode
    $this->actingAs($this->admin)
        ->get(route('fiscal.overview'))
        ->assertOk();

    // Creating a cash register in Todo mode with explicit branch_id targets SUC-02
    $this->actingAs($this->admin)
        ->post(route('cash-registers.open'), [
            'branch_id' => $this->branchNorth->id,
            'opening_amount' => '150.00',
            'opening_notes' => 'Apertura desde modo Todo',
        ])
        ->assertRedirect();

    $register = CashRegister::query()->withoutBranchScope()->where('branch_id', $this->branchNorth->id)->first();
    expect($register)->not->toBeNull()
        ->and($register->status)->toBe(CashRegisterStatus::Open);

    // Closing that SUC-02 cash register while still in Todo mode preserves its branch_id
    $this->actingAs($this->admin)
        ->post(route('cash-registers.close', $register), [
            'counted_closing_amount' => '150.00',
            'closing_notes' => 'Cierre en modo Todo',
        ])
        ->assertRedirect();

    $register->refresh();
    expect($register->status)->toBe(CashRegisterStatus::Closed)
        ->and($register->branch_id)->toBe($this->branchNorth->id);

    // Editing an existing SUC-02 employee while in Todo mode preserves its branch_id
    $this->actingAs($this->admin)
        ->put(route('employees.update', $northEmployee), [
            'document_type' => DocumentType::Dni->value,
            'document_number' => '70123456',
            'full_name' => 'Carlos Norte Actualizado',
            'specialty' => MechanicSpecialty::General->value,
            'commission_type' => CommissionType::None->value,
            'commission_value' => '0.0000',
            'is_active' => true,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $northEmployee->refresh();
    expect($northEmployee->full_name)->toBe('Carlos Norte Actualizado')
        ->and($northEmployee->branch_id)->toBe($this->branchNorth->id);
});

it('enforces seller creates pending receipts only and cashier collects them while blocking cross-role actions', function (): void {
    // 1. Seller can access POS and create a pending receipt (no immediate payments)
    $this->actingAs($this->seller)
        ->get(route('pos.index'))
        ->assertOk();

    $this->actingAs($this->seller)
        ->post(route('pos.sales.store'), [
            'document_type' => DocumentSeriesType::InternalSaleNote->value,
            'client_id' => $this->client->id,
            'payment_condition' => PaymentCondition::Cash->value,
            'items' => [
                [
                    'product_id' => $this->product->id,
                    'quantity' => 2,
                    'discount_percent' => 0,
                ],
            ],
            'payments' => [],
        ])
        ->assertRedirect(route('pos.index'));

    $invoice = Invoice::query()->withoutBranchScope()->latest('id')->firstOrFail();
    expect($invoice->total)->toBe('70.00')
        ->and($invoice->payment_status)->toBe(InvoicePaymentStatus::Unpaid);

    // 2. Seller is strictly forbidden from sending immediate payments in POS
    $this->actingAs($this->seller)
        ->post(route('pos.sales.store'), [
            'document_type' => DocumentSeriesType::InternalSaleNote->value,
            'client_id' => $this->client->id,
            'payment_condition' => PaymentCondition::Cash->value,
            'items' => [
                [
                    'product_id' => $this->product->id,
                    'quantity' => 1,
                    'discount_percent' => 0,
                ],
            ],
            'payments' => [
                [
                    'payment_method' => PaymentMethod::Cash->value,
                    'amount' => '35.00',
                ],
            ],
        ])
        ->assertForbidden();

    // 3. Seller is forbidden from payments, cash registers, reception, purchases, fiscal, settings
    $this->actingAs($this->seller)->get(route('payments.index'))->assertForbidden();
    $this->actingAs($this->seller)->get(route('cash-registers.index'))->assertForbidden();
    $this->actingAs($this->seller)->get(route('service-orders.create'))->assertForbidden();
    $this->actingAs($this->seller)->get(route('purchases.index'))->assertForbidden();
    $this->actingAs($this->seller)->get(route('fiscal.overview'))->assertForbidden();
    $this->actingAs($this->seller)->get(route('settings.users.index'))->assertForbidden();

    // 4. Cashier is forbidden from POS and reception, but can open cash register and collect Seller's pending receipt
    $this->actingAs($this->cashier)->get(route('pos.index'))->assertForbidden();
    $this->actingAs($this->cashier)->get(route('service-orders.create'))->assertForbidden();
    $this->actingAs($this->cashier)->get(route('purchases.index'))->assertForbidden();
    $this->actingAs($this->cashier)->get(route('settings.users.index'))->assertForbidden();

    $this->actingAs($this->cashier)
        ->post(route('cash-registers.open'), [
            'opening_amount' => '100.00',
        ])
        ->assertRedirect();

    $this->actingAs($this->cashier)
        ->post(route('payments.customer.store'), [
            'payment_method' => PaymentMethod::Cash->value,
            'amount' => '70.00',
            'allocations' => [
                [
                    'invoice_id' => $invoice->id,
                    'amount' => '70.00',
                ],
            ],
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $summary = app(InvoiceBalanceService::class)->summarizeInvoice($invoice->fresh());
    expect($summary['payment_status'])->toBe(InvoicePaymentStatus::Paid)
        ->and($summary['balance_due'])->toBe('0.00');
});

it('reserves vehicle reception exclusively for mechanic and blocks all other roles including general_admin', function (): void {
    // Only mechanic can access reception form and submit reception
    $this->actingAs($this->mechanic)
        ->get(route('service-orders.create'))
        ->assertOk();

    $receptionPayload = [
        'client_id' => $this->client->id,
        'vehicle_id' => $this->vehicle->id,
        'payer_type' => ServiceOrderPayerType::Client->value,
        'service_type' => ServiceOrderServiceType::Preventive->value,
        'entry_odometer_km' => 15100,
        'customer_complaint' => 'Cambio de aceite y revisión de frenos',
        'is_quote' => false,
    ];

    $this->actingAs($this->mechanic)
        ->post(route('service-orders.store'), $receptionPayload)
        ->assertRedirect();

    // Mechanic is blocked from POS, payments, cash, purchases, fiscal, settings
    $this->actingAs($this->mechanic)->get(route('pos.index'))->assertForbidden();
    $this->actingAs($this->mechanic)->get(route('payments.index'))->assertForbidden();
    $this->actingAs($this->mechanic)->get(route('cash-registers.index'))->assertForbidden();
    $this->actingAs($this->mechanic)->get(route('purchases.index'))->assertForbidden();
    $this->actingAs($this->mechanic)->get(route('fiscal.overview'))->assertForbidden();
    $this->actingAs($this->mechanic)->get(route('settings.users.index'))->assertForbidden();

    // Every other role (including general_admin) gets 403 on reception GET and POST
    foreach ([$this->admin, $this->seller, $this->cashier, $this->accountant] as $nonMechanic) {
        $this->actingAs($nonMechanic)
            ->get(route('service-orders.create'))
            ->assertForbidden();

        $this->actingAs($nonMechanic)
            ->post(route('service-orders.store'), $receptionPayload)
            ->assertForbidden();
    }
});

it('enforces accountant strict read-only access and allows personal account security routes for every role', function (): void {
    // Accountant can read invoices and fiscal overview
    $this->actingAs($this->accountant)->get(route('invoices.index'))->assertOk();
    $this->actingAs($this->accountant)->get(route('fiscal.overview'))->assertOk();

    // Accountant is blocked from all write/operational modules
    $this->actingAs($this->accountant)->get(route('pos.index'))->assertForbidden();
    $this->actingAs($this->accountant)->get(route('cash-registers.index'))->assertForbidden();
    $this->actingAs($this->accountant)->get(route('service-orders.create'))->assertForbidden();
    $this->actingAs($this->accountant)->get(route('settings.users.index'))->assertForbidden();
    $this->actingAs($this->accountant)->get(route('settings.company.edit'))->assertForbidden();

    // Every role can access personal account routes without exposing audit log or backups
    foreach ([$this->admin, $this->seller, $this->mechanic, $this->cashier, $this->accountant] as $user) {
        $this->actingAs($user)->get(route('settings.password.edit'))->assertOk();
        $this->actingAs($user)->get('/settings/two-factor')->assertOk();
        $this->actingAs($user)->get(route('settings.sessions.index'))->assertOk();
    }

    foreach ([$this->seller, $this->mechanic, $this->cashier, $this->accountant] as $nonAdmin) {
        $this->actingAs($nonAdmin)->get(route('settings.audit-log.index'))->assertForbidden();
        $this->actingAs($nonAdmin)->get(route('settings.backups.index'))->assertForbidden();
    }
});
