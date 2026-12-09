<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Verifies production readiness security and continuity checklist (CA-10-05 / R-CONT-01).
 */
final class ProductionCheckCommand extends Command
{
    protected $signature = 'app:production-check {--strict : Falla con código de salida distinto de cero si hay advertencias de producción}';

    protected $description = 'Verifica el checklist de seguridad, base de datos, sesiones, colas y 2FA antes de operar en producción.';

    public function handle(): int
    {
        $strict = (bool) $this->option('strict');
        $checks = [];

        $checks[] = [
            'check' => 'APP_KEY configurado',
            'ok' => is_string(config('app.key')) && trim((string) config('app.key')) !== '',
            'detail' => 'Requerido para cifrado 2FA y credenciales PSE/SUNAT.',
        ];

        $checks[] = [
            'check' => 'APP_DEBUG desactivado en producción',
            'ok' => ! app()->isProduction() || ! (bool) config('app.debug'),
            'detail' => app()->isProduction() ? 'APP_DEBUG debe ser false.' : 'Entorno actual: '.app()->environment(),
        ];

        $appUrl = (string) config('app.url', '');
        $checks[] = [
            'check' => 'HTTPS en APP_URL (producción)',
            'ok' => ! app()->isProduction() || str_starts_with($appUrl, 'https://'),
            'detail' => "APP_URL={$appUrl}",
        ];

        $checks[] = [
            'check' => 'SESSION_DRIVER=database',
            'ok' => config('session.driver') === 'database',
            'detail' => 'Driver actual: '.(string) config('session.driver'),
        ];

        $dbOk = false;
        $dbDetail = 'Sin conexión';
        try {
            $stmt = DB::connection()->getPdo()->query('SELECT VERSION()');
            $version = $stmt !== false ? (string) $stmt->fetchColumn() : 'N/D';
            $dbOk = true;
            $dbDetail = DB::connection()->getDriverName().' / '.$version;
        } catch (\Throwable $e) {
            $dbDetail = $e->getMessage();
        }
        $checks[] = [
            'check' => 'Conexión BD activa (MySQL 8.4+ / MariaDB 10.11+)',
            'ok' => $dbOk,
            'detail' => $dbDetail,
        ];

        $adminsWithout2fa = User::query()
            ->role(UserRole::GeneralAdmin->value)
            ->where('is_active', true)
            ->whereNull('two_factor_confirmed_at')
            ->count();

        $checks[] = [
            'check' => '2FA confirmado en Administradores Generales',
            'ok' => ! app()->isProduction() || $adminsWithout2fa === 0,
            'detail' => $adminsWithout2fa === 0 ? 'Todos con 2FA confirmado.' : "{$adminsWithout2fa} admin(s) sin 2FA confirmado.",
        ];

        $requiredExts = ['bcmath', 'gd', 'openssl', 'xml', 'curl', 'zip'];
        $missingExts = array_values(array_filter($requiredExts, static fn (string $ext): bool => ! extension_loaded($ext)));
        $checks[] = [
            'check' => 'Extensiones PHP requeridas',
            'ok' => $missingExts === [],
            'detail' => $missingExts === [] ? implode(', ', $requiredExts) : 'Faltan: '.implode(', ', $missingExts),
        ];

        $failed = 0;
        $rows = [];
        foreach ($checks as $item) {
            if (! $item['ok']) {
                $failed++;
            }
            $rows[] = [
                $item['ok'] ? 'OK' : 'ATENCIÓN',
                $item['check'],
                $item['detail'],
            ];
        }

        $this->table(['Estado', 'Verificación', 'Detalle'], $rows);

        if ($failed > 0 && $strict) {
            $this->error("Se detectaron {$failed} verificación(es) pendientes en modo estricto.");

            return self::FAILURE;
        }

        $this->info($failed === 0 ? 'Checklist de producción 100% conforme.' : "Checklist finalizado con {$failed} observación(es).");

        return self::SUCCESS;
    }
}
