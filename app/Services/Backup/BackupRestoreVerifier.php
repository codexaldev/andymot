<?php

declare(strict_types=1);

namespace App\Services\Backup;

use Illuminate\Support\Str;
use PDO;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;
use Symfony\Component\Process\Process;
use ZipArchive;

/**
 * Verifies a full backup ZIP by restoring the SQL dump into an isolated temporary database
 * and extracting private/public files into a temporary directory with SHA-256 verification (R-CONT-01 / CA-08B-03).
 *
 * Never mutates the active production or local database nor production storage directories.
 */
final readonly class BackupRestoreVerifier
{
    public function __construct(
        private BackupService $backupService,
    ) {}

    /**
     * @return array{
     *     zip_path: string,
     *     temp_database: string,
     *     temp_directory: string,
     *     restored_tables_count: int,
     *     restored_migrations_count: int,
     *     verified_files_count: int,
     *     verified_private_files_count: int,
     *     cleaned_up: bool
     * }
     */
    public function verify(string $zipPath, ?string $connectionName = null, bool $keepTemp = false): array
    {
        if (! is_file($zipPath)) {
            throw new RuntimeException("El archivo de respaldo no existe: {$zipPath}");
        }

        $resolvedConnection = $connectionName ?? (string) config('database.default', 'mysql');

        /** @var array<string, mixed>|null $connConfig */
        $connConfig = config("database.connections.{$resolvedConnection}");
        if (! is_array($connConfig)) {
            throw new RuntimeException("Conexión de base de datos no configurada: {$resolvedConnection}");
        }

        $driver = (string) ($connConfig['driver'] ?? '');
        if (! in_array($driver, ['mysql', 'mariadb'], true)) {
            throw new RuntimeException("Solo se admite verificación de restauración en mysql o mariadb (actual: {$driver}).");
        }

        $suffix = strtolower(Str::random(8));
        $baseDbName = preg_replace('/[^a-zA-Z0-9_]/', '_', (string) ($connConfig['database'] ?? 'codexal')) ?? 'codexal';
        $tempDatabase = substr($baseDbName, 0, 32).'_restore_test_'.$suffix;

        $tempRoot = rtrim((string) config('backups.restore_temp_root', storage_path('app/restore-verify')), '/\\');
        $tempDir = $tempRoot.DIRECTORY_SEPARATOR.'verify-'.$suffix;

        if (! @mkdir($tempDir, 0700, true) && ! is_dir($tempDir)) {
            throw new RuntimeException("No se pudo crear el directorio temporal de verificación: {$tempDir}");
        }

        $databaseCreated = false;
        $credentialsFile = null;
        $pdo = $this->createIsolatedPdo($connConfig);

        try {
            $zip = new ZipArchive;
            if ($zip->open($zipPath) !== true) {
                throw new RuntimeException("El archivo ZIP está corrupto o no puede abrirse: {$zipPath}");
            }

            if (! $zip->extractTo($tempDir)) {
                $zip->close();
                throw new RuntimeException('No se pudo extraer el contenido del archivo ZIP de respaldo.');
            }
            $zip->close();

            $manifestPath = $tempDir.DIRECTORY_SEPARATOR.'manifest.json';
            if (! is_file($manifestPath)) {
                throw new RuntimeException('El archivo ZIP de respaldo no contiene manifest.json.');
            }

            $manifestRaw = file_get_contents($manifestPath);
            $manifest = is_string($manifestRaw) ? json_decode($manifestRaw, true) : null;
            if (! is_array($manifest) || ! is_array($manifest['files'] ?? null)) {
                throw new RuntimeException('El archivo manifest.json del respaldo es inválido.');
            }

            $verifiedFiles = 0;
            $verifiedPrivateFiles = 0;

            foreach ($manifest['files'] as $entryPath => $meta) {
                if (! is_string($entryPath) || ! is_array($meta)) {
                    continue;
                }

                // Prevent path traversal attacks from tampered archives.
                if (str_contains($entryPath, '..') || str_starts_with($entryPath, '/')) {
                    throw new RuntimeException("Ruta insegura detectada en manifest.json: {$entryPath}");
                }

                $extractedFile = $tempDir.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $entryPath);
                if (! is_file($extractedFile)) {
                    throw new RuntimeException("Archivo faltante tras la extracción del respaldo: {$entryPath}");
                }

                $actualHash = (string) hash_file('sha256', $extractedFile);
                $expectedHash = (string) ($meta['sha256'] ?? '');
                if ($expectedHash === '' || ! hash_equals($expectedHash, $actualHash)) {
                    throw new RuntimeException("Fallo de integridad SHA-256 en el archivo restaurado: {$entryPath}");
                }

                $verifiedFiles++;
                if (str_starts_with($entryPath, 'files/private/')) {
                    $verifiedPrivateFiles++;
                }
            }

            $dumpEntry = is_array($manifest['database'] ?? null)
                ? (string) ($manifest['database']['dump_entry'] ?? '')
                : '';

            if ($dumpEntry === '') {
                throw new RuntimeException('El manifiesto no declara la ruta del volcado SQL.');
            }

            $sqlFilePath = $tempDir.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $dumpEntry);
            if (! is_file($sqlFilePath)) {
                throw new RuntimeException("No se encontró el volcado SQL extraído: {$dumpEntry}");
            }

            // Create isolated temporary database using standard SQL compatible with MySQL 8.4 & MariaDB 10.11+.
            $pdo->exec("CREATE DATABASE `{$tempDatabase}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            $databaseCreated = true;

            $credentialsFile = $this->writeTemporaryCredentialsFile($connConfig, $tempDir);
            $this->importSqlIntoDatabase($connConfig, $driver, $tempDatabase, $sqlFilePath, $credentialsFile);

            $tablesStmt = $pdo->prepare('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = ?');
            $tablesStmt->execute([$tempDatabase]);
            $tables = $tablesStmt->fetchAll(PDO::FETCH_COLUMN);

            $restoredTablesCount = count($tables);
            if ($restoredTablesCount === 0) {
                throw new RuntimeException('La base de datos temporal restaurada no contiene ninguna tabla.');
            }

            $migrationsStmt = $pdo->query("SELECT COUNT(*) FROM `{$tempDatabase}`.`migrations`");
            $rawMigrationsCount = $migrationsStmt !== false ? $migrationsStmt->fetchColumn() : 0;
            $restoredMigrationsCount = is_numeric($rawMigrationsCount) ? (int) $rawMigrationsCount : 0;

            if ($restoredMigrationsCount === 0) {
                throw new RuntimeException('La tabla migrations restaurada está vacía; el volcado SQL podría estar incompleto.');
            }

            return [
                'zip_path' => $zipPath,
                'temp_database' => $tempDatabase,
                'temp_directory' => $tempDir,
                'restored_tables_count' => $restoredTablesCount,
                'restored_migrations_count' => $restoredMigrationsCount,
                'verified_files_count' => $verifiedFiles,
                'verified_private_files_count' => $verifiedPrivateFiles,
                'cleaned_up' => ! $keepTemp,
            ];
        } finally {
            if ($credentialsFile !== null && is_file($credentialsFile)) {
                @unlink($credentialsFile);
            }

            if (! $keepTemp) {
                if ($databaseCreated) {
                    $pdo->exec("DROP DATABASE IF EXISTS `{$tempDatabase}`");
                }

                $this->removeDirectoryRecursive($tempDir);
            }
        }
    }

    /**
     * Opens an isolated PDO handle so DDL (CREATE/DROP DATABASE) never commits an active application transaction.
     *
     * @param  array<string, mixed>  $connConfig
     */
    private function createIsolatedPdo(array $connConfig): PDO
    {
        $host = (string) ($connConfig['host'] ?? '127.0.0.1');
        $port = (int) ($connConfig['port'] ?? 3306);
        $charset = (string) ($connConfig['charset'] ?? 'utf8mb4');
        $socket = (string) ($connConfig['unix_socket'] ?? '');
        $username = (string) ($connConfig['username'] ?? '');
        $password = (string) ($connConfig['password'] ?? '');

        $dsn = $socket !== ''
            ? "mysql:unix_socket={$socket};charset={$charset}"
            : "mysql:host={$host};port={$port};charset={$charset}";

        return new PDO($dsn, $username, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
    }

    /**
     * @param  array<string, mixed>  $connConfig
     */
    private function writeTemporaryCredentialsFile(array $connConfig, string $tempDir): string
    {
        $path = $tempDir.DIRECTORY_SEPARATOR.'client-'.Str::random(8).'.cnf';
        $host = (string) ($connConfig['host'] ?? '127.0.0.1');
        $port = (int) ($connConfig['port'] ?? 3306);
        $user = (string) ($connConfig['username'] ?? '');
        $password = (string) ($connConfig['password'] ?? '');

        $lines = [
            '[client]',
            'host='.addcslashes($host, '\\"'),
            'port='.$port,
            'user="'.$this->escapeCnfValue($user).'"',
            'password="'.$this->escapeCnfValue($password).'"',
        ];

        $socket = (string) ($connConfig['unix_socket'] ?? '');
        if ($socket !== '') {
            $lines[] = 'socket="'.$this->escapeCnfValue($socket).'"';
        }

        file_put_contents($path, implode("\n", $lines)."\n");
        @chmod($path, 0600);

        return $path;
    }

    /**
     * @param  array<string, mixed>  $connConfig
     */
    private function importSqlIntoDatabase(
        array $connConfig,
        string $driver,
        string $tempDatabase,
        string $sqlFilePath,
        string $credentialsFile,
    ): void {
        $mysqlBinary = $this->resolveMysqlClientBinary($driver);
        $timeout = max(60, (int) config('backups.dump_timeout_seconds', 300));
        $charset = (string) ($connConfig['charset'] ?? 'utf8mb4');

        $stream = fopen($sqlFilePath, 'rb');
        if ($stream === false) {
            throw new RuntimeException("No se pudo abrir el archivo SQL para restauración: {$sqlFilePath}");
        }

        try {
            $process = new Process([
                $mysqlBinary,
                "--defaults-extra-file={$credentialsFile}",
                "--default-character-set={$charset}",
                $tempDatabase,
            ]);
            $process->setTimeout($timeout);
            $process->setInput($stream);
            $process->run();

            if (! $process->isSuccessful()) {
                $error = trim($process->getErrorOutput()) ?: trim($process->getOutput());
                throw new RuntimeException('Falló la restauración SQL en la base de datos temporal: '.Str::limit($error, 400));
            }
        } finally {
            fclose($stream);
        }
    }

    private function resolveMysqlClientBinary(string $driver): string
    {
        $configured = trim((string) config('backups.mysql_binary', ''));
        if ($configured !== '') {
            return $configured;
        }

        $binDir = $this->backupService->resolveDumpBinaryDirectory();
        $suffix = PHP_OS_FAMILY === 'Windows' ? '.exe' : '';
        $preferred = $driver === 'mariadb' ? ['mariadb', 'mysql'] : ['mysql', 'mariadb'];

        foreach ($preferred as $name) {
            if ($binDir !== '') {
                $candidate = $binDir.DIRECTORY_SEPARATOR.$name.$suffix;
                if (is_file($candidate)) {
                    return $candidate;
                }
            }
        }

        return 'mysql';
    }

    private function escapeCnfValue(string $value): string
    {
        return str_replace(['\\', '"'], ['\\\\', '\\"'], $value);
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
