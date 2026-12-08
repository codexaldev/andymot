<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\ElectronicInvoicingSetting;
use App\Models\User;
use App\Services\ElectronicInvoicing\ElectronicInvoicingSettingsService;
use Database\Seeders\BranchSeeder;
use Database\Seeders\CompanySettingSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\TaxRateSeeder;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    $this->seed(CompanySettingSeeder::class);
    $this->seed(TaxRateSeeder::class);
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BranchSeeder::class);
});

test('R-SEC-02: encrypts PSE/SOL/certificate secrets at rest, masks them in UI & audit logs, alerts expiring certificates, and tests HTTP PSE connection', function (): void {
    $branch = Branch::query()->where('code', 'SUC-01')->firstOrFail();

    $admin = User::factory()->create(['branch_id' => null, 'must_change_password' => false]);
    $admin->assignRole(UserRole::GeneralAdmin->value);

    $manager = User::factory()->create(['branch_id' => $branch->id, 'must_change_password' => false]);
    $manager->assignRole(UserRole::BranchManager->value);

    // Non-admin strictly blocked (403)
    $this->actingAs($manager)->get('/settings/electronic-invoicing')->assertForbidden();
    $this->actingAs($manager)->post('/settings/electronic-invoicing/test-connection')->assertForbidden();

    $secretToken = 'SUPER_SECRET_PSE_TOKEN_998877';
    $secretSolPass = 'SOL_SECRET_PASS_4455';

    $this->actingAs($admin)
        ->post('/settings/electronic-invoicing', [
            'provider' => 'pse_http',
            'environment' => 'beta',
            'is_enabled' => true,
            'boleta_dispatch_mode' => 'individual',
            'void_deadline_days' => 7,
            'pse_endpoint_url' => 'https://pse.test.local/api/v1',
            'pse_token' => $secretToken,
            'sunat_sol_user' => 'MODDATOS',
            'sunat_sol_password' => $secretSolPass,
            'certificate_expires_at' => now()->addDays(10)->toDateString(),
            'certificate_alert_days' => 30,
        ])
        ->assertRedirect();

    $setting = ElectronicInvoicingSetting::query()->firstOrFail();

    // Raw encrypted DB columns must NEVER contain plaintext secrets
    expect($setting->pse_token_encrypted)->not->toBe($secretToken)
        ->and($setting->sunat_sol_password_encrypted)->not->toBe($secretSolPass)
        ->and(app(ElectronicInvoicingSettingsService::class)->decryptPseToken($setting))->toBe($secretToken)
        ->and(app(ElectronicInvoicingSettingsService::class)->decryptSolPassword($setting))->toBe($secretSolPass);

    // Activity log must NEVER contain plaintext secrets
    $lastAudit = Activity::query()->where('log_name', 'electronic_invoicing')->latest('id')->firstOrFail();
    expect(json_encode($lastAudit->properties))->not->toContain($secretToken)
        ->and(json_encode($lastAudit->properties))->not->toContain($secretSolPass);

    // UI response masks secrets and surfaces certificate expiring_soon alert
    $this->actingAs($admin)
        ->get('/settings/electronic-invoicing')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/electronic-invoicing')
            ->where('settings.has_pse_token', true)
            ->where('settings.certificate_alert.level', 'expiring_soon')
            ->missing('settings.pse_token_encrypted')
            ->missing('settings.sunat_sol_password_encrypted'));

    // Mock HTTP PSE health endpoint and test connection
    Http::fake([
        'https://pse.test.local/api/v1/health*' => Http::response(['ok' => true], 200),
    ]);

    $this->actingAs($admin)
        ->post('/settings/electronic-invoicing/test-connection')
        ->assertRedirect()
        ->assertSessionHas('success');

    $setting->refresh();
    expect($setting->last_connection_status)->toBe('ok');
});
