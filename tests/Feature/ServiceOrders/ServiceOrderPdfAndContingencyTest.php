<?php

declare(strict_types=1);

use App\Enums\DocumentType;
use App\Enums\FuelLevel;
use App\Enums\FuelType;
use App\Enums\InspectionItemStatus;
use App\Enums\ServiceOrderPayerType;
use App\Enums\ServiceOrderServiceType;
use App\Enums\ServiceOrderStatus;
use App\Enums\UserRole;
use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Client;
use App\Models\CompanySetting;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\CompanySettingsService;
use Database\Seeders\BranchSeeder;
use Database\Seeders\CatalogAndSeriesSeeder;
use Database\Seeders\CompanySettingSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\WorkshopDemoSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('local');
    Storage::fake('public');

    $this->seed(CompanySettingSeeder::class);
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BranchSeeder::class);
    $this->seed(WorkshopDemoSeeder::class);
    $this->seed(CatalogAndSeriesSeeder::class);
});

test('CA-06-03: 80 mm PDF uses dynamic company_settings and offline contingency order with manual_ticket_number and received_at != recorded_at is audited', function (): void {
    $branch = Branch::query()->where('code', 'SUC-01')->firstOrFail();
    $vehicle = Vehicle::query()->where('plate', 'B1-4821')->firstOrFail();
    $client = Client::query()->findOrFail($vehicle->current_owner_id);

    $operator = User::factory()->create(['branch_id' => $branch->id, 'must_change_password' => false]);
    $operator->assignRole(UserRole::Operator->value);

    // Dynamically update company_settings (including logo) to verify zero hardcoded Andy Motors strings (R-ARCH-02)
    $company = CompanySetting::query()->firstOrFail();
    $company->update([
        'business_name' => 'TALLER DEMO DINÁMICO S.A.C.',
        'trade_name' => 'MotoTaller Dinámico Perú',
        'ruc' => '20601234565',
        'receipt_footer' => 'Garantía dinámica 30 días según empresa configurada.',
    ]);

    $logoCanvas = imagecreatetruecolor(80, 40);
    $color = imagecolorallocate($logoCanvas, 15, 23, 42);
    imagefilledrectangle($logoCanvas, 0, 0, 80, 40, $color);
    ob_start();
    imagepng($logoCanvas);
    $logoPng = (string) ob_get_clean();
    imagedestroy($logoCanvas);

    app(CompanySettingsService::class)->updateLogo(
        $company,
        UploadedFile::fake()->createWithContent('logo.png', $logoPng),
    );

    $backdatedReceivedAt = now()->subHours(4)->format('Y-m-d\TH:i');

    // Contingency order without manual_ticket_number is rejected
    $this->actingAs($operator)
        ->postJson('/service-orders', [
            'client_id' => $client->id,
            'vehicle_id' => $vehicle->id,
            'service_type' => ServiceOrderServiceType::Corrective->value,
            'payer_type' => ServiceOrderPayerType::Client->value,
            'mileage' => 19200,
            'fuel_level' => FuelLevel::Quarter->value,
            'reported_issue' => 'Corte de internet al recibir unidad.',
            'is_contingency' => true,
            'received_at' => $backdatedReceivedAt,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('manual_ticket_number');

    // Valid contingency order with manual_ticket_number and received_at != recorded_at
    $this->actingAs($operator)
        ->post('/service-orders', [
            'initial_status' => ServiceOrderStatus::Received->value,
            'client_id' => $client->id,
            'vehicle_id' => $vehicle->id,
            'service_type' => ServiceOrderServiceType::Corrective->value,
            'payer_type' => ServiceOrderPayerType::Client->value,
            'mileage' => 19250,
            'fuel_level' => FuelLevel::Quarter->value,
            'gas_level' => FuelLevel::Empty->value,
            'reported_issue' => 'Ingreso durante corte de energía y caída de red.',
            'is_contingency' => true,
            'manual_ticket_number' => 'man-off-0099',
            'received_at' => $backdatedReceivedAt,
            'inspection' => [
                'spare_tire' => InspectionItemStatus::Missing->value,
                'canopy_roof' => InspectionItemStatus::Damaged->value,
                'exterior_condition_tags' => ['scratches', 'torn_canopy'],
                'exterior_notes' => 'Toldo rasgado lado izquierdo.',
            ],
        ])
        ->assertRedirect();

    $order = ServiceOrder::query()->withoutBranchScope()->latest('id')->firstOrFail();

    expect($order->is_contingency)->toBeTrue()
        ->and($order->manual_ticket_number)->toBe('MAN-OFF-0099')
        ->and($order->received_at->equalTo($order->recorded_at))->toBeFalse()
        ->and($order->received_at->lt($order->recorded_at))->toBeTrue();

    // Verify dedicated contingency audit log record in activity_log
    $contingencyAudit = ActivityLog::query()
        ->where('log_name', 'service_orders')
        ->where('event', 'service_order_contingency_recorded')
        ->where('subject_id', $order->id)
        ->first();

    expect($contingencyAudit)->not->toBeNull()
        ->and($contingencyAudit?->branch_id)->toBe($branch->id)
        ->and($contingencyAudit?->properties?->get('manual_ticket_number'))->toBe('MAN-OFF-0099')
        ->and($contingencyAudit?->properties?->get('received_at'))->not->toBe($contingencyAudit?->properties?->get('recorded_at'));

    // Verify Blade HTML includes dynamic company_settings, checklist, mileage, fuel/gas, contingency ticket, and signature
    $renderedHtml = view('pdf.service-order-ticket-80mm', [
        'company' => $company->fresh(),
        'logoDataUri' => 'data:image/png;base64,'.base64_encode($logoPng),
        'order' => $order->load(['branch', 'client', 'vehicle', 'leadEmployee', 'creator', 'inspection', 'photos']),
        'statusLabel' => 'Recibido',
        'serviceTypeLabel' => 'Reparación correctiva',
        'payerTypeLabel' => 'Cliente',
        'fuelLevelLabel' => '1/4',
        'gasLevelLabel' => 'Vacío / Reserva',
        'fuelTypeLabel' => 'Dual Gasolina / GLP',
        'receivedAtFormatted' => $order->received_at->format('d/m/Y H:i'),
        'recordedAtFormatted' => $order->recorded_at->format('d/m/Y H:i'),
        'estimatedDeliveryFormatted' => null,
        'checklistRows' => [
            ['label' => 'Llanta de repuesto', 'status' => 'FALTA', 'code' => 'missing'],
        ],
        'exteriorTags' => ['Rayones', 'Toldo rasgado'],
        'exteriorNotes' => 'Toldo rasgado lado izquierdo.',
        'valuablesNotes' => null,
        'photosCount' => 0,
    ])->render();

    expect($renderedHtml)
        ->toContain('MotoTaller Dinámico Perú')
        ->toContain('TALLER DEMO DINÁMICO S.A.C.')
        ->toContain('Garantía dinámica 30 días según empresa configurada.')
        ->toContain('MAN-OFF-0099')
        ->toContain('19,250 km')
        ->toContain('Firma del cliente / chofer')
        ->not->toContain('Andy Motors');

    // Verify HTTP PDF 80 mm endpoint returns real binary PDF generated by DomPDF
    $pdfResponse = $this->actingAs($operator)
        ->get("/service-orders/{$order->id}/receipt-pdf")
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    $pdfBinary = $pdfResponse->getContent();
    expect(is_string($pdfBinary))->toBeTrue()
        ->and(str_starts_with((string) $pdfBinary, '%PDF-'))->toBeTrue()
        ->and(strlen((string) $pdfBinary))->toBeGreaterThan(1000);
});

test('mobile reception quick lookup and inline quick-client/quick-vehicle endpoints work end-to-end and Phase 06 seeder is idempotent', function (): void {
    $branch = Branch::query()->where('code', 'SUC-01')->firstOrFail();
    $operator = User::factory()->create(['branch_id' => $branch->id, 'must_change_password' => false]);
    $operator->assignRole(UserRole::Operator->value);

    // Quick lookup by plate and VIN
    $this->actingAs($operator)
        ->getJson('/service-orders/lookup-vehicles?q=B1-4821')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.plate', 'B1-4821');

    $this->actingAs($operator)
        ->getJson('/service-orders/lookup-vehicles?q=MD2A45AZ9SWG00981')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.vin', 'MD2A45AZ9SWG00981');

    // Quick modal client creation
    $clientRes = $this->actingAs($operator)
        ->postJson('/service-orders/quick-client', [
            'document_type' => DocumentType::Dni->value,
            'document_number' => '49887766',
            'full_name' => 'Rosa Elena Torres Díaz',
            'phone_whatsapp' => '987123456',
            'whatsapp_operational_consent' => true,
        ])
        ->assertCreated()
        ->assertJsonPath('client.full_name', 'Rosa Elena Torres Díaz');

    $newClientId = (int) $clientRes->json('client.id');

    // Quick modal vehicle creation (without plate, identified by engine number)
    $this->actingAs($operator)
        ->postJson('/service-orders/quick-vehicle', [
            'plate' => '',
            'vin' => '',
            'engine_number' => 'AZZWQUICK991',
            'brand' => 'Bajaj',
            'model' => 'Torito RE 4T',
            'fuel_type' => FuelType::DualLpg->value,
            'current_odometer_km' => 850,
            'current_owner_id' => $newClientId,
        ])
        ->assertCreated()
        ->assertJsonPath('vehicle.engine_number', 'AZZWQUICK991')
        ->assertJsonPath('vehicle.current_owner_id', $newClientId);

    // Verify full DatabaseSeeder idempotency (Phase 06 demo orders)
    $this->seed(DatabaseSeeder::class);
    $countAfterFirst = ServiceOrder::query()->withoutBranchScope()->count();
    $this->seed(DatabaseSeeder::class);
    $countAfterSecond = ServiceOrder::query()->withoutBranchScope()->count();

    expect($countAfterFirst)->toBe(4)
        ->and($countAfterSecond)->toBe(4);
});
