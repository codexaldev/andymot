<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\User;
use App\Services\Backup\BackupRestoreVerifier;
use App\Services\Backup\BackupService;
use Database\Seeders\BranchSeeder;
use Database\Seeders\CompanySettingSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\TaxRateSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->seed(CompanySettingSeeder::class);
    $this->seed(TaxRateSeeder::class);
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BranchSeeder::class);
});

test('CA-08B-03: generates complete backup ZIP (DB + private files, excluding .env), verifies restore into isolated temporary DB & folder without errors, and restricts UI to general_admin', function (): void {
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

    // Non-admin blocked from backups UI/execution (403)
    $this->actingAs($manager)->get('/settings/backups')->assertForbidden();
    $this->actingAs($manager)->post('/settings/backups/run')->assertForbidden();
    $this->actingAs($admin)->get('/settings/backups')->assertOk();

    // Place a private sentinel file inside storage/app/private (simulating inspection photo / private file)
    $sentinelRelPath = 'test-backups/sentinel-'.Str::random(8).'.txt';
    $sentinelContent = 'CODEXAL_PRIVATE_FILE_INTEGRITY_'.Str::uuid()->toString();
    Storage::disk('local')->put($sentinelRelPath, $sentinelContent);

    $backupResult = null;
    try {
        $backupService = app(BackupService::class);
        $backupResult = $backupService->runFullBackup($admin);

        expect(is_file($backupResult['absolute_path']))->toBeTrue()
            ->and($backupResult['size_bytes'])->toBeGreaterThan(0)
            ->and($backupResult['private_files_count'])->toBeGreaterThanOrEqual(1);

        // Verify ZIP structure directly: must include SQL dump, manifest.json, private sentinel, and NEVER .env
        $zip = new ZipArchive;
        expect($zip->open($backupResult['absolute_path']))->toBeTrue();
        expect($zip->locateName('manifest.json'))->not->toBeFalse()
            ->and($zip->locateName('files/private/'.$sentinelRelPath))->not->toBeFalse()
            ->and($zip->locateName('.env'))->toBeFalse()
            ->and($zip->locateName('files/private/.env'))->toBeFalse();
        $zip->close();

        // Execute real restoration verification against an isolated temporary database and folder
        $verifier = app(BackupRestoreVerifier::class);
        $verifyResult = $verifier->verify($backupResult['absolute_path']);

        expect($verifyResult['restored_tables_count'])->toBeGreaterThanOrEqual(20)
            ->and($verifyResult['restored_migrations_count'])->toBeGreaterThanOrEqual(40)
            ->and($verifyResult['verified_private_files_count'])->toBeGreaterThanOrEqual(1)
            ->and($verifyResult['cleaned_up'])->toBeTrue();

        // Confirm temporary database and temporary directory were cleanly removed
        $remainingDb = DB::select(
            'SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?',
            [$verifyResult['temp_database']],
        );
        expect($remainingDb)->toBeEmpty()
            ->and(is_dir($verifyResult['temp_directory']))->toBeFalse();

        // Verify Artisan verification command succeeds end-to-end as well
        $exitCode = Artisan::call('codexal:backup-verify-restore', [
            'path' => $backupResult['absolute_path'],
        ]);
        expect($exitCode)->toBe(0);
    } finally {
        Storage::disk('local')->delete($sentinelRelPath);
        if (is_array($backupResult)) {
            Storage::disk($backupResult['disk'])->delete($backupResult['relative_path']);
        }
    }
});
