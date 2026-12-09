<?php

declare(strict_types=1);

use App\Enums\BranchContextMode;
use App\Enums\FuelLevel;
use App\Enums\ServiceOrderPayerType;
use App\Enums\ServiceOrderServiceType;
use App\Enums\ServiceOrderStatus;
use App\Enums\UserRole;
use App\Http\Middleware\ResolveBranchContext;
use App\Models\Branch;
use App\Models\Client;
use App\Models\Employee;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderInspectionPhoto;
use App\Models\User;
use App\Models\Vehicle;
use Database\Seeders\BranchSeeder;
use Database\Seeders\CatalogAndSeriesSeeder;
use Database\Seeders\CompanySettingSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\WorkshopDemoSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    Storage::fake('local');
    Storage::fake('public');

    $this->seed(CompanySettingSeeder::class);
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BranchSeeder::class);
    $this->seed(WorkshopDemoSeeder::class);
    $this->seed(CatalogAndSeriesSeeder::class);
});

function makeValidPngUpload(string $filename = 'bajaj.png', int $width = 240, int $height = 180): UploadedFile
{
    $image = imagecreatetruecolor($width, $height);
    $blue = imagecolorallocate($image, 29, 78, 216);
    imagefilledrectangle($image, 0, 0, $width, $height, $blue);
    ob_start();
    imagepng($image);
    $pngBytes = (string) ob_get_clean();
    imagedestroy($image);

    return UploadedFile::fake()->createWithContent($filename, $pngBytes);
}

