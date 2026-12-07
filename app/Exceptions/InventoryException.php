<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

final class InventoryException extends RuntimeException
{
    public static function insufficientStock(string $sku, string $available, string $requested): self
    {
        return new self(
            "Stock disponible insuficiente para {$sku}: disponible {$available}, solicitado {$requested}.",
        );
    }

    public static function nonFractionalQuantity(string $sku, string $quantity): self
    {
        return new self(
            "El producto {$sku} no admite cantidades fraccionarias (valor recibido: {$quantity}).",
        );
    }

    public static function nonPositiveQuantity(): self
    {
        return new self('La cantidad del movimiento debe ser mayor a cero.');
    }

    public static function negativeCost(): self
    {
        return new self('El costo unitario no puede ser negativo.');
    }

    public static function periodClosed(string $documentDate, string $closedThrough): self
    {
        return new self(
            "El periodo de inventario se encuentra cerrado hasta {$closedThrough}. No se permiten movimientos con fecha {$documentDate}.",
        );
    }

    public static function invalidReservationTransition(int $reservationId, string $from, string $target): self
    {
        return new self(
            "No se puede cambiar la reserva #{$reservationId} de estado {$from} a {$target}.",
        );
    }

    public static function immutableLedger(): self
    {
        return new self(
            'El Kardex de inventario es estrictamente inmutable y no permite modificaciones ni eliminaciones.',
        );
    }

    public static function crossBranchViolation(): self
    {
        return new self(
            'Operación rechazada: no se permite cruzar sucursales entre registros padre e hijos.',
        );
    }
}
