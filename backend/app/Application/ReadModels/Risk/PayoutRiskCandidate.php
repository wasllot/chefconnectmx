<?php

declare(strict_types=1);

namespace App\Application\ReadModels\Risk;

use App\Domain\Risk\ActiveHold;
use DateTimeImmutable;

/** Datos crudos del riesgo de pagos de un aliado; el caso de uso los evalúa con `PayoutGate`. */
final readonly class PayoutRiskCandidate
{
    /**
     * @param  list<ActiveHold>  $holds  Retenciones no liberadas.
     */
    public function __construct(
        public string $allyId,
        public string $allyName,
        public ?string $clabeLast4,
        public bool $blocklisted,
        public array $holds,
        /** Cambios de CLABE dentro de la ventana de la regla de velocidad. */
        public int $changesInWindow,
        public ?DateTimeImmutable $lastChangeAt,
    ) {}
}
