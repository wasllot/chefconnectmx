<?php

declare(strict_types=1);

namespace App\Application\UseCases\Panels\Ally;

use App\Application\ReadModels\Panels\EarningBooking;
use DateTimeImmutable;

/** Renglón del estado de cuenta: la reserva, en qué va su pago y cuándo se espera. */
final readonly class EarningItem
{
    public function __construct(
        public EarningBooking $booking,
        public PayoutStatus $payoutStatus,
        /** Fin del servicio + `payoutDelayHours`; `null` si ya se liquidó. */
        public ?DateTimeImmutable $estimatedPayoutAt,
    ) {}
}
