<?php

declare(strict_types=1);

use App\Enums\DocumentSeriesType;
use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\DocumentSeries;
use Database\Seeders\BranchSeeder;
use Database\Seeders\CatalogAndSeriesSeeder;
use Database\Seeders\CompanySettingSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Symfony\Component\Process\Process;

test('CA-04-02 & R-TECH-04: parallel OS processes calling DocumentNumberGenerator produce strictly unique sequential correlatives with zero duplicates or reuse', function (): void {
    $this->seed(CompanySettingSeeder::class);
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BranchSeeder::class);
    $this->seed(CatalogAndSeriesSeeder::class);

    $branch = Branch::query()->where('code', 'SUC-01')->firstOrFail();
    $databaseName = (string) config('database.connections.mysql.database');
    expect($databaseName)->toBe('andy_testing');

    $workerCount = 6;
    $iterationsPerWorker = 3;
    $expectedTotal = $workerCount * $iterationsPerWorker;

    $workerScript = <<<'PHP'
require $argv[1] . '/vendor/autoload.php';
$app = require $argv[1] . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

if (config('database.connections.mysql.database') !== 'andy_testing') {
    fwrite(STDERR, 'Refusing to run concurrency worker against non-testing database.');
    exit(2);
}

$branchId = (int) $argv[2];
$iterations = (int) $argv[3];
$generator = $app->make(App\Services\DocumentNumberGenerator::class);

$results = [];
for ($i = 0; $i < $iterations; $i++) {
    $generated = $generator->next($branchId, App\Enums\DocumentSeriesType::Boleta);
    $results[] = $generated->correlative;
}

echo json_encode($results, JSON_THROW_ON_ERROR);
PHP;

    $childEnv = [
        'APP_ENV' => 'testing',
        'DB_CONNECTION' => 'mysql',
        'DB_DATABASE' => $databaseName,
        'CACHE_STORE' => 'array',
        'SESSION_DRIVER' => 'array',
        'QUEUE_CONNECTION' => 'sync',
    ];

    /** @var list<Process> $processes */
    $processes = [];
    for ($i = 0; $i < $workerCount; $i++) {
        $process = new Process(
            [PHP_BINARY, '-r', $workerScript, '--', base_path(), (string) $branch->id, (string) $iterationsPerWorker],
            base_path(),
            $childEnv,
        );
        $process->setTimeout(30);
        $process->start();
        $processes[] = $process;
    }

    /** @var list<int> $allCorrelatives */
    $allCorrelatives = [];
    foreach ($processes as $process) {
        $process->wait();
        expect($process->isSuccessful())
            ->toBeTrue('Concurrency worker failed: '.$process->getErrorOutput().' '.$process->getOutput());

        /** @var list<int> $decoded */
        $decoded = json_decode(trim($process->getOutput()), true, 512, JSON_THROW_ON_ERROR);
        foreach ($decoded as $correlative) {
            $allCorrelatives[] = (int) $correlative;
        }
    }

    sort($allCorrelatives);

    expect($allCorrelatives)->toHaveCount($expectedTotal)
        ->and(array_values(array_unique($allCorrelatives)))->toBe(range(1, $expectedTotal));

    $series = DocumentSeries::query()
        ->withoutBranchScope()
        ->where('branch_id', $branch->id)
        ->where('document_type', DocumentSeriesType::Boleta->value)
        ->where('series', 'B001')
        ->firstOrFail();

    expect($series->current_number)->toBe($expectedTotal)
        ->and(ActivityLog::query()
            ->where('log_name', 'document_series')
            ->where('event', 'correlative_assigned')
            ->where('subject_id', $series->id)
            ->count())->toBe($expectedTotal);
});
