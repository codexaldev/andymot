<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use App\Services\AuditLogger;
use App\Services\UserSessionService;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Audited 2FA emergency rescue command for general_admin accounts (R-CONT-01 / R-RBAC-04 / CA-02-03).
 */
final class ResetAdminTwoFactorCommand extends Command
{
    protected $signature = 'admin:reset-2fa
        {email : Correo electrónico del Administrador General}
        {--reason=Rescate administrativo 2FA desde consola : Motivo registrado en bitácora}';

    protected $description = 'Restablece el 2FA de un Administrador General de forma auditada y revoca sus sesiones activas.';

    public function handle(
        AuditLogger $auditLogger,
        UserSessionService $userSessionService,
    ): int {
        $email = Str::lower(trim((string) $this->argument('email')));
        $reason = trim((string) $this->option('reason'));

        $user = User::query()->where('email', $email)->first();

        if (! $user instanceof User) {
            $this->error("No se encontró ningún usuario con el correo {$email}.");

            return self::FAILURE;
        }

        if (! $user->isGeneralAdmin()) {
            $this->error("El usuario {$email} no posee el rol de Administrador General (general_admin).");

            return self::FAILURE;
        }

        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        $revokedSessions = $userSessionService->revokeAllForUser($user);

        $auditLogger->log(
            logName: 'security',
            event: 'two_factor_reset_cli',
            description: "2FA restablecido por comando CLI para {$user->email}.",
            subject: $user,
            causer: null,
            properties: [
                'email' => $user->email,
                'reason' => $reason !== '' ? $reason : 'Rescate administrativo 2FA desde consola',
                'triggered_via' => 'artisan_cli',
                'sessions_revoked' => $revokedSessions,
            ],
        );

        $this->info("2FA restablecido correctamente para {$user->email}. Sesiones revocadas: {$revokedSessions}.");

        return self::SUCCESS;
    }
}
