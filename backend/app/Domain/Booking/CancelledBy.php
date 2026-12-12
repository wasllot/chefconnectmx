<?php

declare(strict_types=1);

namespace App\Domain\Booking;

/**
 * Quién cancela (`CancellationParty` del TS): de esa parte depende el reembolso y quién absorbe la comisión de la
 * pasarela. Se usa también como valor de `BookingProps::$cancelledBy`.
 */
enum CancelledBy: string
{
    case Diner = 'diner';
    case Ally = 'ally';
}
