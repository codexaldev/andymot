<?php

declare(strict_types=1);

use App\Enums\DocumentSeriesType;
use App\Enums\DocumentType;
use App\Enums\FuelLevel;
use App\Enums\FuelType;
use App\Enums\InvoicePaymentStatus;
use App\Enums\PaymentCondition;
use App\Enums\PaymentMethod;
use App\Enums\PriceTier;
use App\Enums\ProductOrigin;
use App\Enums\ServiceOrderPayerType;
use App\Enums\ServiceOrderServiceType;
use App\Enums\SunatUnitCode;
use App\Enums\TaxAffectation;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Client;
use App\Models\DocumentSeries;
use App\Models\Invoice;
use App\Models\OperationalAuditLog;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\Billing\InvoiceBalanceService;
use Database\Seeders\CompanySettingSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(CompanySettingSeeder::class);
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->branch = Branch::query()->create([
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

    foreach ([
        [DocumentSeriesType::ServiceOrder, 'OS01'],
        [DocumentSeriesType::InternalSaleNote, 'NV01'],
        [DocumentSeriesType::Boleta, 'B001'],
    ] as [$docType, $series]) {
        DocumentSeries::query()->create([
            'branch_id' => $this->branch->id,
            'document_type' => $docType,
            'series' => $series,
            'current_number' => 0,
            'padding_length' => 8,
            'is_default' => true,
            'is_active' => true,
        ]);
    }

    $category = ProductCategory::query()->create([
        'slug' => 'repuestos-motor',
        'name' => 'Repuestos Motor',
        'is_active' => true,
    ]);

    $this->product = Product::query()->create([
        'product_category_id' => $category->id,
        'sku' => 'REP-ACE-01',
        'name' => 'Aceite 20W50 Bajaj 1L',
        'origin' => ProductOrigin::Original,
        'sunat_unit_code' => SunatUnitCode::Ltr,
        'tax_affectation' => TaxAffectation::Taxed,
        'base_sale_price' => '40.0000',
        'preferential_sale_price' => '36.0000',
        'vip_sale_price' => '32.0000',
        'cost_price' => '20.0000',
        'minimum_stock' => '2.0000',
        'is_active' => true,
    ]);

    BranchStock::query()->create([
        'branch_id' => $this->branch->id,
        'product_id' => $this->product->id,
        'physical_stock' => '20.0000',
        'reserved_stock' => '0.0000',
        'average_cost' => '20.0000',
    ]);

    $this->client = Client::query()->create([
        'document_type' => DocumentType::Dni,
        'document_number' => '45678912',
        'full_name' => 'Juan Carlos Quispe',
        'phone_whatsapp' => '987654321',
        'is_active' => true,
    ]);

    $this->vehicle = Vehicle::query()->create([
        'current_owner_id' => $this->client->id,
        'plate' => 'A1B-999',
        'brand' => 'Bajaj',
        'model' => 'Torito RE 4T',
        'year' => 2024,
        'fuel_type' => FuelType::Gasoline,
        'current_odometer_km' => 12000,
        'is_active' => true,
    ]);

    $makeUser = function (string $name, string $email, UserRole $role, ?int $branchId): User {
        $u = User::query()->create([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make('Secret#2026!'),
            'branch_id' => $branchId,
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $u->syncRoles([$role->value]);

        return $u;
    };

    $this->admin = $makeUser('Admin General', 'admin@stage2.test', UserRole::GeneralAdmin, null);
    $this->mechanic = $makeUser('Mecanico Uno', 'mecanico@stage2.test', UserRole::Mechanic, $this->branch->id);
    $this->seller = $makeUser('Vendedor Uno', 'vendedor@stage2.test', UserRole::Seller, $this->branch->id);
    $this->cashier = $makeUser('Cajero Uno', 'cajero@stage2.test', UserRole::Cashier, $this->branch->id);
});

it('executes full Stage 2 flow: Reception -> Venta (free parts, locked VIP tier, zero IGV, pending only) -> Caja collection -> Operational Audit', function (): void {
    // 1. Mechanic registers vehicle reception -> automatically queued for Venta
    $this->actingAs($this->mechanic)
        ->post(route('service-orders.store'), [
            'client_id' => $this->client->id,
            'vehicle_id' => $this->vehicle->id,
            'service_type' => ServiceOrderServiceType::Preventive->value,
            'payer_type' => ServiceOrderPayerType::Client->value,
            'mileage' => 12200,
            'fuel_level' => FuelLevel::Half->value,
            'reported_issue' => 'Cambio de aceite y revisión general.',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $order = ServiceOrder::query()->withoutBranchScope()->latest('id')->firstOrFail();
    expect($order->sent_to_sales_at)->not->toBeNull();

    // 2. Seller opens Venta (/pos) and sees the pending reception + 3 locked prices
    $this->actingAs($this->seller)
        ->get(route('pos.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('pos/index')
            ->has('pendingReceptions', 1)
            ->where('pendingReceptions.0.id', $order->id)
            ->where('pendingReceptions.0.vehicle_plate', 'A1B-999')
            ->where('initialProducts.0.base_sale_price', '40.0000')
            ->where('initialProducts.0.preferential_sale_price', '36.0000')
            ->where('initialProducts.0.vip_sale_price', '32.0000'),
        );

    // 3. Venta strictly rejects any attempt to collect payment inside Venta (even for Admin!)
    $this->actingAs($this->admin)
        ->post(route('pos.sales.store'), [
            'document_type' => DocumentSeriesType::InternalSaleNote->value,
            'client_id' => $this->client->id,
            'price_tier' => PriceTier::Normal->value,
            'payment_condition' => PaymentCondition::Cash->value,
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 1],
            ],
            'payments' => [
                ['payment_method' => PaymentMethod::Cash->value, 'amount' => '40.00'],
            ],
        ])
        ->assertForbidden();

    // 4. Seller issues pending boleta with VIP price tier (tampered client price ignored, zero IGV)
    $this->actingAs($this->seller)
        ->post(route('pos.sales.store'), [
            'service_order_id' => $order->id,
            'document_type' => DocumentSeriesType::InternalSaleNote->value,
            'client_id' => $this->client->id,
            'price_tier' => PriceTier::Vip->value,
            'payment_condition' => PaymentCondition::Cash->value,
            'items' => [
                [
                    'product_id' => $this->product->id,
                    'quantity' => 2,
                    'unit_price' => '1.00', // tampered client price MUST be ignored
                ],
            ],
            'payments' => [],
        ])
        ->assertRedirect(route('pos.index'))
        ->assertSessionHasNoErrors();

    $invoice = Invoice::query()->withoutBranchScope()->latest('id')->firstOrFail();
    expect($invoice->service_order_id)->toBe($order->id)
        ->and($invoice->price_tier)->toBe(PriceTier::Vip)
        ->and($invoice->total)->toBe('64.00') // 2 x S/ 32.00 VIP from DB
        ->and($invoice->tax_amount)->toBe('0.00')
        ->and($invoice->tax_rate_percent)->toBe('0.0000')
        ->and($invoice->payment_status)->toBe(InvoicePaymentStatus::Unpaid);

    // Reception is automatically cleared from Venta pending queue
    $this->actingAs($this->seller)
        ->get(route('pos.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('pendingReceptions', 0));

    // 5. Caja sees the pending boleta, opens cash register, and collects it exclusively in Caja
    $this->actingAs($this->cashier)
        ->get(route('cash-registers.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('cash/index')
            ->has('pendingInvoices', 1)
            ->where('pendingInvoices.0.id', $invoice->id)
            ->where('pendingInvoices.0.price_tier', 'vip')
            ->where('pendingInvoices.0.balance_due', '64.00'),
        );

    $this->actingAs($this->cashier)
        ->post(route('cash-registers.open'), ['opening_amount' => '100.00'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $this->actingAs($this->cashier)
        ->post(route('cash-registers.invoices.collect', $invoice), [
            'payment_method' => PaymentMethod::Cash->value,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $summary = app(InvoiceBalanceService::class)->summarizeInvoice($invoice->fresh());
    expect($summary['payment_status'])->toBe(InvoicePaymentStatus::Paid)
        ->and($summary['balance_due'])->toBe('0.00');

    // Boleta disappears from Caja pending inbox
    $this->actingAs($this->cashier)
        ->get(route('cash-registers.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('pendingInvoices', 0));

    // 6. Operational Audit recorded BOTH Venta generation and Caja collection with exact users
    $auditDescriptions = OperationalAuditLog::query()
        ->orderBy('id')
        ->pluck('description')
        ->all();

    expect($auditDescriptions)->toBe([
        "Generó Boleta #{$invoice->full_number}",
        "Cobró Boleta #{$invoice->full_number}",
    ]);

    $this->actingAs($this->admin)
        ->get(route('settings.audit-log.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/audit-log')
            ->has('operationalLogs.data', 2)
            ->where('operationalLogs.data.0.user_name', 'Cajero Uno')
            ->where('operationalLogs.data.0.description', "Cobró Boleta #{$invoice->full_number}")
            ->where('operationalLogs.data.1.user_name', 'Vendedor Uno')
            ->where('operationalLogs.data.1.description', "Generó Boleta #{$invoice->full_number}"),
        );
});
