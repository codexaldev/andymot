<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Http\Middleware\TrackLastUserActivity;
use App\Models\Branch;
use App\Models\Product;
use App\Models\User;
use App\Services\Alerts\SystemAlertService;
use App\Services\InventoryService;
use Carbon\Carbon;
use Database\Seeders\BranchSeeder;
use Database\Seeders\CatalogAndSeriesSeeder;
use Database\Seeders\CompanySettingSeeder;
use Database\Seeders\PaymentCatalogSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\TaxRateSeeder;

beforeEach(function (): void {
    $this->seed(CompanySettingSeeder::class);
    $this->seed(TaxRateSeeder::class);
    $this->seed(PaymentCatalogSeeder::class);
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BranchSeeder::class);
    $this->seed(CatalogAndSeriesSeeder::class);
});

afterEach(function (): void {
    Carbon::setTestNow();
});

test('CA-10-02: alert polling isolates branches and never prevents inactivity session expiration', function (): void {
    config()->set('session.lifetime', 15);

    $branchA = Branch::query()->where('code', 'SUC-01')->firstOrFail();
    $branchB = Branch::query()->where('code', 'SUC-02')->firstOrFail();
    $oil = Product::query()->where('sku', 'BAJ-ACE-20W50')->firstOrFail();

    $managerA = User::factory()->create(['branch_id' => $branchA->id, 'must_change_password' => false]);
    $managerA->assignRole(UserRole::BranchManager->value);

    $managerB = User::factory()->create(['branch_id' => $branchB->id, 'must_change_password' => false]);
    $managerB->assignRole(UserRole::BranchManager->value);

    // Create low-stock condition ONLY in Branch A (minimum_stock is 12, stock = 2)
    app(InventoryService::class)->directIn($branchA->id, $oil->id, '2.0000', '18.0000', $managerA);
    // Branch B has plenty of stock (30 > 12)
    app(InventoryService::class)->directIn($branchB->id, $oil->id, '30.0000', '18.0000', $managerB);

    app(SystemAlertService::class)->syncBranchAlerts($branchA->id);
    app(SystemAlertService::class)->syncBranchAlerts($branchB->id);

    $start = Carbon::parse('2026-12-09 10:00:00');
    Carbon::setTestNow($start);

    // User A performs real interactive activity -> establishes last_user_activity
    $this->actingAs($managerA)
        ->get('/dashboard')
        ->assertOk();

    $initialActivity = session(TrackLastUserActivity::SESSION_KEY);
    expect($initialActivity)->toBe($start->getTimestamp());

    // Advance 10 minutes and poll alerts -> Branch A sees its low_stock alert, last_user_activity UNCHANGED
    Carbon::setTestNow($start->copy()->addMinutes(10));
    $pollResponse = $this->actingAs($managerA)
        ->withHeaders(['X-Codexal-Polling' => '1'])
        ->getJson('/alerts/poll')
        ->assertOk();

    expect($pollResponse->json('unread_count'))->toBeGreaterThanOrEqual(1)
        ->and(collect($pollResponse->json('alerts'))->every(static fn (array $a): bool => $a['branch_id'] === $branchA->id))->toBeTrue()
        ->and(session(TrackLastUserActivity::SESSION_KEY))->toBe($initialActivity);

    // Advance past 15-minute session.lifetime (at +16 min despite polling at +10 min) -> MUST expire with 401
    Carbon::setTestNow($start->copy()->addMinutes(16));
    $this->actingAs($managerA)
        ->withHeaders(['X-Codexal-Polling' => '1'])
        ->getJson('/alerts/poll')
        ->assertStatus(401)
        ->assertJsonPath('code', 'session_expired');

    // Branch B manager sees ZERO Branch A low-stock alerts (strict branch isolation)
    Carbon::setTestNow($start->copy()->addMinutes(20));
    $this->actingAs($managerB)->get('/dashboard')->assertOk();
    $pollB = $this->actingAs($managerB)
        ->withHeaders(['X-Codexal-Polling' => '1'])
        ->getJson('/alerts/poll')
        ->assertOk();

    expect(collect($pollB->json('alerts'))->where('category', 'low_stock')->count())->toBe(0);
});
