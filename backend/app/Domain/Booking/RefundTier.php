<?php

declare(strict_types=1);

namespace App\Domain\Booking;

/** Tramo de reembolso aplicado a una cancelación pagada. */
enum RefundTier: string
{
    case Full = 'full';
    case Partial = 'partial';
    case None = 'none';
    case AllyFault = 'ally_fault';
}
