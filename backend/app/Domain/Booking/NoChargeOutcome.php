<?php

declare(strict_types=1);

namespace App\Domain\Booking;

/** Se canceló antes de pagar: no hay dinero que mover. */
final readonly class NoChargeOutcome implements CancellationOutcome
{
    public function kind(): OutcomeKind
    {
        return OutcomeKind::NoCharge;
    }
}