test('CA-06-02: backend rejects spoofed MIME files, enforces max 4 photos and 300 KB cap, re-encodes valid photos onto private disk, and returns 403 to Branch B', function (): void {
    $branchA = Branch::query()->where('code', 'SUC-01')->firstOrFail();
    $branchB = Branch::query()->where('code', 'SUC-02')->firstOrFail();
    $vehicle = Vehicle::query()->where('plate', 'B1-4821')->firstOrFail();
    $client = Client::query()->findOrFail($vehicle->current_owner_id);
    $mechanicA = Employee::query()->withoutBranchScope()->where('branch_id', $branchA->id)->firstOrFail();

    $operatorA = User::factory()->create(['branch_id' => $branchA->id, 'must_change_password' => false]);
    $operatorA->assignRole(UserRole::Mechanic->value);

    $managerB = User::factory()->create(['branch_id' => $branchB->id, 'must_change_password' => false]);
    $managerB->assignRole(UserRole::BranchManager->value);

    // 1. Spoofed MIME upload (PHP script masquerading as JPEG) MUST be rejected with 422
    $spoofedPhpAsJpg = UploadedFile::fake()->createWithContent(
        'evil-shell.jpg',
        '<?php echo "malicious"; ?>',
    );

    $this->actingAs($operatorA)
        ->postJson('/service-orders', [
            'client_id' => $client->id,
            'vehicle_id' => $vehicle->id,
            'lead_employee_id' => $mechanicA->id,
            'service_type' => ServiceOrderServiceType::Corrective->value,
            'payer_type' => ServiceOrderPayerType::Client->value,
            'mileage' => 18900,
            'fuel_level' => FuelLevel::Half->value,
            'reported_issue' => 'Intento de carga con MIME falsificado.',
            'photos' => [$spoofedPhpAsJpg],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('photos.0');

    expect(ServiceOrder::query()->withoutBranchScope()->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBeEmpty();

    // 2. Spoofed SVG disguised as PNG is also rejected
    $spoofedSvg = UploadedFile::fake()->createWithContent(
        'xss.png',
        '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>',
    );

    $this->actingAs($operatorA)
        ->postJson('/service-orders', [
            'client_id' => $client->id,
            'vehicle_id' => $vehicle->id,
            'service_type' => ServiceOrderServiceType::Corrective->value,
            'payer_type' => ServiceOrderPayerType::Client->value,
            'mileage' => 18900,
            'fuel_level' => FuelLevel::Half->value,
            'reported_issue' => 'Intento de SVG disfrazado.',
            'photos' => [$spoofedSvg],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('photos.0');

    // 3. Valid PNG upload is accepted, re-encoded to fresh JPEG bytes on PRIVATE local disk (never public)
    $validPng = makeValidPngUpload('front-view.png', 400, 300);

    $this->actingAs($operatorA)
        ->post('/service-orders', [
            'client_id' => $client->id,
            'vehicle_id' => $vehicle->id,
            'lead_employee_id' => $mechanicA->id,
            'service_type' => ServiceOrderServiceType::Corrective->value,
            'payer_type' => ServiceOrderPayerType::Client->value,
            'mileage' => 18950,
            'fuel_level' => FuelLevel::ThreeQuarters->value,
            'reported_issue' => 'Golpe en guardafango delantero y revisión de luces.',
            'photos' => [$validPng],
            'photo_captions' => ['Vista frontal ingreso'],
        ])
        ->assertRedirect();

    $orderA = ServiceOrder::query()->withoutBranchScope()->firstOrFail();
    $photoA = ServiceOrderInspectionPhoto::query()->withoutBranchScope()->where('service_order_id', $orderA->id)->firstOrFail();

    expect($photoA->disk)->toBe('local')
        ->and($photoA->mime_type)->toBe('image/jpeg')
        ->and($photoA->branch_id)->toBe($branchA->id)
        ->and($photoA->caption)->toBe('Vista frontal ingreso')
        ->and(Storage::disk('local')->exists($photoA->path))->toBeTrue()
        ->and(Storage::disk('public')->allFiles())->toBeEmpty();

    // Verify re-encoded file begins with JPEG SOI magic bytes (0xFF 0xD8 0xFF), proving PNG -> fresh JPEG re-encoding
    $storedBytes = (string) Storage::disk('local')->get($photoA->path);
    expect(substr($storedBytes, 0, 3))->toBe("\xFF\xD8\xFF");

    // 4. Branch A operator CAN view order and private photo
    $this->actingAs($operatorA)
        ->get("/service-orders/{$orderA->id}")
        ->assertOk();

    $this->actingAs($operatorA)
        ->get("/service-orders/{$orderA->id}/photos/{$photoA->id}")
        ->assertOk()
        ->assertHeader('Content-Type', 'image/jpeg')
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    // 5. Branch B manager receives STRICT 403 Forbidden for Branch A order, PDF, private photo, and mutations (CA-06-02)
    $this->actingAs($managerB)
        ->get("/service-orders/{$orderA->id}")
        ->assertForbidden();

    $this->actingAs($managerB)
        ->get("/service-orders/{$orderA->id}/receipt-pdf")
        ->assertForbidden();

    $this->actingAs($managerB)
        ->get("/service-orders/{$orderA->id}/photos/{$photoA->id}")
        ->assertForbidden();

    $this->actingAs($managerB)
        ->post("/service-orders/{$orderA->id}/transition", [
            'to_status' => ServiceOrderStatus::InProgress->value,
            'lock_version' => $orderA->lock_version,
        ])
        ->assertForbidden();

    $this->actingAs($managerB)
        ->delete("/service-orders/{$orderA->id}/photos/{$photoA->id}", [
            'lock_version' => $orderA->lock_version,
        ])
        ->assertForbidden();

    // Branch B patio index shows 0 orders from Branch A
    $this->actingAs($managerB)
        ->get('/service-orders?status=all')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('service-orders/index')
            ->has('orders.data', 0)
        );

    // 6. Enforces max 4 photos per order (1 already exists, add 3 more, 5th rejected)
    for ($i = 2; $i <= 4; $i++) {
        $orderA->refresh();
        $this->actingAs($operatorA)
            ->post("/service-orders/{$orderA->id}/photos", [
                'lock_version' => $orderA->lock_version,
                'photo' => makeValidPngUpload("extra-{$i}.png"),
                'caption' => "Foto {$i}",
            ])
            ->assertRedirect("/service-orders/{$orderA->id}");
    }

    $orderA->refresh();
    $this->actingAs($operatorA)
        ->postJson("/service-orders/{$orderA->id}/photos", [
            'lock_version' => $orderA->lock_version,
            'photo' => makeValidPngUpload('fifth.png'),
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('photo');

    // 7. Rejects > 300 KB upload
    $oversized = UploadedFile::fake()->create('huge.jpg', 350, 'image/jpeg');
    $this->actingAs($operatorA)
        ->postJson("/service-orders/{$orderA->id}/photos", [
            'lock_version' => $orderA->lock_version,
            'photo' => $oversized,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('photo');
});

test('R-BR-02 & R-BR-04: cross-branch vehicle technical history exposes only technical fields without costs, and Global View blocks operational writes', function (): void {
    $branchA = Branch::query()->where('code', 'SUC-01')->firstOrFail();
    $branchB = Branch::query()->where('code', 'SUC-02')->firstOrFail();
    $vehicle = Vehicle::query()->where('plate', 'B1-4821')->firstOrFail();
    $client = Client::query()->findOrFail($vehicle->current_owner_id);
    $mechanicA = Employee::query()->withoutBranchScope()->where('branch_id', $branchA->id)->firstOrFail();

    $operatorA = User::factory()->create(['branch_id' => $branchA->id, 'must_change_password' => false]);
    $operatorA->assignRole(UserRole::Mechanic->value);

    $operatorB = User::factory()->create(['branch_id' => $branchB->id, 'must_change_password' => false]);
    $operatorB->assignRole(UserRole::Operator->value);

    $this->actingAs($operatorA)
        ->post('/service-orders', [
            'client_id' => $client->id,
            'vehicle_id' => $vehicle->id,
            'lead_employee_id' => $mechanicA->id,
            'service_type' => ServiceOrderServiceType::Preventive->value,
            'payer_type' => ServiceOrderPayerType::Client->value,
            'mileage' => 19400,
            'fuel_level' => FuelLevel::Full->value,
            'reported_issue' => 'Mantenimiento 20,000 km en sede principal.',
            'diagnosis_notes' => 'Cambio de aceite y limpieza de bujía.',
        ])
        ->assertRedirect();

    // Branch B operator views vehicle detail -> sees technical history from Branch A with ZERO cost/price fields and can_open_order=false
    $this->actingAs($operatorB)
        ->get("/vehicles/{$vehicle->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('vehicles/show')
            ->has('technicalHistory', 1)
            ->where('technicalHistory.0.branch_code', 'SUC-01')
            ->where('technicalHistory.0.mileage', 19400)
            ->where('technicalHistory.0.reported_issue', 'Mantenimiento 20,000 km en sede principal.')
            ->where('technicalHistory.0.mechanic_name', $mechanicA->full_name)
            ->where('technicalHistory.0.is_same_branch', false)
            ->where('technicalHistory.0.can_open_order', false)
            ->missing('technicalHistory.0.cost_price')
            ->missing('technicalHistory.0.total')
        );

    // Todo ("all") mode allows reading orders across branches, and vehicle reception remains Mechanic-only (403 for admin)
    $admin = User::factory()->create(['branch_id' => null, 'must_change_password' => false]);
    $admin->assignRole(UserRole::GeneralAdmin->value);

    $orderA = ServiceOrder::query()->withoutBranchScope()->firstOrFail();

    $this->actingAs($admin)
        ->withSession([
            ResolveBranchContext::SESSION_MODE_KEY => BranchContextMode::All->value,
            ResolveBranchContext::SESSION_BRANCH_ID_KEY => null,
        ])
        ->get("/service-orders/{$orderA->id}")
        ->assertOk();

    $this->actingAs($admin)
        ->withSession([
            ResolveBranchContext::SESSION_MODE_KEY => BranchContextMode::All->value,
            ResolveBranchContext::SESSION_BRANCH_ID_KEY => null,
        ])
        ->post('/service-orders', [
            'client_id' => $client->id,
            'vehicle_id' => $vehicle->id,
            'service_type' => ServiceOrderServiceType::Corrective->value,
            'payer_type' => ServiceOrderPayerType::Client->value,
            'mileage' => 19500,
            'fuel_level' => FuelLevel::Half->value,
            'reported_issue' => 'Bloqueado para no mecánicos',
        ])
        ->assertForbidden();

    // Accountant is strictly limited to sales/fiscal reports and cannot access service orders
    $accountantA = User::factory()->create(['branch_id' => $branchA->id, 'must_change_password' => false]);
    $accountantA->assignRole(UserRole::Accountant->value);

    $this->actingAs($accountantA)->get('/service-orders')->assertForbidden();
    $this->actingAs($accountantA)->get("/service-orders/{$orderA->id}")->assertForbidden();
    $this->actingAs($accountantA)->post('/service-orders', [])->assertForbidden();
    $this->actingAs($accountantA)->post("/service-orders/{$orderA->id}/transition", [
        'to_status' => ServiceOrderStatus::InProgress->value,
        'lock_version' => 1,
    ])->assertForbidden();
});
