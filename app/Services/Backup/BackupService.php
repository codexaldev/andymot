<?php

declare(strict_types=1);

namespace App\Services\Backup;

use App\Models\User;
use App\Services\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Spatie\DbDumper\Databases\MariaDb;
use Spatie\DbDumper\Databases\MySql;
use SplFileInfo;
use Throwable;
use ZipArchive;

/**
 * Full backup engine creating verifiable ZIP archives with MySQL/MariaDB SQL dump + private/public files
 * and SHA-256 manifest, strictly excluding .env and secrets (R-CONT-01 / R-ARCH-04 / R-SEC-02 / CA-08B-03).
 */
final readonly class BackupService
{
    public function __construct(
        private AuditLogger $auditLogger,
    ) {}

    /**
     * Runs a full backup (database SQL dump + private files + public assets) and returns backup metadata.
     *
     * @return array{
     *     disk: string,
     *     relative_path: string,
     *     absolute_path: string,
     *     filename: string,
     *     size_bytes: int,
     *     sha256: string,
     *     database_connection: string,
     *     database_name: string,
     *     private_files_count: int,
     *     public_files_count: int,
     *     created_at: string
     * }
     */
    public function runFullBackup(?User $actor = null, ?string $connectionName = null): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('La extensión PHP zip (ZipArchive) es obligatoria para generar respaldos.');
        }

        $diskName = (string) config('backups.disk', 'backups');
        $directory = trim((string) config('backups.directory', 'codexal'), '/');
        $resolvedConnection = $connectionName ?? (string) config('database.default', 'mysql');

        /** @var array<string, mixed>|null $connConfig */
        $connConfig = config("database.connections.{$resolvedConnection}");
        if (! is_array($connConfig)) {
            throw new RuntimeException("Conexión de base de datos no configurada: {$resolvedConnection}");
        }

        $driver = (string) ($connConfig['driver'] ?? '');
        if (! in_array($driver, ['mysql', 'mariadb'], true)) {
            throw new RuntimeException("El motor de respaldos solo admite conexiones mysql o mariadb (actual: {$driver}).");
        }

        $dbName = (string) ($connConfig['database'] ?? '');
        $timestamp = now()->format('Ymd-His');
        $uniqueSuffix = strtolower(Str::random(6));
        $filename = sprintf('backup-%s-%s-%s.zip', Str::slug($dbName ?: 'db'), $timestamp, $uniqueSuffix);
        $relativePath = ($directory !== '' ? $directory.'/' : '').$filename;

        $tempWorkDir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'codexal-backup-'.Str::uuid()->toString();
        if (! @mkdir($tempWorkDir, 0700, true) && ! is_dir($tempWorkDir)) {
            throw new RuntimeException('No se pudo crear el directorio temporal para el respaldo.');
        }

        $sqlFilename = sprintf('%s-%s.sql', $driver, Str::slug($dbName ?: 'database'));
        $sqlTempPath = $tempWorkDir.DIRECTORY_SEPARATOR.$sqlFilename;
        $zipTempPath = $tempWorkDir.DIRECTORY_SEPARATOR.$filename;

        try {
            $this->dumpDatabase($connConfig, $driver, $sqlTempPath);

            if (! is_file($sqlTempPath) || filesize($sqlTempPath) === 0) {
                throw new RuntimeException('El volcado SQL generado está vacío.');
            }

            $zip = new ZipArchive;
            $opened = $zip->open($zipTempPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
            if ($opened !== true) {
                throw new RuntimeException("No se pudo crear el archivo ZIP de respaldo (código {$opened}).");
            }

            $manifestFiles = [];
            $sqlZipEntry = 'db-dumps/'.$sqlFilename;
            $zip->addFile($sqlTempPath, $sqlZipEntry);
            $manifestFiles[$sqlZipEntry] = [
                'size_bytes' => (int) filesize($sqlTempPath),
                'sha256' => (string) hash_file('sha256', $sqlTempPath),
            ];

            $privateFilesCount = $this->addDirectoryToZip(
                zip: $zip,
                sourceDir: (string) config('backups.include_private_path', storage_path('app/private')),
                zipPrefix: 'files/private',
                manifestFiles: $manifestFiles,
            );

            $publicFilesCount = $this->addDirectoryToZip(
                zip: $zip,
                sourceDir: (string) config('backups.include_public_path', storage_path('app/public')),
                zipPrefix: 'files/public',
                manifestFiles: $manifestFiles,
            );

            $dbVersionRow = DB::connection($resolvedConnection)->selectOne('SELECT VERSION() AS version');
            $dbVersion = is_object($dbVersionRow) && isset($dbVersionRow->version) && is_scalar($dbVersionRow->version)
                ? (string) $dbVersionRow->version
                : 'unknown';

            $manifest = [
                'format_version' => 1,
                'app_name' => (string) config('app.name', 'CODEXAL'),
                'created_at' => now()->toIso8601String(),
                'database' => [
                    'connection' => $resolvedConnection,
                    'driver' => $driver,
                    'name' => $dbName,
                    'version' => $dbVersion,
                    'dump_entry' => $sqlZipEntry,
                ],
                'counts' => [
                    'private_files' => $privateFilesCount,
                    'public_files' => $publicFilesCount,
                    'total_entries' => count($manifestFiles),
                ],
                'files' => $manifestFiles,
            ];

            $zip->addFromString(
                'manifest.json',
                json_encode($manifest, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
            );
            $zip->close();

            $zipBytes = file_get_contents($zipTempPath);
            if ($zipBytes === false || $zipBytes === '') {
                throw new RuntimeException('No se pudo leer el archivo ZIP generado.');
            }

            $disk = Storage::disk($diskName);
            $disk->put($relativePath, $zipBytes);

            $sizeBytes = strlen($zipBytes);
            $sha256 = hash('sha256', $zipBytes);
            $absolutePath = $disk->path($relativePath);

            $this->auditLogger->log(
                logName: 'backups',
                event: 'backup_completed',
                description: sprintf(
                    'Respaldo completo generado (%s, %s KB, %d archivo(s) privado(s)).',
                    $filename,
                    number_format($sizeBytes / 1024, 2, '.', ''),
                    $privateFilesCount,
                ),
                causer: $actor,
                properties: [
                    'filename' => $filename,
                    'disk' => $diskName,
                    'size_bytes' => $sizeBytes,
                    'sha256' => $sha256,
                    'driver' => $driver,
                    'private_files_count' => $privateFilesCount,
                    'public_files_count' => $publicFilesCount,
                ],
            );

            return [
                'disk' => $diskName,
                'relative_path' => $relativePath,
                'absolute_path' => $absolutePath,
                'filename' => $filename,
                'size_bytes' => $sizeBytes,
                'sha256' => $sha256,
                'database_connection' => $resolvedConnection,
                'database_name' => $dbName,
                'private_files_count' => $privateFilesCount,
                'public_files_count' => $publicFilesCount,
                'created_at' => now()->toDateTimeString(),
            ];
        } catch (Throwable $exception) {
            $this->auditLogger->log(
                logName: 'backups',
                event: 'backup_failed',
                description: 'Error al generar respaldo completo: '.Str::limit($exception->getMessage(), 200),
                causer: $actor,
                properties: [
                    'connection' => $resolvedConnection,
                    'error' => Str::limit($exception->getMessage(), 400),
                ],
            );

            throw $exception;
        } finally {
            $this->removeDirectoryRecursive($tempWorkDir);
        }
    }

    /**
     * Applies configured retention policy (retention_days & max_backups) while always preserving the latest archive.
     *
     * @return array{deleted_count: int, kept_count: int, deleted_files: list<string>}
     */
    public function cleanOldBackups(?User $actor = null): array
    {
        $diskName = (string) config('backups.disk', 'backups');
        $disk = Storage::disk($diskName);
        $backups = $this->listBackups();

        if (count($backups) <= 1) {
            return [
                'deleted_count' => 0,
                'kept_count' => count($backups),
                'deleted_files' => [],
            ];
        }

        $retentionDays = max(1, (int) config('backups.retention_days', 14));
        $maxBackups = max(1, (int) config('backups.max_backups', 30));
        $cutoff = CarbonImmutable::now()->subDays($retentionDays);

        $deleted = [];
        foreach ($backups as $index => $item) {
            // Never delete the newest backup.
            if ($index === 0) {
                continue;
            }

            $createdAt = CarbonImmutable::parse($item['last_modified']);
            $exceedsCount = $index >= $maxBackups;
            $exceedsAge = $createdAt->lessThan($cutoff);

            if ($exceedsCount || $exceedsAge) {
                $disk->delete($item['relative_path']);
                $deleted[] = $item['filename'];
            }
        }

        if ($deleted !== []) {
            $this->auditLogger->log(
                logName: 'backups',
                event: 'backups_cleaned',
                description: sprintf('Limpieza de respaldos antiguos ejecutada: %d archivo(s) eliminado(s).', count($deleted)),
                causer: $actor,
                properties: [
                    'deleted_count' => count($deleted),
                    'deleted_files' => $deleted,
                ],
            );
        }

        return [
            'deleted_count' => count($deleted),
            'kept_count' => count($backups) - count($deleted),
            'deleted_files' => $deleted,
        ];
    }

    /**
     * Lists available backup archives newest-first without exposing absolute server filesystem paths.
     *
     * @return list<array{filename: string, relative_path: string, size_bytes: int, last_modified: string}>
     */
    public function listBackups(): array
    {
        $diskName = (string) config('backups.disk', 'backups');
        $directory = trim((string) config('backups.directory', 'codexal'), '/');
        $disk = Storage::disk($diskName);

        if ($directory !== '' && ! $disk->exists($directory)) {
            return [];
        }

        $files = $disk->files($directory);
        $items = [];

        foreach ($files as $relativePath) {
            if (! str_ends_with(strtolower($relativePath), '.zip')) {
                continue;
            }

            $timestamp = $disk->lastModified($relativePath);
            $items[] = [
                'filename' => basename($relativePath),
                'relative_path' => $relativePath,
                'size_bytes' => $disk->size($relativePath),
                'last_modified' => CarbonImmutable::createFromTimestamp($timestamp)->toDateTimeString(),
                '_sort_ts' => $timestamp,
            ];
        }

        usort($items, static fn (array $a, array $b): int => $b['_sort_ts'] <=> $a['_sort_ts']);

        return array_map(
            static fn (array $item): array => [
                'filename' => $item['filename'],
                'relative_path' => $item['relative_path'],
                'size_bytes' => $item['size_bytes'],
                'last_modified' => $item['last_modified'],
            ],
            $items,
        );
    }

    /**
     * @param  array<string, mixed>  $connConfig
     */
    private function dumpDatabase(array $connConfig, string $driver, string $sqlTempPath): void
    {
        $binaryPath = $this->resolveDumpBinaryDirectory();

        $useMariaDbBinary = $driver === 'mariadb' && $this->binaryExists($binaryPath, 'mariadb-dump');
        $dumper = $useMariaDbBinary ? MariaDb::create() : MySql::create();

        if ($binaryPath !== '') {
            $dumper->setDumpBinaryPath($binaryPath);
        }

        $host = (string) ($connConfig['host'] ?? '127.0.0.1');
        $port = (int) ($connConfig['port'] ?? 3306);
        $database = (string) ($connConfig['database'] ?? '');
        $username = (string) ($connConfig['username'] ?? '');
        $password = (string) ($connConfig['password'] ?? '');
        $socket = (string) ($connConfig['unix_socket'] ?? '');
        $charset = (string) ($connConfig['charset'] ?? 'utf8mb4');
        $timeout = max(30, (int) config('backups.dump_timeout_seconds', 300));

        $dumper
            ->setHost($host)
            ->setPort($port)
            ->setDbName($database)
            ->setUserName($username)
            ->setPassword($password)
            ->setDefaultCharacterSet($charset)
            ->setTimeout($timeout)
            ->useSingleTransaction()
            ->skipLockTables()
            ->setSkipSsl(true);

        if ($socket !== '') {
            $dumper->setSocket($socket);
        }

        if ($dumper instanceof MariaDb) {
            $dumper->withoutSandboxMode();
        } else {
            // Avoid MySQL 8 column-statistics error if dumping against MariaDB using mysqldump.
            $dumper->doNotUseColumnStatistics();
        }

        $dumper->dumpToFile($sqlTempPath);
    }

    /**
     * @param  array<string, array{size_bytes: int, sha256: string}>  $manifestFiles
     */
    private function addDirectoryToZip(
        ZipArchive $zip,
        string $sourceDir,
        string $zipPrefix,
        array &$manifestFiles,
    ): int {
        if (! is_dir($sourceDir)) {
            return 0;
        }

        /** @var list<string> $excludedPrefixes */
        $excludedPrefixes = array_values(array_filter(
            (array) config('backups.exclude_relative_prefixes', []),
            static fn (mixed $v): bool => is_string($v) && trim($v) !== '',
        ));

        $normalizedRoot = rtrim(str_replace('\\', '/', realpath($sourceDir) ?: $sourceDir), '/');
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($normalizedRoot, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY,
        );

        $count = 0;
        foreach ($iterator as $fileInfo) {
            if (! $fileInfo instanceof SplFileInfo || ! $fileInfo->isFile()) {
                continue;
            }

            $basename = $fileInfo->getFilename();
            if ($basename === '.gitignore' || $basename === '.env') {
                continue;
            }

            $realFile = str_replace('\\', '/', $fileInfo->getRealPath() ?: $fileInfo->getPathname());
            if (! str_starts_with($realFile, $normalizedRoot.'/')) {
                continue;
            }

            $relative = substr($realFile, strlen($normalizedRoot) + 1);
            $excluded = false;
            foreach ($excludedPrefixes as $prefix) {
                $cleanPrefix = trim(str_replace('\\', '/', $prefix), '/');
                if ($relative === $cleanPrefix || str_starts_with($relative, $cleanPrefix.'/')) {
                    $excluded = true;
                    break;
                }
            }

            if ($excluded) {
                continue;
            }

            $zipEntry = $zipPrefix.'/'.$relative;
            $zip->addFile($fileInfo->getPathname(), $zipEntry);
            $manifestFiles[$zipEntry] = [
                'size_bytes' => (int) $fileInfo->getSize(),
                'sha256' => (string) hash_file('sha256', $fileInfo->getPathname()),
            ];
            $count++;
        }

        return $count;
    }

    public function resolveDumpBinaryDirectory(): string
    {
        $configured = trim((string) config('backups.dump_binary_path', ''));
        if ($configured !== '') {
            return rtrim($configured, '/\\');
        }

        // Auto-detect Laragon MySQL/MariaDB bin path on Windows when mysqldump is not in inherited PATH.
        if (PHP_OS_FAMILY === 'Windows') {
            $candidates = glob('C:\\laragon\\bin\\mysql\\*\\bin\\mysqldump.exe') ?: [];
            if ($candidates !== []) {
                rsort($candidates);

                return dirname($candidates[0]);
            }
        }

        return '';
    }

    private function binaryExists(string $directory, string $binary): bool
    {
        $suffix = PHP_OS_FAMILY === 'Windows' ? '.exe' : '';
        if ($directory !== '') {
            return is_file($directory.DIRECTORY_SEPARATOR.$binary.$suffix);
        }

        $command = PHP_OS_FAMILY === 'Windows' ? "where {$binary}" : "command -v {$binary}";
        $output = @shell_exec($command);

        return is_string($output) && trim($output) !== '';
    }

    private function removeDirectoryRecursive(string $directory): void
    {
        if (! is_dir($directory)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($iterator as $item) {
            if (! $item instanceof SplFileInfo) {
                continue;
            }

            if ($item->isDir()) {
                @rmdir($item->getPathname());
            } else {
                @unlink($item->getPathname());
            }
        }

        @rmdir($directory);
    }
}
