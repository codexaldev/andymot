<?php

declare(strict_types=1);

use App\Enums\DocumentSeriesType;
use App\Enums\TaxRegime;
use App\Enums\UserRole;
use App\Exceptions\DocumentNumberException;
use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\CompanySetting;
use App\Models\DocumentSeries;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Service;
use App\Models\Supplier;
use App\Models\User;
use App\Services\DocumentNumberGenerator;
use Database\Seeders\BranchSeeder;
use Database\Seeders\CatalogAndSeriesSeeder;
use Database\Seeders\CompanySettingSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(CompanySettingSeeder::class);
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BranchSeeder::class);
    $this->seed(CatalogAndSeriesSeeder::class);
});

test('CA-04-02: DocumentNumberGenerator generates monotonic audited correlatives and blocks Factura-class documents under NRUS', function (): void {
    $branch = Branch::query()->where('code', 'SUC-01')->firstOrFail();
    $admin = User::factory()->create([
        'branch_id' => null,
        'must_change_password' => false,
    ]);
    $admin->assignRole(UserRole::GeneralAdmin->value);

    $generator = app(DocumentNumberGenerator::class);

    // Under RMT (default): Factura and Boleta work monotonically and audit each assignment
    $f1 = $generator->next($branch->id, DocumentSeriesType::Factura, actor: $admin, context: ['test' => 'rmt_f1']);
    $f2 = $generator->next($branch->id, DocumentSeriesType::Factura, actor: $admin, context: ['test' => 'rmt_f2']);
    $nv1 = $generator->next($branch->id, DocumentSeriesType::InternalSaleNote, actor: $admin);

    expect($f1->formattedNumber)->toBe('F001-00000001')
        ->and($f2->formattedNumber)->toBe('F001-00000002')
        ->and($nv1->formattedNumber)->toBe('NV01-00000001');

    expect(ActivityLog::query()
        ->where('log_name', 'document_series')
        ->where('event', 'correlative_assigned')
        ->count())->toBe(3);

    // Switch company tax regime to NRUS -> Factura, CreditNoteFactura, DebitNoteFactura MUST be blocked
    CompanySetting::query()->firstOrFail()->update([
        'tax_regime' => TaxRegime::Nrus,
    ]);

    expect(static fn () => $generator->next($branch->id, DocumentSeriesType::Factura, actor: $admin))
        ->toThrow(DocumentNumberException::class);

    expect(static fn () => $generator->next($branch->id, DocumentSeriesType::CreditNoteFactura, actor: $admin))
        ->toThrow(DocumentNumberException::class);

    expect(static fn () => $generator->next($branch->id, DocumentSeriesType::DebitNoteFactura, actor: $admin))
        ->toThrow(DocumentNumberException::class);

    // Blocked NRUS attempts persist in audit log (written outside rolled-back transaction)
    expect(ActivityLog::query()
        ->where('log_name', 'document_series')
        ->where('event', 'document_number_blocked_nrus')
        ->count())->toBe(3);

    // Correlative on F001 did NOT advance during blocked attempts
    $facturaSeries = DocumentSeries::query()->withoutBranchScope()->where('series', 'F001')->firstOrFail();
    expect($facturaSeries->current_number)->toBe(2);

    // Boleta and internal notes STILL work under NRUS
    $b1 = $generator->next($branch->id, DocumentSeriesType::Boleta, actor: $admin);
    $os1 = $generator->next($branch->id, DocumentSeriesType::ServiceOrder, actor: $admin);

    expect($b1->formattedNumber)->toBe('B001-00000001')
        ->and($os1->formattedNumber)->toBe('OS01-00000001');
});

test('R-TAX-03 & R-BR-01: document series enforce disjoint internal vs SUNAT prefixes, branch isolation, and prevent rewinding issued correlatives', function (): void {
    $branchA = Branch::query()->where('code', 'SUC-01')->firstOrFail();
    $branchB = Branch::query()->where('code', 'SUC-02')->firstOrFail();

    $managerA = User::factory()->create([
        'branch_id' => $branchA->id,
        'must_change_password' => false,
    ]);
    $managerA->assignRole(UserRole::BranchManager->value);

    // Manager A sees only SUC-01 series (9 types)
    $this->actingAs($managerA)
        ->get('/settings/document-series')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/document-series')
            ->has('seriesList', 9)
        );

    // Reject mixing internal prefix on SUNAT boleta
    $this->actingAs($managerA)
        ->post('/settings/document-series', [
            'document_type' => DocumentSeriesType::Boleta->value,
            'series' => 'NV99',
        ])
        ->assertSessionHasErrors('series');

    // Reject mixing SUNAT prefix on internal_sale_note
    $this->actingAs($managerA)
        ->post('/settings/document-series', [
            'document_type' => DocumentSeriesType::InternalSaleNote->value,
            'series' => 'B099',
        ])
        ->assertSessionHasErrors('series');

    // Reject FC prefix on Factura (disjoint from CreditNoteFactura)
    $this->actingAs($managerA)
        ->post('/settings/document-series', [
            'document_type' => DocumentSeriesType::Factura->value,
            'series' => 'FC99',
        ])
        ->assertSessionHasErrors('series');

    // Reject duplicate series already owned by Branch B (F002)
    $this->actingAs($managerA)
        ->post('/settings/document-series', [
            'document_type' => DocumentSeriesType::Factura->value,
            'series' => 'F002',
        ])
        ->assertSessionHasErrors('series');

    // Cross-branch update returns 404 via BranchScope
    $branchBSeries = DocumentSeries::query()->withoutBranchScope()->where('branch_id', $branchB->id)->firstOrFail();
    $this->actingAs($managerA)
        ->put("/settings/document-series/{$branchBSeries->id}", [
            'document_type' => $branchBSeries->document_type->value,
            'series' => $branchBSeries->series,
            'current_number' => 0,
            'padding_length' => 8,
        ])
        ->assertNotFound();

    // Advance B001 to 1, then verify rewinding or renaming is rejected
    app(DocumentNumberGenerator::class)->next($branchA->id, DocumentSeriesType::Boleta, actor: $managerA);
    $boletaA = DocumentSeries::query()->withoutBranchScope()->where('series', 'B001')->firstOrFail();

    $this->actingAs($managerA)
        ->put("/settings/document-series/{$boletaA->id}", [
            'document_type' => DocumentSeriesType::Boleta->value,
            'series' => 'B001',
            'current_number' => 0,
            'padding_length' => 8,
        ])
        ->assertSessionHasErrors('current_number');

    $this->actingAs($managerA)
        ->put("/settings/document-series/{$boletaA->id}", [
            'document_type' => DocumentSeriesType::Boleta->value,
            'series' => 'B099',
            'current_number' => 1,
            'padding_length' => 8,
        ])
        ->assertSessionHasErrors('series');
});

test('Phase 04 seeders are idempotent and populate catalog, suppliers, overrides, and 9 series per branch', function (): void {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    expect(ProductCategory::query()->count())->toBe(5)
        ->and(Product::query()->count())->toBe(6)
        ->and(Service::query()->count())->toBe(5)
        ->and(Supplier::query()->count())->toBe(2)
        ->and(DocumentSeries::query()->withoutBranchScope()->count())->toBe(18);
});
