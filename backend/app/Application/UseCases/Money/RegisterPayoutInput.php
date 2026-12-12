<?php

declare(strict_types=1);

namespace App\Application\UseCases\Money;

use App\Application\Actor;
use DateTimeImmutable;

/** Transferencia manual a un aliado (`RegisterPayoutInput` del TS). */
final readonly class RegisterPayoutInput
{
    /**
     * @param  list<string>  $bookingIds
     * @param  ?DateTimeImmutable  $paidAt  Fecha en que se hizo la transferencia (por omisión, ahora).
     */
    public function __construct(
        public string $allyId,
        public array $bookingIds,
        public string $transferReference,
        public Actor $actor,
        public ?DateTimeImmutable $paidAt = null,
    ) {}
}
