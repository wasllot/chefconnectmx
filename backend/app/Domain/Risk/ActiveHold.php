<?php

declare(strict_types=1);

namespace App\Domain\Risk;

use DateTimeImmutable;

/** Retención de pagos registrada y no liberada por el administrador. `heldUntil = null` = hasta revisión. */
final readonly class ActiveHold
{
    public function __construct(
        public string $id,
        public PayoutHoldKind $kind,
        public ?DateTimeImmutable $heldUntil,
        public DateTimeImmutable $createdAt,
    ) {}

    /** ¿Sigue reteniendo en ese momento? */
    public function isInForce(DateTimeImmutable $now): bool
    {
        return $this->heldUntil === null || $this->heldUntil > $now;
    }
}
