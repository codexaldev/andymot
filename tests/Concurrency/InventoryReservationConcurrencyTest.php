<?php

declare(strict_types=1);

use App\Enums\StockReservationStatus;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Product;
use App\Models\StockReservation;
use App\Services\InventoryService;
use Database\Seeders\BranchSeeder;
use Database\Seeders\CatalogAndSeriesSeeder;
use Database\Seeders\CompanySettingSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

test('CA-05-01 & R-TECH-04: concurrent OS processes cannot exceed available_stock and DB CHECK enforces non-negative balances', function (): void {
    $this->seed(CompanySettingSeeder::class);
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BranchSeeder::class);
    $this->seed(CatalogAndSeriesSeeder::class);

    $databaseName = (string) config('database.connections.mysql.database');
    expect($databaseName)->toBe('andy_testing');

    $branch = Branch::query()->where('code', 'SUC-01')->firstOrFail();
    $product = Product::query()->where('sku', 'BAJ-EMB-TOR4T')->firstOrFail();

    // Seed exactly 5.0000 physical units via InventoryService
    app(InventoryService::class)->directIn(
        branchId: $branch->id,
        productId: $product->id,
        quantity: '5.0000',
        unitCost: '56.0000',
        notes: 'Stock inicial para prueba de concurrencia.',
    );

    $workerCount = 6;
    $requestedPerWorker = '2.0000'; // 6 * 2 = 12 requested against 5 available -> strictly 2 must succeed, 4 must fail!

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
$productId = (int) $argv[3];
$qty = (string) $argv[4];
$workerIdx = (int) $argv[5];

$service = $app->make(App\Services\InventoryService::class);

try {
    $reservation = $service->reserve(
        branchId: $branchId,
        productId: $productId,
        quantity: $qty,
        referenceType: 'concurrent_order_item',
        referenceId: 1000 + $workerIdx,
    );
    echo json_encode(['status' => 'reserved', 'id' => $reservation->id], JSON_THROW_ON_ERROR);
} catch (App\Exceptions\InventoryException $e) {
    echo json_encode(['status' => 'insufficient', 'message' => $e->getMessage()], JSON_THROW_ON_ERROR);
}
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
    for ($i = 1; $i <= $workerCount; $i++) {
        $process = new Process(
            [PHP_BINARY, '-r', $workerScript, '--', base_path(), (string) $branch->id, (string) $product->id, $requestedPerWorker, (string) $i],
            base_path(),
            $childEnv,
        );
        $process->setTimeout(30);
        $process->start();
        $processes[] = $process;
    }

    $reservedCount = 0;
    $insufficientCount = 0;

    foreach ($processes as $process) {
        $process->wait();
        expect($process->isSuccessful())
            ->toBeTrue('Concurrency worker crashed: '.$process->getErrorOutput().' '.$process->getOutput());

        /** @var array{status: string} $result */
        $result = json_decode(trim($process->getOutput()), true, 512, JSON_THROW_ON_ERROR);
        if ($result['status'] === 'reserved') {
            $reservedCount++;
        } elseif ($result['status'] === 'insufficient') {
            $insufficientCount++;
        }
    }

    expect($reservedCount)->toBe(2)
        ->and($insufficientCount)->toBe(4);

    $stock = BranchStock::query()
        ->withoutBranchScope()
        ->where('branch_id', $branch->id)
        ->where('product_id', $product->id)
        ->firstOrFail();

    expect($stock->physical_stock)->toBe('5.0000')
        ->and($stock->reserved_stock)->toBe('4.0000')
        ->and($stock->available_stock)->toBe('1.0000')
        ->and(StockReservation::query()
            ->withoutBranchScope()
            ->where('branch_id', $branch->id)
            ->where('product_id', $product->id)
            ->where('status', StockReservationStatus::Active->value)
            ->count())->toBe(2);

    // Database CHECK constraint must reject over-reservation or negative physical stock directly
    $attemptOverReserve = static function () use ($stock): void {
        DB::table('branch_stocks')
            ->where('id', $stock->id)
            ->update(['reserved_stock' => '6.0000']);
    };

    $attemptNegativePhysical = static function () use ($stock): void {
        DB::table('branch_stocks')
            ->where('id', $stock->id)
            ->update(['physical_stock' => '-1.0000']);
    };

    expect($attemptOverReserve)->toThrow(QueryException::class)
        ->and($attemptNegativePhysical)->toThrow(QueryException::class);

    // Reconciliation must confirm 0 discrepancies after concurrent load
    $this->artisan('inventory:reconcile', ['--branch' => $branch->id])
        ->assertSuccessful();
});
