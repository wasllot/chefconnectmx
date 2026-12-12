<?php

declare(strict_types=1);

namespace App\Application\Ports\Risk;

use App\Domain\Risk\PayoutHoldKind;
use DateTimeImmutable;

/** Retención de pagos registrada (liberada o no). */
final readonly class PayoutHoldRecord
{
    public function __construct(
        public string $id,
        public string $allyId,
        public PayoutHoldKind $kind,
        public ?DateTimeImmutable $heldUntil,
        public ?DateTimeImmutable $releasedAt,
    ) {}
}
