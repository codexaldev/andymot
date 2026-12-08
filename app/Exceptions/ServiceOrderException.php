<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Enums\ServiceOrderStatus;
use DomainException;

final class ServiceOrderException extends DomainException
{
    public static function invalidTransition(ServiceOrderStatus $from, ServiceOrderStatus $to): self
    {
        return new self("Transición de estado no permitida: no se puede pasar de '{$from->value}' a '{$to->value}'.");
    }

    public static function reasonRequired(ServiceOrderStatus $to): self
    {
        return new self("Debes indicar un motivo obligatorio para cambiar la orden al estado '{$to->value}'.");
    }

    public static function terminalOrderCannotBeEdited(ServiceOrderStatus $status): self
    {
        return new self("La orden en estado '{$status->value}' ya está cerrada y no admite ediciones.");
    }

    public static function immutableStatusLog(): self
    {
        return new self('La bitácora de estados de la orden de servicio es inmutable y no puede editarse ni eliminarse.');
    }

    public static function crossBranchMechanic(): self
    {
        return new self('El mecánico líder seleccionado no pertenece a la sucursal activa o está inactivo.');
    }

    public static function inactiveClientOrVehicle(string $entity): self
    {
        return new self("No se puede registrar la orden porque el {$entity} seleccionado no está activo o fue anonimizado.");
    }

    public static function photoLimitExceeded(int $maxCount): self
    {
        return new self("Cada orden de servicio admite un máximo de {$maxCount} fotografías de inspección.");
    }
}
