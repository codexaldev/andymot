<?php

declare(strict_types=1);

use App\Enums\DocumentSeriesType;
use App\Enums\FuelLevel;
use App\Enums\PaymentCondition;
use App\Enums\ReminderStatus;
use App\Enums\ReminderType;
use App\Enums\ServiceOrderPayerType;
use App\Enums\ServiceOrderServiceType;
use App\Enums\ServiceOrderStatus;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\Client;
use App\Models\Employee;
use App\Models\Invoice;
use App\Models\PdfShareLink;
use App\Models\Product;
use App\Models\ServiceReminder;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\Billing\PdfShareLinkService;
use App\Services\InventoryService;
use App\Services\Notifications\WhatsappLinkBuilder;
use App\Services\Workshop\ServiceOrderService;
use App\Support\Branch\BranchContext;
use Carbon\Carbon;
use Database\Seeders\BranchSeeder;
use Database\Seeders\CatalogAndSeriesSeeder;
use Database\Seeders\CompanySettingSeeder;
use Database\Seeders\PaymentCatalogSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\TaxRateSeeder;
use Database\Seeders\WorkshopDemoSeeder;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    $this->seed(CompanySettingSeeder::class);
    $this->seed(TaxRateSeeder::class);
    $this->seed(PaymentCatalogSeeder::class);
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BranchSeeder::class);
    $this->seed(WorkshopDemoSeeder::class);
    $this->seed(CatalogAndSeriesSeeder::class);
});

afterEach(function (): void {
    Carbon::setTestNow();
});

test('CA-10-04: temporary signed PDF link audits download, fails 403 on revoke/expiry, WhatsApp enforces consent, and new order marks reminder returned', function (): void {
    $branch = Branch::query()->where('code', 'SUC-01')->firstOrFail();
    $vehicle = Vehicle::query()->firstOrFail();
    $mechanic = Employee::query()->withoutBranchScope()->where('branch_id', $branch->id)->firstOrFail();
    $oil = Product::query()->where('sku', 'BAJ-ACE-20W50')->firstOrFail();
    $client = Client::query()->where('is_active', true)->firstOrFail();

    $manager = User::factory()->create(['branch_id' => $branch->id, 'must_change_password' => false]);
    $manager->assignRole(UserRole::BranchManager->value);

    // 1. WhatsApp consent enforcement
    $client->update([
        'phone_whatsapp' => '+51 987 654 321',
        'whatsapp_operational_consent' => true,
        'whatsapp_marketing_consent' => false,
    ]);

    $waOperational = app(WhatsappLinkBuilder::class)->buildForClient($client, 'order_ready', ['{orden}' => 'OS01-1', '{placa}' => 'ABC-123', '{total}' => 'S/ 50.00'], false);
    $waMarketing = app(WhatsappLinkBuilder::class)->buildForClient($client, 'maintenance_reminder', ['{placa}' => 'ABC-123'], true);

    expect($waOperational['allowed'])->toBeTrue()
        ->and($waOperational['url'])->toStartWith('https://wa.me/51987654321?text=')
        ->and($waMarketing['allowed'])->toBeFalse()
        ->and($waMarketing['url'])->toBeNull();

    // 2. Create POS invoice and temporary signed PDF link
    app(InventoryService::class)->directIn($branch->id, $oil->id, '5.0000', '18.0000', $manager);

    $this->actingAs($manager)
        ->post('/pos/sales', [
            'document_type' => DocumentSeriesType::InternalSaleNote->value,
            'client_id' => $client->id,
            'payment_condition' => PaymentCondition::Credit->value,
            'items' => [['product_id' => $oil->id, 'quantity' => '1', 'discount_percent' => '0']],
        ])
        ->assertRedirect('/pos');

    $invoice = Invoice::query()->withoutBranchScope()->firstOrFail();

    $createRes = $this->actingAs($manager)
        ->postJson('/pdf-links', [
            'target_type' => 'invoice',
            'target_id' => $invoice->id,
            'format' => 'a4',
            'ttl_minutes' => 30,
        ])
        ->assertCreated();

    $signedUrl = (string) $createRes->json('signed_url');
    $linkId = (int) $createRes->json('id');

    // Public download succeeds without auth, increments download_count, and writes audit log
    $this->get($signedUrl)
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');

    $link = PdfShareLink::query()->withoutBranchScope()->findOrFail($linkId);
    expect($link->download_count)->toBe(1)
        ->and($link->last_downloaded_at)->not->toBeNull()
        ->and(Activity::query()->where('event', 'pdf_share_link_downloaded')->exists())->toBeTrue();

    // Revoke link -> MUST return 403
    $this->actingAs($manager)
        ->postJson("/pdf-links/{$link->id}/revoke")
        ->assertOk();

    $this->get($signedUrl)->assertStatus(403);

    // Create another link and travel past expiration -> MUST return 403
    $now = Carbon::parse('2026-12-09 12:00:00');
    Carbon::setTestNow($now);
    $link2 = app(PdfShareLinkService::class)->createLink($manager, $branch->id, 'invoice', $invoice->id, '80mm', 10);
    $signedUrl2 = app(PdfShareLinkService::class)->buildSignedUrl($link2);

    Carbon::setTestNow($now->copy()->addMinutes(15));
    $this->get($signedUrl2)->assertStatus(403);
    Carbon::setTestNow();

    // 3. Maintenance reminder transitions to `returned` automatically when a new service order is created
    $this->actingAs($manager)
        ->post('/reminders', [
            'vehicle_id' => $vehicle->id,
            'client_id' => $client->id,
            'reminder_type' => ReminderType::ThreeMonths->value,
            'title' => 'Cambio de aceite 3 meses',
        ])
        ->assertRedirect();

    $reminder = ServiceReminder::query()->withoutBranchScope()->firstOrFail();
    expect($reminder->status)->toBe(ReminderStatus::Pending);

    app(BranchContext::class)->setBranch($branch);
    $newOrder = app(ServiceOrderService::class)->create($manager, [
        'initial_status' => ServiceOrderStatus::Received->value,
        'client_id' => $client->id,
        'vehicle_id' => $vehicle->id,
        'lead_employee_id' => $mechanic->id,
        'service_type' => ServiceOrderServiceType::Preventive->value,
        'payer_type' => ServiceOrderPayerType::Client->value,
        'mileage' => 18000,
        'fuel_level' => FuelLevel::ThreeQuarters->value,
        'reported_issue' => 'Retorno a mantenimiento preventivo',
    ]);
    app(BranchContext::class)->reset();

    $reminder->refresh();
    expect($reminder->status)->toBe(ReminderStatus::Returned)
        ->and($reminder->returned_service_order_id)->toBe($newOrder->id)
        ->and($reminder->returned_at)->not->toBeNull();
});
