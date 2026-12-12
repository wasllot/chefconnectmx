<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use DateTimeImmutable;

/** Fuerza mayor: sin reembolso, reprogramación sin costo dentro del plazo. */
final readonly class RescheduleOutcome implements CancellationOutcome
{
    public function __construct(public DateTimeImmutable $rescheduleUntil) {}

    public function kind(): OutcomeKind
    {
        return OutcomeKind::Reschedule;
    }
}
