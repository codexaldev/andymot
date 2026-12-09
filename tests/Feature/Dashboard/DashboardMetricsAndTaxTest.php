<?php

declare(strict_types=1);

use App\Enums\CurrencyCode;
use App\Enums\DocumentSeriesType;
use App\Enums\DocumentType;
use App\Enums\PaymentCondition;
use App\Enums\PurchaseDocumentType;
use App\Enums\SunatCreditNoteReason;
use App\Enums\SunatDebitNoteReason;
use App\Enums\TaxAffectation;
use App\Enums\TaxRegime;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\Client;
use App\Models\CompanySetting;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Services\ElectronicInvoicing\ElectronicNoteService;
use App\Services\ElectronicInvoicing\Providers\FakeElectronicInvoicingProvider;
use App\Services\InventoryService;
use App\Services\PurchaseService;
use App\Support\Branch\BranchContext;
use Database\Seeders\BranchSeeder;
use Database\Seeders\CatalogAndSeriesSeeder;
use Database\Seeders\CompanySettingSeeder;
use Database\Seeders\PaymentCatalogSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\TaxRateSeeder;
use Database\Seeders\WorkshopDemoSeeder;
use Inertia\Testing\AssertableInertia as Assert;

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

test('CA-10-01: referential IGV includes sales and purchases NC/ND, ignores non-eligible purchases, hides in NRUS, and never exposes profit to operator', function (): void {
    $branch = Branch::query()->where('code', 'SUC-01')->firstOrFail();
    $supplier = Supplier::query()->where('ruc', '20604512892')->firstOrFail();
    $product = Product::query()->where('sku', 'BAJ-EMB-TOR4T')->firstOrFail();

    $rucClient = Client::query()->create([
        'document_type' => DocumentType::Ruc,
        'document_number' => '20601234565',
        'full_name' => 'Flota Torito Express S.A.C.',
        'is_active' => true,
    ]);

    $admin = User::factory()->create(['branch_id' => null, 'must_change_password' => false]);
    $admin->assignRole(UserRole::GeneralAdmin->value);

    $operator = User::factory()->create(['branch_id' => $branch->id, 'must_change_password' => false]);
    $operator->assignRole(UserRole::Operator->value);

    // Seed stock
    app(BranchContext::class)->setBranch($branch);
    app(InventoryService::class)->directIn($branch->id, $product->id, '20.0000', '50.0000', $admin);

    // 1. Purchase Factura (eligible): subtotal 100.00 -> IGV +18.00
    app(PurchaseService::class)->create($admin, [
        'supplier_id' => $supplier->id,
        'document_type' => PurchaseDocumentType::Factura->value,
        'document_series' => 'F001',
        'document_number' => '00100001',
        'currency_code' => CurrencyCode::Pen->value,
        'exchange_rate' => '1.0000',
        'issued_at' => now()->toDateString(),
        'payment_condition' => PaymentCondition::Cash->value,
        'is_tax_credit_eligible' => true,
        'items' => [['product_id' => $product->id, 'quantity' => '2', 'unit_cost' => '50.00', 'tax_affectation' => TaxAffectation::Taxed->value]],
    ], $branch->id);

    // 2. Purchase Debit Note (eligible): subtotal 20.00 -> IGV +3.60
    app(PurchaseService::class)->create($admin, [
        'supplier_id' => $supplier->id,
        'document_type' => PurchaseDocumentType::DebitNote->value,
        'document_series' => 'FD01',
        'document_number' => '00100002',
        'currency_code' => CurrencyCode::Pen->value,
        'exchange_rate' => '1.0000',
        'issued_at' => now()->toDateString(),
        'payment_condition' => PaymentCondition::Cash->value,
        'is_tax_credit_eligible' => true,
        'items' => [['product_id' => $product->id, 'quantity' => '1', 'unit_cost' => '20.00', 'tax_affectation' => TaxAffectation::Taxed->value]],
    ], $branch->id);

    // 3. Purchase Credit Note (eligible): subtotal 10.00 -> IGV -1.80
    app(PurchaseService::class)->create($admin, [
        'supplier_id' => $supplier->id,
        'document_type' => PurchaseDocumentType::CreditNote->value,
        'document_series' => 'FC01',
        'document_number' => '00100003',
        'currency_code' => CurrencyCode::Pen->value,
        'exchange_rate' => '1.0000',
        'issued_at' => now()->toDateString(),
        'payment_condition' => PaymentCondition::Cash->value,
        'is_tax_credit_eligible' => true,
        'items' => [['product_id' => $product->id, 'quantity' => '1', 'unit_cost' => '10.00', 'tax_affectation' => TaxAffectation::Taxed->value]],
    ], $branch->id);

    // 4. Purchase NOT tax-credit-eligible (Boleta): MUST be ignored in IGV credit (0.00)
    app(PurchaseService::class)->create($admin, [
        'supplier_id' => $supplier->id,
        'document_type' => PurchaseDocumentType::Boleta->value,
        'document_series' => 'B001',
        'document_number' => '00100004',
        'currency_code' => CurrencyCode::Pen->value,
        'exchange_rate' => '1.0000',
        'issued_at' => now()->toDateString(),
        'payment_condition' => PaymentCondition::Cash->value,
        'is_tax_credit_eligible' => false,
        'items' => [['product_id' => $product->id, 'quantity' => '2', 'unit_cost' => '100.00', 'tax_affectation' => TaxAffectation::Taxed->value]],
    ], $branch->id);

    app(BranchContext::class)->reset();

    // 5. Sales Factura via POS: 4 x 85.00 = 340.00 gross (IGV = 51.86)
    $this->actingAs($operator)
        ->post('/pos/sales', [
            'document_type' => DocumentSeriesType::Factura->value,
            'client_id' => $rucClient->id,
            'payment_condition' => PaymentCondition::Credit->value,
            'items' => [['product_id' => $product->id, 'quantity' => '4', 'discount_percent' => '0']],
        ])
        ->assertRedirect('/pos');

    $factura = Invoice::query()->withoutBranchScope()->where('document_type', DocumentSeriesType::Factura->value)->firstOrFail();
    $facturaItem = $factura->items()->withoutBranchScope()->firstOrFail();

    // 6. Sales Credit Note for 1 unit (85.00 gross -> IGV -12.97)
    app(BranchContext::class)->setBranch($branch);
    $nc = app(ElectronicNoteService::class)->issueCreditNote($admin, $factura, [
        'reason_code' => SunatCreditNoteReason::PartialItemReturn->value,
        'reason_description' => 'Devolución parcial de 1 kit',
        'items' => [['invoice_item_id' => $facturaItem->id, 'quantity' => '1']],
    ], $branch->id);

    // 7. Sales Debit Note for 23.60 gross (IGV +3.60)
    $nd = app(ElectronicNoteService::class)->issueDebitNote($admin, $factura, [
        'reason_code' => SunatDebitNoteReason::ValueIncrease->value,
        'reason_description' => 'Ajuste por flete adicional',
        'amount' => '23.60',
    ], $branch->id);
    app(BranchContext::class)->reset();

    // Expected IGV:
    // Sales IGV = factura.tax_amount - nc.tax_amount + nd.tax_amount = 51.86 - 12.97 + 3.60 = 42.49
    // Purchases IGV credit = 18.00 + 3.60 - 1.80 = 19.80
    // Net estimated IGV = 42.49 - 19.80 = 22.69
    $this->actingAs($admin)
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->where('metrics.kpis.referential_igv.sales_igv', '42.49')
            ->where('metrics.kpis.referential_igv.purchases_igv_credit', '19.80')
            ->where('metrics.kpis.referential_igv.estimated_net_igv', '22.69')
            ->where('metrics.charts.parts_vs_labor.can_view_profit', true)
            ->whereNot('metrics.charts.parts_vs_labor.estimated_profit', null)
        );

    // Operator NEVER receives internal_cost_total or estimated_profit
    $this->actingAs($operator)
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->where('metrics.charts.parts_vs_labor.can_view_profit', false)
            ->where('metrics.charts.parts_vs_labor.internal_cost_total', null)
            ->where('metrics.charts.parts_vs_labor.estimated_profit', null)
        );

    // Switch company to NRUS -> referential_igv MUST be strictly null
    CompanySetting::query()->firstOrFail()->update(['tax_regime' => TaxRegime::Nrus]);

    $this->actingAs($admin)
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->where('metrics.kpis.referential_igv', null)
        );
});
