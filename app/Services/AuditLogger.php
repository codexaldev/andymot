<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Centralized audit helper wrapping spatie/laravel-activitylog with strict secret stripping (R-TECH-03).
 */
final class AuditLogger
{
    /** @var list<string> */
    private const array FORBIDDEN_KEYS = [
        'password',
        'current_password',
        'password_confirmation',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'token',
        'secret',
        'app_key',
    ];

    /**
     * @param  array<string, mixed>  $properties
     */
    public function log(
        string $logName,
        string $event,
        string $description,
        ?Model $subject = null,
        ?User $causer = null,
        array $properties = [],
        ?int $branchId = null,
    ): void {
        $sanitized = $this->sanitize($properties);

        $logger = activity($logName)
            ->event($event)
            ->withProperties($sanitized);

        if ($subject instanceof Model) {
            $logger->performedOn($subject);
        }

        if ($causer instanceof User) {
            $logger->causedBy($causer);
        }

        if ($branchId !== null) {
            $logger->tap(static function (ActivityLog $activity) use ($branchId): void {
                $activity->branch_id = $branchId;
            });
        }

        $logger->log($description);
    }

    /**
     * Recursively strips forbidden secret keys before persisting activity properties.
     *
     * @param  array<string, mixed>  $properties
     * @return array<string, mixed>
     */
    private function sanitize(array $properties): array
    {
        $clean = [];

        foreach ($properties as $key => $value) {
            if (in_array(strtolower((string) $key), self::FORBIDDEN_KEYS, true)) {
                continue;
            }

            if (is_array($value)) {
                /** @var array<string, mixed> $nested */
                $nested = $value;
                $clean[$key] = $this->sanitize($nested);
            } else {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }
}
