<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Backup\BackupService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class BackupController extends Controller
{
    public function __construct(
        private readonly BackupService $backupService,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! $actor->can('backups.manage')) {
            abort(403, 'Solo el Administrador General puede gestionar los respaldos del sistema.');
        }

        return Inertia::render('settings/backups', [
            'backups' => $this->backupService->listBackups(),
            'policy' => [
                'disk' => (string) config('backups.disk', 'backups'),
                'retention_days' => (int) config('backups.retention_days', 14),
                'max_backups' => (int) config('backups.max_backups', 30),
                'database_driver' => (string) config('database.connections.'.config('database.default').'.driver', 'mysql'),
                'schedule_time' => '02:00 (America/Lima)',
            ],
        ]);
    }

    public function run(Request $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! $actor->can('backups.manage')) {
            abort(403, 'Solo el Administrador General puede ejecutar respaldos manuales.');
        }

        $result = $this->backupService->runFullBackup($actor);

        return redirect()
            ->route('settings.backups.index')
            ->with('success', sprintf(
                'Respaldo completo generado correctamente: %s (%s KB).',
                $result['filename'],
                number_format($result['size_bytes'] / 1024, 2, '.', ''),
            ));
    }
}
