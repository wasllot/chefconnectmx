<?php

declare(strict_types=1);

namespace App\Domain\Risk;

use DateTimeImmutable;

/** Qué provoca un cambio de CLABE: retener el siguiente pago hasta `$holdUntil` y, si rebasa la velocidad, bloquear. */
final readonly class ClabeChangeDecision
{
    public function __construct(
        /** `null` si no es un cambio (primera CLABE o la misma de antes): no se retiene nada. */
        public ?DateTimeImmutable $holdUntil,
        public bool $blockForReview,
        /** Cambios contados en la ventana, incluido este. */
        public int $changesInWindow,
    ) {}
}
