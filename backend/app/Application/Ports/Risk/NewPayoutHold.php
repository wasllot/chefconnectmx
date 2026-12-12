<?php

declare(strict_types=1);

namespace App\Application\Ports\Risk;

use App\Domain\Risk\PayoutHoldKind;
use DateTimeImmutable;

/** Retención de pagos nueva. `heldUntil = null` = hasta que el administrador la libere. */
final readonly class NewPayoutHold
{
    /**
     * @param  array<string, mixed>  $detail
     */
    public function __construct(
        public string $id,
        public string $allyId,
        public PayoutHoldKind $kind,
        public ?DateTimeImmutable $heldUntil,
        public array $detail,
    ) {}
}
