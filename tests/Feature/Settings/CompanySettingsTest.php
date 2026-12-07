<?php

declare(strict_types=1);

use App\Enums\CurrencyCode;
use App\Enums\TaxRegime;
use App\Models\CompanySetting;
use App\Models\TaxRate;
use App\Models\User;
use App\Services\CompanySettingsService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    CompanySetting::factory()->create();
    TaxRate::factory()->defaultIgv()->create();
    app(CompanySettingsService::class)->forgetCache();
});

test('guests are redirected and non-admin users are forbidden from company settings and tax rates', function (): void {
    $this->get(route('settings.company.edit'))->assertRedirect(route('login'));

    $regularUser = User::factory()->create([
        'is_bootstrap_admin' => false,
    ]);

    $taxRate = TaxRate::query()->firstOrFail();

    $this->actingAs($regularUser)
        ->get(route('settings.company.edit'))
        ->assertForbidden();

    $this->actingAs($regularUser)
        ->put(route('settings.company.update'), [
            'business_name' => 'Hacked Corp',
            'trade_name' => 'Hacked',
            'ruc' => '20131312955',
            'tax_regime' => 'RMT',
            'currency_code' => 'PEN',
            'primary_color' => '#000000',
            'address' => 'Lima',
        ])
        ->assertForbidden();

    $this->actingAs($regularUser)
        ->post(route('settings.tax-rates.store'), [
            'code' => 'TEST',
            'name' => 'Test Tax',
            'rate' => '10.0000',
        ])
        ->assertForbidden();

    $this->actingAs($regularUser)
        ->put(route('settings.tax-rates.update', $taxRate), [
            'code' => 'IGV',
            'name' => 'Modified',
            'rate' => '10.0000',
            'is_default' => true,
            'is_active' => true,
        ])
        ->assertForbidden();
});

test('bootstrap admin validates SUNAT RUC check digit and applies dynamic color branding', function (): void {
    $admin = User::factory()->bootstrapAdmin()->create();

    // Reject invalid SUNAT check digit
    $this->actingAs($admin)
        ->put(route('settings.company.update'), [
            'business_name' => 'ANDY MOTORS S.A.C.',
            'trade_name' => 'Andy Motors Peru',
            'ruc' => '20131312954', // Invalid check digit (should be 5)
            'tax_regime' => 'RMT',
            'currency_code' => 'PEN',
            'currency_symbol' => 'S/',
            'primary_color' => '#DC2626',
            'address' => 'Av. Arequipa 450, Lima',
        ])
        ->assertSessionHasErrors([
            'ruc' => 'El RUC ingresado no es válido según el dígito verificador de SUNAT.',
        ]);

    // Accept valid SUNAT RUC, NRUS regime, and new primary color
    $this->actingAs($admin)
        ->put(route('settings.company.update'), [
            'business_name' => 'ANDY MOTORS S.A.C.',
            'trade_name' => 'Andy Motors Taller',
            'ruc' => '20131312955',
            'tax_regime' => TaxRegime::Nrus->value,
            'currency_code' => CurrencyCode::Pen->value,
            'currency_symbol' => 'S/',
            'primary_color' => '#dc2626',
            'address' => 'Av. Arequipa 450, Lima',
            'phone' => '+51 987 654 321',
            'email' => 'taller@andymotors.pe',
            'receipt_footer' => 'Garantía de 30 días en mano de obra.',
            'whatsapp_templates' => CompanySetting::defaultWhatsappTemplates(),
        ])
        ->assertRedirect(route('settings.company.edit'))
        ->assertSessionHas('success');

    $setting = CompanySetting::query()->firstOrFail();

    expect($setting->ruc)->toBe('20131312955')
        ->and($setting->tax_regime)->toBe(TaxRegime::Nrus)
        ->and($setting->primary_color)->toBe('#DC2626');

    // Verify dynamic branding propagates to Inertia shared props and Blade CSS variable
    $response = $this->actingAs($admin)->get(route('dashboard'));

    $response->assertOk()
        ->assertSee('--brand-primary: #DC2626;', false)
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('company.trade_name', 'Andy Motors Taller')
            ->where('company.primary_color', '#DC2626')
            ->where('company.tax_regime', 'NRUS')
            ->where('company.allows_facturas', false)
            ->where('company.discriminates_igv', false),
        );
});

test('bootstrap admin can upload, replace, and remove company logo on public disk', function (): void {
    Storage::fake('public');

    $admin = User::factory()->bootstrapAdmin()->create();
    $firstLogo = UploadedFile::fake()->image('brand-logo.png', 240, 120);

    $this->actingAs($admin)
        ->post(route('settings.company.logo.update'), [
            'logo' => $firstLogo,
        ])
        ->assertRedirect(route('settings.company.edit'))
        ->assertSessionHas('success');

    $firstPath = CompanySetting::query()->firstOrFail()->logo_path;

    expect($firstPath)->not->toBeNull();
    Storage::disk('public')->assertExists((string) $firstPath);

    // Replace logo deletes previous file
    $secondLogo = UploadedFile::fake()->image('brand-logo-v2.jpg', 300, 150);

    $this->actingAs($admin)
        ->post(route('settings.company.logo.update'), [
            'logo' => $secondLogo,
        ])
        ->assertRedirect(route('settings.company.edit'));

    $secondPath = CompanySetting::query()->firstOrFail()->logo_path;

    expect($secondPath)->not->toBeNull()->and($secondPath)->not->toBe($firstPath);
    Storage::disk('public')->assertMissing((string) $firstPath);
    Storage::disk('public')->assertExists((string) $secondPath);

    // Delete logo clears path and removes file
    $this->actingAs($admin)
        ->delete(route('settings.company.logo.destroy'))
        ->assertRedirect(route('settings.company.edit'));

    expect(CompanySetting::query()->firstOrFail()->logo_path)->toBeNull();
    Storage::disk('public')->assertMissing((string) $secondPath);
});

test('bootstrap admin manages tax rates with 4-decimal precision and protects sole default rate', function (): void {
    $admin = User::factory()->bootstrapAdmin()->create();
    $defaultIgv = TaxRate::query()->where('code', 'IGV')->firstOrFail();

    // Cannot deactivate sole default rate
    $this->actingAs($admin)
        ->put(route('settings.tax-rates.update', $defaultIgv), [
            'code' => 'IGV',
            'name' => 'IGV 18%',
            'rate' => '18.0000',
            'sunat_code' => '1000',
            'is_default' => true,
            'is_active' => false,
        ])
        ->assertSessionHasErrors('is_active');

    // Create a new tax rate and promote it to default
    $this->actingAs($admin)
        ->post(route('settings.tax-rates.store'), [
            'code' => 'IGV_MYPE',
            'name' => 'IGV Reducido 10%',
            'rate' => '10.5',
            'sunat_code' => '1000',
            'is_default' => true,
            'is_active' => true,
        ])
        ->assertRedirect(route('settings.company.edit'))
        ->assertSessionHas('success');

    $created = TaxRate::query()->where('code', 'IGV_MYPE')->firstOrFail();

    expect($created->rate)->toBe('10.5000')
        ->and($created->is_default)->toBeTrue()
        ->and($defaultIgv->refresh()->is_default)->toBeFalse();
});
