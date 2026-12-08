<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Workshop service order lifecycle statuses managed by ServiceOrderStateMachine (CA-06-01).
 */
enum ServiceOrderStatus: string
{
    case Quote = 'quote';
    case Rejected = 'rejected';
    case Received = 'received';
    case InProgress = 'in_progress';
    case WaitingParts = 'waiting_parts';
    case WaitingApproval = 'waiting_approval';
    case Ready = 'ready';
    case Delivered = 'delivered';
    case WithdrawnUnfinished = 'withdrawn_unfinished';
    case Cancelled = 'cancelled';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(
            static fn (self $status): string => $status->value,
            self::cases(),
        );
    }

    /**
     * Statuses representing units currently active on the workshop patio.
     *
     * @return list<string>
     */
    public static function activePatioValues(): array
    {
        return [
            self::Received->value,
            self::InProgress->value,
            self::WaitingParts->value,
            self::WaitingApproval->value,
            self::Ready->value,
        ];
    }

    /**
     * Terminal statuses from which no further transitions or edits are permitted.
     *
     * @return list<string>
     */
    public static function terminalValues(): array
    {
        return [
            self::Rejected->value,
            self::Delivered->value,
            self::WithdrawnUnfinished->value,
            self::Cancelled->value,
        ];
    }

    public function isTerminal(): bool
    {
        return in_array($this->value, self::terminalValues(), true);
    }

    public function requiresCancellationPermission(): bool
    {
        return match ($this) {
            self::Cancelled, self::WithdrawnUnfinished => true,
            default => false,
        };
    }

    public function requiresReason(): bool
    {
        return match ($this) {
            self::Cancelled, self::WithdrawnUnfinished => true,
            default => false,
        };
    }
}
