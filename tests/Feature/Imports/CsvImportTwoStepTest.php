<?php

declare(strict_types=1);

use App\Enums\StockMovementType;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Client;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\InventoryReconciliationService;
use Database\Seeders\BranchSeeder;
use Database\Seeders\CatalogAndSeriesSeeder;
use Database\Seeders\CompanySettingSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\TaxRateSeeder;
use Database\Seeders\WorkshopDemoSeeder;
use Illuminate\Http\UploadedFile;

beforeEach(function (): void {
    $this->seed(CompanySettingSeeder::class);
    $this->seed(TaxRateSeeder::class);
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BranchSeeder::class);
    $this->seed(WorkshopDemoSeeder::class);
    $this->seed(CatalogAndSeriesSeeder::class);
});

test('CA-08B-02: blocks operator from CSV importer (R-RBAC-03) and rejects batches with row errors atomically without partial imports', function (): void {
    $branchA = Branch::query()->where('code', 'SUC-01')->firstOrFail();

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

    // Operator cannot access CSV importer (costs/opening balances restricted)
    $this->actingAs($operator)->get('/imports')->assertForbidden();

    // Template download works for manager
    $this->actingAs($manager)
        ->get('/imports/templates/products')
        ->assertOk()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

    $initialProductCount = Product::query()->count();
    $initialMovementCount = StockMovement::query()->withoutBranchScope()->count();

    // Row 2 is valid, Row 3 has invalid fractional stock for non-fractional item & negative price
    $invalidCsv = implode("\n", [
        'sku,barcode,bajaj_oem_code,name,category_name,description,origin,compatible_models,sunat_unit_code,is_fractional,tax_affectation,base_sale_price,cost_price,minimum_stock,initial_stock,initial_unit_cost,bin_location,is_active',
        'CSV-GOOD-001,7759990001001,OEM-100,Bujia Importada Valida,Encendido,Prueba,original,Torito RE 4T,NIU,0,taxed,15.00,9.50,5,10,9.50,B-01,1',
        'CSV-BAD-002,7759990001002,OEM-101,Repuesto Con Error,Encendido,Prueba,original,Torito RE 4T,NIU,0,taxed,-5.00,8.00,2,3.5,8.00,B-02,1',
    ]);

    $file = UploadedFile::fake()->createWithContent('productos-con-error.csv', $invalidCsv);

    // Step 1: Preview returns per-row errors and can_commit = false
    $previewResponse = $this->actingAs($manager)
        ->postJson('/imports/preview', [
            'entity' => 'products',
            'file' => $file,
        ])
        ->assertOk();

    $previewData = $previewResponse->json();
    expect($previewData['summary']['total_rows'])->toBe(2)
        ->and($previewData['summary']['valid_rows'])->toBe(1)
        ->and($previewData['summary']['error_rows'])->toBe(1)
        ->and($previewData['summary']['can_commit'])->toBeFalse()
        ->and($previewData['rows'][1]['errors'])->not->toBeEmpty();

    // Step 2: Confirming a batch that has errors MUST be rejected (422) with ZERO rows imported
    $this->actingAs($manager)
        ->postJson('/imports/confirm', [
            'batch_token' => $previewData['batch_token'],
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['batch_token']);

    expect(Product::query()->count())->toBe($initialProductCount)
        ->and(Product::query()->where('sku', 'CSV-GOOD-001')->exists())->toBeFalse()
        ->and(StockMovement::query()->withoutBranchScope()->count())->toBe($initialMovementCount);
});

test('CA-08B-02: commits valid clients, vehicles with owners, and products creating consistent opening_balance Kardex movements reconciled cleanly', function (): void {
    $branchA = Branch::query()->where('code', 'SUC-01')->firstOrFail();

    $manager = User::factory()->create([
        'branch_id' => $branchA->id,
        'must_change_password' => false,
    ]);
    $manager->assignRole(UserRole::BranchManager->value);

    // 1. Import Clients (semicolon delimiter + UTF-8 BOM to test Excel Peru CSV compatibility)
    $clientsCsv = "\xEF\xBB\xBF".implode("\n", [
        'document_type;document_number;full_name;phone_whatsapp;address;email;notes;whatsapp_operational_consent;whatsapp_marketing_consent;is_active',
        'dni;71234567;Luis Alberto Mamani Quispe;984123456;Av. Universitaria 550;luis.mamani@ejemplo.pe;Importado;1;0;1',
        'dni;72345678;Rosa Elena Paredes Huaman;+51987654322;Jr. Los Olivos 210;;Flota 2 unidades;1;1;1',
    ]);

    $clientsPreview = $this->actingAs($manager)
        ->postJson('/imports/preview', [
            'entity' => 'clients',
            'file' => UploadedFile::fake()->createWithContent('clientes.csv', $clientsCsv),
        ])
        ->assertOk()
        ->json();

    expect($clientsPreview['summary']['can_commit'])->toBeTrue();

    $this->actingAs($manager)
        ->postJson('/imports/confirm', ['batch_token' => $clientsPreview['batch_token']])
        ->assertOk()
        ->assertJsonPath('imported_count', 2);

    $importedClient = Client::query()->where('document_number', '71234567')->firstOrFail();
    expect($importedClient->phone_whatsapp)->toBe('+51984123456');

    // 2. Import Vehicles linked to the newly imported client owner
    $vehiclesCsv = implode("\n", [
        'plate,vin,engine_number,municipal_code,brand,model,year,color,engine_displacement_cc,fuel_type,current_odometer_km,owner_document_type,owner_document_number,notes,is_active',
        'C9X-771,MD2A45AZ9RWM99001,AZZWPM99001,MUN-901,Bajaj,Torito RE 4T,2025,Rojo,205,dual_lpg,4500,dni,71234567,Importado CSV,1',
    ]);

    $vehiclesPreview = $this->actingAs($manager)
        ->postJson('/imports/preview', [
            'entity' => 'vehicles',
            'file' => UploadedFile::fake()->createWithContent('mototaxis.csv', $vehiclesCsv),
        ])
        ->assertOk()
        ->json();

    expect($vehiclesPreview['summary']['can_commit'])->toBeTrue();

    $this->actingAs($manager)
        ->postJson('/imports/confirm', ['batch_token' => $vehiclesPreview['batch_token']])
        ->assertOk()
        ->assertJsonPath('imported_count', 1);

    $vehicle = Vehicle::query()->where('plate', 'C9X-771')->firstOrFail();
    expect($vehicle->current_owner_id)->toBe($importedClient->id)
        ->and($vehicle->ownershipHistory()->count())->toBe(1);

    // 3. Import Products with initial_stock & initial_unit_cost -> opening_balance in Kardex
    $productsCsv = implode("\n", [
        'sku,barcode,bajaj_oem_code,name,category_name,description,origin,compatible_models,sunat_unit_code,is_fractional,tax_affectation,base_sale_price,cost_price,minimum_stock,initial_stock,initial_unit_cost,bin_location,is_active',
        'IMP-KIT-001,7758880000011,DD10001,Kit Arrastre Torito Importado,Transmision,Kit completo,original,Torito RE 4T|Maxima Z,NIU,0,taxed,95.00,62.50,4,12,60.25,EST-A1,1',
        'IMP-ACE-002,7758880000022,,Aceite Granel 20W50 Importado,Lubricantes,Granel,alternative,Torito RE 4T,LTR,1,taxed,28.00,19.00,5,15.5,18.75,EST-B2,1',
    ]);

    $productsPreview = $this->actingAs($manager)
        ->postJson('/imports/preview', [
            'entity' => 'products',
            'file' => UploadedFile::fake()->createWithContent('repuestos.csv', $productsCsv),
        ])
        ->assertOk()
        ->json();

    expect($productsPreview['summary']['can_commit'])->toBeTrue()
        ->and($productsPreview['summary']['opening_stock_rows'])->toBe(2);

    $this->actingAs($manager)
        ->postJson('/imports/confirm', ['batch_token' => $productsPreview['batch_token']])
        ->assertOk()
        ->assertJsonPath('imported_count', 2)
        ->assertJsonPath('opening_balance_movements', 2);

    $kit = Product::query()->where('sku', 'IMP-KIT-001')->firstOrFail();
    $oil = Product::query()->where('sku', 'IMP-ACE-002')->firstOrFail();

    $kitStock = BranchStock::query()->withoutBranchScope()
        ->where('branch_id', $branchA->id)
        ->where('product_id', $kit->id)
        ->firstOrFail();
    $oilStock = BranchStock::query()->withoutBranchScope()
        ->where('branch_id', $branchA->id)
        ->where('product_id', $oil->id)
        ->firstOrFail();

    expect($kitStock->physical_stock)->toBe('12.0000')
        ->and($kitStock->available_stock)->toBe('12.0000')
        ->and($kitStock->average_cost)->toBe('60.2500')
        ->and($kitStock->bin_location)->toBe('EST-A1')
        ->and($oilStock->physical_stock)->toBe('15.5000')
        ->and($oilStock->average_cost)->toBe('18.7500');

    $openingMovement = StockMovement::query()->withoutBranchScope()
        ->where('branch_id', $branchA->id)
        ->where('product_id', $kit->id)
        ->firstOrFail();

    expect($openingMovement->movement_type)->toBe(StockMovementType::OpeningBalance)
        ->and($openingMovement->quantity)->toBe('12.0000')
        ->and($openingMovement->unit_cost)->toBe('60.2500')
        ->and($openingMovement->stock_before)->toBe('0.0000')
        ->and($openingMovement->stock_after)->toBe('12.0000')
        ->and($openingMovement->avg_cost_after)->toBe('60.2500');

    // Full Kardex reconciliation must report 0 discrepancies
    $reconciliation = app(InventoryReconciliationService::class)->reconcile($branchA->id);
    expect($reconciliation['discrepancies'])->toBeEmpty();
});
