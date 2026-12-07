<?php

declare(strict_types=1);

use App\Enums\BranchContextMode;
use App\Enums\DocumentType;
use App\Enums\UserRole;
use App\Http\Middleware\ResolveBranchContext;
use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Client;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleOwner;
use Database\Seeders\BranchSeeder;
use Database\Seeders\CompanySettingSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(CompanySettingSeeder::class);
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BranchSeeder::class);
    Cache::flush();
});

test('client creation validates Peruvian DNI, RUC check digit, WhatsApp +51 normalization, and consent timestamp', function (): void {
    $branch = Branch::query()->where('code', 'SUC-01')->firstOrFail();
    $operator = User::factory()->create([
        'branch_id' => $branch->id,
        'must_change_password' => false,
    ]);
    $operator->assignRole(UserRole::Operator->value);

    // Reject invalid RUC check digit
    $this->actingAs($operator)
        ->post('/clients', [
            'document_type' => DocumentType::Ruc->value,
            'document_number' => '20601234560',
            'full_name' => 'Empresa RUC Inválido S.A.C.',
        ])
        ->assertSessionHasErrors('document_number');

    // Reject malformed DNI
    $this->actingAs($operator)
        ->post('/clients', [
            'document_type' => DocumentType::Dni->value,
            'document_number' => '1234',
            'full_name' => 'DNI Corto',
        ])
        ->assertSessionHasErrors('document_number');

    // Valid DNI + local 9-digit WhatsApp normalized to +51
    $this->actingAs($operator)
        ->post('/clients', [
            'document_type' => DocumentType::Dni->value,
            'document_number' => '42851920',
            'full_name' => 'Juan Carlos Mendoza Quispe',
            'phone_whatsapp' => '987 654 321',
            'address' => 'Av. Túpac Amaru 1250, Comas',
            'email' => 'juan.mendoza@ejemplo.pe',
            'whatsapp_operational_consent' => true,
            'whatsapp_marketing_consent' => false,
        ])
        ->assertRedirect('/clients');

    $client = Client::query()->where('document_number', '42851920')->firstOrFail();

    expect($client->phone_whatsapp)->toBe('+51987654321')
        ->and($client->whatsapp_operational_consent)->toBeTrue()
        ->and($client->whatsapp_marketing_consent)->toBeFalse()
        ->and($client->consent_recorded_at)->not->toBeNull();

    // Valid SUNAT RUC (20601234565 passes Modulo 11)
    $this->actingAs($operator)
        ->post('/clients', [
            'document_type' => DocumentType::Ruc->value,
            'document_number' => '20601234565',
            'full_name' => 'Asociación Mototaxis Lima Norte E.I.R.L.',
            'phone_whatsapp' => '+51944221100',
            'whatsapp_operational_consent' => true,
        ])
        ->assertRedirect('/clients');

    expect(Client::query()->where('document_number', '20601234565')->exists())->toBeTrue();
});

test('CA-03-02: DNI/RUC lookup works with Http::fake() and caches subsequent calls', function (): void {
    config()->set('services.document_lookup.base_url', 'https://api.lookup.test');
    config()->set('services.document_lookup.token', 'fake-test-token');
    config()->set('services.document_lookup.dni_path', '/v2/reniec/dni?numero={number}');

    Http::fake([
        'https://api.lookup.test/v2/reniec/dni?numero=42851920' => Http::response([
            'nombreCompleto' => 'MENDOZA QUISPE JUAN CARLOS',
            'direccion' => 'AV. TUPAC AMARU 1250',
            'estado' => 'ACTIVO',
        ], 200),
    ]);

    $branch = Branch::query()->where('code', 'SUC-01')->firstOrFail();
    $operator = User::factory()->create([
        'branch_id' => $branch->id,
        'must_change_password' => false,
    ]);
    $operator->assignRole(UserRole::Operator->value);

    // First call hits fake provider
    $this->actingAs($operator)
        ->postJson('/clients/lookup-document', [
            'document_type' => DocumentType::Dni->value,
            'document_number' => '42851920',
        ])
        ->assertOk()
        ->assertJson([
            'found' => true,
            'source' => 'provider',
            'full_name' => 'MENDOZA QUISPE JUAN CARLOS',
            'address' => 'AV. TUPAC AMARU 1250',
            'status' => 'ACTIVO',
        ]);

    // Second call served from cache without another HTTP request
    $this->actingAs($operator)
        ->postJson('/clients/lookup-document', [
            'document_type' => DocumentType::Dni->value,
            'document_number' => '42851920',
        ])
        ->assertOk()
        ->assertJson([
            'found' => true,
            'source' => 'cache',
            'full_name' => 'MENDOZA QUISPE JUAN CARLOS',
        ]);

    Http::assertSentCount(1);
});

