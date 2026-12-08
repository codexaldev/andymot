<?php

declare(strict_types=1);

namespace App\Services\Workshop;

use App\Enums\ServiceOrderStatus;
use App\Exceptions\ServiceOrderException;

/**
 * Enforces the deterministic Bajaj workshop service order lifecycle (CA-06-01).
 *
 * quote -> (rejected | received) -> in_progress <-> (waiting_parts | waiting_approval) -> ready -> delivered
 * plus withdrawn_unfinished and cancelled (mandatory reason).
 */
final class ServiceOrderStateMachine
{
    /**
     * @return list<ServiceOrderStatus>
     */
    public function allowedTransitions(ServiceOrderStatus $from): array
    {
        return match ($from) {
            ServiceOrderStatus::Quote => [
                ServiceOrderStatus::Received,
                ServiceOrderStatus::Rejected,
                ServiceOrderStatus::Cancelled,
            ],
            ServiceOrderStatus::Received => [
                ServiceOrderStatus::InProgress,
                ServiceOrderStatus::WithdrawnUnfinished,
                ServiceOrderStatus::Cancelled,
            ],
            ServiceOrderStatus::InProgress => [
                ServiceOrderStatus::WaitingParts,
                ServiceOrderStatus::WaitingApproval,
                ServiceOrderStatus::Ready,
                ServiceOrderStatus::WithdrawnUnfinished,
                ServiceOrderStatus::Cancelled,
            ],
            ServiceOrderStatus::WaitingParts => [
                ServiceOrderStatus::InProgress,
                ServiceOrderStatus::WaitingApproval,
                ServiceOrderStatus::WithdrawnUnfinished,
                ServiceOrderStatus::Cancelled,
            ],
            ServiceOrderStatus::WaitingApproval => [
                ServiceOrderStatus::InProgress,
                ServiceOrderStatus::WaitingParts,
                ServiceOrderStatus::WithdrawnUnfinished,
                ServiceOrderStatus::Cancelled,
            ],
            ServiceOrderStatus::Ready => [
                ServiceOrderStatus::Delivered,
                ServiceOrderStatus::InProgress,
                ServiceOrderStatus::WithdrawnUnfinished,
                ServiceOrderStatus::Cancelled,
            ],
            ServiceOrderStatus::Rejected,
            ServiceOrderStatus::Delivered,
            ServiceOrderStatus::WithdrawnUnfinished,
            ServiceOrderStatus::Cancelled => [],
        };
    }

    public function canTransition(ServiceOrderStatus $from, ServiceOrderStatus $to): bool
    {
        if ($from === $to) {
            return false;
        }

        return in_array($to, $this->allowedTransitions($from), true);
    }

    public function assertCanTransition(
        ServiceOrderStatus $from,
        ServiceOrderStatus $to,
        ?string $reason = null,
    ): void {
        if (! $this->canTransition($from, $to)) {
            throw ServiceOrderException::invalidTransition($from, $to);
        }

        if ($to->requiresReason() && trim((string) $reason) === '') {
            throw ServiceOrderException::reasonRequired($to);
        }
    }

    /**
     * @return list<string>
     */
    public function availableTransitionValues(ServiceOrderStatus $from, bool $canCancel): array
    {
        $transitions = array_filter(
            $this->allowedTransitions($from),
            static fn (ServiceOrderStatus $target): bool => $canCancel || ! $target->requiresCancellationPermission(),
        );

        return array_values(array_map(
            static fn (ServiceOrderStatus $target): string => $target->value,
            $transitions,
        ));
    }
}
