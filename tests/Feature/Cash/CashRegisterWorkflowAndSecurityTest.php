<?php

declare(strict_types=1);

use App\Enums\CashMovementType;
use App\Enums\CashRegisterStatus;
use App\Enums\DocumentSeriesType;
use App\Enums\PaymentCondition;
use App\Enums\PaymentDirection;
use App\Enums\PaymentMethod;
use App\Enums\UserRole;
use App\Exceptions\CashRegisterException;
use App\Http\Middleware\ResolveBranchContext;
use App\Models\Branch;
use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\Client;
use App\Models\Product;
use App\Models\User;
use App\Models\YapeAccount;
use App\Services\Cash\CashRegisterService;
use App\Services\InventoryService;
use App\Services\Pos\PosService;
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
});

test('CA-08B-01: rejects cash payment without an open cash register (422) while allowing digital methods, then automatically posts cash movements when open', function (): void {
    $branchA = Branch::query()->where('code', 'SUC-01')->firstOrFail();
    $client = Client::query()->where('is_active', true)->firstOrFail();
    $product = Product::query()->where('sku', 'BAJ-ACE-20W50')->firstOrFail();
    $yape = YapeAccount::query()->where('is_active', true)->firstOrFail();

    $operatorA = User::factory()->create([
        'branch_id' => $branchA->id,
        'must_change_password' => false,
    ]);
    $operatorA->assignRole(UserRole::Operator->value);

    // Seed stock so we can issue a POS credit invoice without immediate payment
    app(BranchContext::class)->setBranch($branchA);
    app(InventoryService::class)->directIn($branchA->id, $product->id, '10.0000', '18.0000', $operatorA);
    $invoice = app(PosService::class)->createSaleOrQuote($operatorA, [
        'document_type' => DocumentSeriesType::InternalSaleNote->value,
        'client_id' => $client->id,
        'payment_condition' => PaymentCondition::Credit->value,
        'items' => [
            ['product_id' => $product->id, 'quantity' => '2', 'discount_percent' => '0'],
        ],
    ], $branchA->id);
    app(BranchContext::class)->reset();

    // 1. Attempt CASH payment without open register -> MUST be rejected with 422
    $this->actingAs($operatorA)
        ->postJson('/payments/customer', [
            'client_id' => $client->id,
            'payment_method' => PaymentMethod::Cash->value,
            'amount' => '20.00',
            'allocations' => [
                ['invoice_id' => $invoice->id, 'amount' => '20.00'],
            ],
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['payment_method']);

    // 2. Attempt POS immediate CASH sale without open register -> MUST also reject 422 & rollback stock
    $this->actingAs($operatorA)
        ->postJson('/pos/sales', [
            'document_type' => DocumentSeriesType::InternalSaleNote->value,
            'client_id' => $client->id,
            'payment_condition' => PaymentCondition::Cash->value,
            'items' => [
                ['product_id' => $product->id, 'quantity' => '1', 'discount_percent' => '0'],
            ],
            'payments' => [
                ['payment_method' => PaymentMethod::Cash->value, 'amount' => '28.00'],
            ],
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['payment_method']);

    // 3. Digital payment (Yape) DOES succeed even with no cash register open
    $this->actingAs($operatorA)
        ->post('/payments/customer', [
            'client_id' => $client->id,
            'payment_method' => PaymentMethod::Yape->value,
            'yape_account_id' => $yape->id,
            'amount' => '10.00',
            'reference_number' => 'YAPE-001',
            'allocations' => [
                ['invoice_id' => $invoice->id, 'amount' => '10.00'],
            ],
        ])
        ->assertRedirect();

    expect(CashMovement::query()->withoutBranchScope()->count())->toBe(0);

    // 4. Open cash register with S/ 150.00
    $this->actingAs($operatorA)
        ->post('/cash-registers/open', [
            'opening_amount' => '150.00',
            'opening_notes' => 'Fondo fijo mañana',
        ])
        ->assertRedirect();

    $register = CashRegister::query()->withoutBranchScope()->where('branch_id', $branchA->id)->firstOrFail();
    expect($register->status)->toBe(CashRegisterStatus::Open)
        ->and($register->opening_amount)->toBe('150.00');

    // Double open in same branch rejected (422)
    $this->actingAs($operatorA)
        ->postJson('/cash-registers/open', ['opening_amount' => '50.00'])
        ->assertStatus(422);

    // 5. Cash payment now succeeds and automatically creates a linked CashMovement
    $this->actingAs($operatorA)
        ->post('/payments/customer', [
            'client_id' => $client->id,
            'payment_method' => PaymentMethod::Cash->value,
            'amount' => '25.00',
            'allocations' => [
                ['invoice_id' => $invoice->id, 'amount' => '25.00'],
            ],
        ])
        ->assertRedirect();

    $cashMovement = CashMovement::query()->withoutBranchScope()->where('cash_register_id', $register->id)->firstOrFail();
    expect($cashMovement->movement_type)->toBe(CashMovementType::CustomerCashIn)
        ->and($cashMovement->direction)->toBe(PaymentDirection::In)
        ->and($cashMovement->amount)->toBe('25.00')
        ->and($cashMovement->payment_id)->not->toBeNull();

    // Verify immutability of CashMovement
    expect(fn () => $cashMovement->update(['amount' => '999.00']))
        ->toThrow(CashRegisterException::class);
    expect(fn () => $cashMovement->delete())
        ->toThrow(CashRegisterException::class);
});

test('CA-08B-01: supports manual in/out with document, audits closing discrepancy, blocks movements on closed register (422), and enforces branch isolation (403) + global read-only', function (): void {
    $branchA = Branch::query()->where('code', 'SUC-01')->firstOrFail();
    $branchB = Branch::query()->where('code', 'SUC-02')->firstOrFail();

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

    $admin = User::factory()->create([
        'branch_id' => null,
        'must_change_password' => false,
    ]);
    $admin->assignRole(UserRole::GeneralAdmin->value);

    $accountant = User::factory()->create([
        'branch_id' => $branchA->id,
        'must_change_password' => false,
    ]);
    $accountant->assignRole(UserRole::Accountant->value);

    // Open register in Branch A with S/ 200.00
    app(BranchContext::class)->setBranch($branchA);
    $registerA = app(CashRegisterService::class)->openRegister($managerA, '200.00', 'Apertura sede A', $branchA->id);
    app(BranchContext::class)->reset();

    // Branch B manager cannot post movement or close Branch A's register (403)
    $this->actingAs($managerB)
        ->postJson("/cash-registers/{$registerA->id}/movements", [
            'direction' => 'out',
            'amount' => '10.00',
            'concept' => 'Intento cruzado',
            'reference_document' => 'REC-99',
        ])
        ->assertForbidden();

    $this->actingAs($managerB)
        ->postJson("/cash-registers/{$registerA->id}/close", [
            'counted_closing_amount' => '200.00',
        ])
        ->assertForbidden();

    // Accountant can view Cash Registers page (read-only) but cannot open or record movements (403)
    $this->actingAs($accountant)
        ->get('/cash-registers')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('cash/index'));

    $this->actingAs($accountant)
        ->postJson("/cash-registers/{$registerA->id}/movements", [
            'direction' => 'in',
            'amount' => '10.00',
            'concept' => 'Intento contador',
            'reference_document' => 'REC-01',
        ])
        ->assertForbidden();

    // Global Operational View blocks writes (403)
    $this->actingAs($admin)
        ->withSession([ResolveBranchContext::SESSION_MODE_KEY => 'global_operational'])
        ->postJson('/cash-registers/open', ['opening_amount' => '100.00'])
        ->assertForbidden();

    // Record manual IN (+50.00) and manual OUT (-30.00) in Branch A -> expected balance = 220.00
    $this->actingAs($managerA)
        ->post("/cash-registers/{$registerA->id}/movements", [
            'direction' => 'in',
            'amount' => '50.00',
            'concept' => 'Reposición de sencillo desde oficina',
            'reference_document' => 'VALE-001',
        ])
        ->assertRedirect();

    $this->actingAs($managerA)
        ->post("/cash-registers/{$registerA->id}/movements", [
            'direction' => 'out',
            'amount' => '30.00',
            'concept' => 'Compra de gasolina para pruebas de motor',
            'reference_document' => 'BV-001-442',
        ])
        ->assertRedirect();

    // Outflow exceeding balance (220.00) is rejected (422)
    $this->actingAs($managerA)
        ->postJson("/cash-registers/{$registerA->id}/movements", [
            'direction' => 'out',
            'amount' => '500.00',
            'concept' => 'Retiro excesivo imposible',
            'reference_document' => 'VALE-999',
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['amount']);

    // Close with discrepancy (counted 215.00 vs expected 220.00 -> -5.00) WITHOUT notes -> rejected 422
    $this->actingAs($managerA)
        ->postJson("/cash-registers/{$registerA->id}/close", [
            'counted_closing_amount' => '215.00',
            'closing_notes' => '',
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['closing_notes']);

    // Close with discrepancy WITH mandatory note -> succeeds and writes dedicated audit event
    $this->actingAs($managerA)
        ->post("/cash-registers/{$registerA->id}/close", [
            'counted_closing_amount' => '215.00',
            'closing_notes' => 'Faltante de S/ 5.00 en monedas verificado al cierre del turno.',
        ])
        ->assertRedirect();

    $registerA->refresh();
    expect($registerA->status)->toBe(CashRegisterStatus::Closed)
        ->and($registerA->expected_closing_amount)->toBe('220.00')
        ->and($registerA->counted_closing_amount)->toBe('215.00')
        ->and($registerA->discrepancy_amount)->toBe('-5.00');

    $audit = Activity::query()
        ->where('log_name', 'cash_registers')
        ->where('event', 'cash_register_closed_with_discrepancy')
        ->where('subject_id', $registerA->id)
        ->first();

    expect($audit)->not->toBeNull()
        ->and($audit?->properties->get('discrepancy_amount'))->toBe('-5.00')
        ->and($audit?->properties->get('expected_closing_amount'))->toBe('220.00')
        ->and($audit?->properties->get('counted_closing_amount'))->toBe('215.00');

    // Movement on ALREADY CLOSED register -> MUST be rejected (422)
    $this->actingAs($managerA)
        ->postJson("/cash-registers/{$registerA->id}/movements", [
            'direction' => 'in',
            'amount' => '15.00',
            'concept' => 'Intento tardío tras cierre',
            'reference_document' => 'VALE-002',
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['cash_register']);

    // Second close attempt on closed register -> MUST be rejected (422)
    $this->actingAs($managerA)
        ->postJson("/cash-registers/{$registerA->id}/close", [
            'counted_closing_amount' => '215.00',
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['cash_register']);
});