test('CA-03-02 & R-CONT-01: failed external DNI/RUC API returns manual fallback and immediate manual client registration succeeds', function (): void {
    config()->set('services.document_lookup.base_url', 'https://api.lookup.test');
    config()->set('services.document_lookup.token', 'fake-test-token');
    config()->set('services.document_lookup.ruc_path', '/v2/sunat/ruc?numero={number}');
    config()->set('services.document_lookup.dni_path', '/v2/reniec/dni?numero={number}');

    Http::fake([
        'https://api.lookup.test/v2/sunat/ruc*' => Http::response(['error' => 'Service unavailable'], 503),
        'https://api.lookup.test/v2/reniec/dni*' => static function (): never {
            throw new ConnectionException('Connection timed out');
        },
    ]);

    $branch = Branch::query()->where('code', 'SUC-01')->firstOrFail();
    $operator = User::factory()->create([
        'branch_id' => $branch->id,
        'must_change_password' => false,
    ]);
    $operator->assignRole(UserRole::Operator->value);

    // HTTP 503 returns clean manual_fallback
    $this->actingAs($operator)
        ->postJson('/clients/lookup-document', [
            'document_type' => DocumentType::Ruc->value,
            'document_number' => '20601234565',
        ])
        ->assertOk()
        ->assertJson([
            'found' => false,
            'source' => 'manual_fallback',
        ]);

    // Network exception returns clean manual_fallback
    $this->actingAs($operator)
        ->postJson('/clients/lookup-document', [
            'document_type' => DocumentType::Dni->value,
            'document_number' => '47112233',
        ])
        ->assertOk()
        ->assertJson([
            'found' => false,
            'source' => 'manual_fallback',
        ]);

    // Immediate manual registration succeeds without stopping workshop operation
    $this->actingAs($operator)
        ->post('/clients', [
            'document_type' => DocumentType::Dni->value,
            'document_number' => '47112233',
            'full_name' => 'Registro Manual Inmediato',
            'phone_whatsapp' => '+51912345678',
            'whatsapp_operational_consent' => true,
        ])
        ->assertRedirect('/clients');

    expect(Client::query()->where('document_number', '47112233')->exists())->toBeTrue();
});

