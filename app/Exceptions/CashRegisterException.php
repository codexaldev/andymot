<?php

declare(strict_types=1);

namespace App\Exceptions;

use DomainException;

final class CashRegisterException extends DomainException
{
    public static function noOpenRegister(): self
    {
        return new self('No hay una caja abierta en la sucursal activa. Abre caja antes de registrar cobros o egresos en efectivo.');
    }

    public static function alreadyOpen(string $registerCode): self
    {
        return new self("La sucursal ya tiene la caja {$registerCode} abierta. Ciérrala antes de abrir un nuevo turno.");
    }

    public static function registerClosed(string $registerCode): self
    {
        return new self("La caja {$registerCode} se encuentra cerrada y no admite nuevos movimientos ni cierre repetido.");
    }

    public static function insufficientCashBalance(string $available, string $requested): self
    {
        return new self("El saldo disponible en caja (S/ {$available}) es insuficiente para el egreso solicitado (S/ {$requested}).");
    }

    public static function immutableMovement(int $movementId): self
    {
        return new self("El movimiento de caja #{$movementId} es inmutable y no puede editarse ni eliminarse físicamente.");
    }

    public static function crossBranchAccess(): self
    {
        return new self('No tienes permiso para operar una caja perteneciente a otra sucursal.');
    }
}
