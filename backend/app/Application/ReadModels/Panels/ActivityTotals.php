<?php

declare(strict_types=1);

namespace App\Application\ReadModels\Panels;

use App\Domain\Shared\Money;

/** Lo que ocurrió en un periodo, contado por la fecha de cada hecho (no por la cohorte). */
final readonly class ActivityTotals
{
    public function __construct(
        /** Reservas con `cancelled_at` en el periodo. */
        public int $cancelled,
        /** Reclamaciones creadas en el periodo. */
        public int $claims,
        /** Reservas con `completed_at` en el periodo. */
        public int $completed,
        /** Reembolsos creados en el periodo que no fallaron. */
        public int $refundsCount,
        public Money $refundsAmount,
        /** Reseñas creadas en el periodo (visibles y ocultas). */
        public int $reviews,
        public ?float $averageRating,
    ) {}
}