test('CA-03-04: general_admin anonymizes client PII preserving ID and relations without leaking old PII to audit log', function (): void {
    $admin = User::factory()->create([
        'branch_id' => null,
        'must_change_password' => false,
    ]);
    $admin->assignRole(UserRole::GeneralAdmin->value);

    $branch = Branch::query()->where('code', 'SUC-01')->firstOrFail();
    $manager = User::factory()->create([
        'branch_id' => $branch->id,
        'must_change_password' => false,
    ]);
    $manager->assignRole(UserRole::BranchManager->value);

    $client = Client::factory()->create([
        'document_type' => DocumentType::Dni,
        'document_number' => '46998877',
        'full_name' => 'Rosa María Privada',
        'phone_whatsapp' => '+51999888777',
        'address' => 'Jr. Secreto 456, Los Olivos',
        'email' => 'rosa.privada@ejemplo.pe',
        'notes' => 'Nota personal sensible',
        'whatsapp_operational_consent' => true,
        'whatsapp_marketing_consent' => true,
    ]);

    $vehicle = Vehicle::factory()->create([
        'current_owner_id' => $client->id,
    ]);

    $ownership = VehicleOwner::query()->create([
        'vehicle_id' => $vehicle->id,
        'client_id' => $client->id,
        'started_at' => now()->subMonths(6),
        'ended_at' => null,
        'is_current' => true,
    ]);

    // Non-admin cannot anonymize
    $this->actingAs($manager)
        ->post("/clients/{$client->id}/anonymize", [
            'reason' => 'Intento sin autorización.',
        ])
        ->assertForbidden();

    // General admin anonymizes
    $this->actingAs($admin)
        ->post("/clients/{$client->id}/anonymize", [
            'reason' => 'Solicitud del titular conforme a Ley 29733.',
        ])
        ->assertRedirect('/clients');

    $client->refresh();
    $ownership->refresh();

    expect($client->id)->toBe($ownership->client_id)
        ->and($client->is_anonymized)->toBeTrue()
        ->and($client->anonymized_at)->not->toBeNull()
        ->and($client->is_active)->toBeFalse()
        ->and($client->document_number)->toBe("ANON-{$client->id}")
        ->and($client->full_name)->toBe("Cliente Anonimizado #{$client->id}")
        ->and($client->phone_whatsapp)->toBeNull()
        ->and($client->address)->toBeNull()
        ->and($client->email)->toBeNull()
        ->and($client->notes)->toBeNull()
        ->and($client->whatsapp_operational_consent)->toBeFalse()
        ->and($client->whatsapp_marketing_consent)->toBeFalse();

    // Audit log recorded cleanly without copying wiped PII into properties
    $audit = ActivityLog::query()
        ->where('log_name', 'clients')
        ->where('event', 'client_anonymized')
        ->where('subject_id', $client->id)
        ->first();

    expect($audit)->not->toBeNull();
    $serializedProps = json_encode($audit?->properties) ?: '';
    expect($serializedProps)->not->toContain('Rosa María Privada')
        ->and($serializedProps)->not->toContain('+51999888777')
        ->and($serializedProps)->not->toContain('46998877')
        ->and($serializedProps)->toContain('Ley 29733');

    // Subsequent edit of anonymized client is forbidden
    $this->actingAs($admin)
        ->put("/clients/{$client->id}", [
            'document_type' => DocumentType::Dni->value,
            'document_number' => '46998877',
            'full_name' => 'Intento Restaurar',
        ])
        ->assertForbidden();
});

test('clients index renders cleanly and global operational view blocks operational client writes', function (): void {
    Client::factory()->count(2)->create();

    $admin = User::factory()->create([
        'branch_id' => null,
        'must_change_password' => false,
    ]);
    $admin->assignRole(UserRole::GeneralAdmin->value);

    $this->actingAs($admin)
        ->withSession([
            ResolveBranchContext::SESSION_MODE_KEY => BranchContextMode::GlobalOperational->value,
            ResolveBranchContext::SESSION_BRANCH_ID_KEY => null,
        ])
        ->get('/clients')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('clients/index')
            ->where('canCreate', false)
            ->where('canUpdate', false)
            ->where('canAnonymize', true)
            ->has('clients.data', 2)
        );

    $this->actingAs($admin)
        ->withSession([
            ResolveBranchContext::SESSION_MODE_KEY => BranchContextMode::GlobalOperational->value,
            ResolveBranchContext::SESSION_BRANCH_ID_KEY => null,
        ])
        ->post('/clients', [
            'document_type' => DocumentType::Dni->value,
            'document_number' => '44556677',
            'full_name' => 'Bloqueado en Global',
        ])
        ->assertForbidden();
});
