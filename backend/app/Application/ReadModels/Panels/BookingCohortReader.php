<?php

declare(strict_types=1);

namespace App\Application\ReadModels\Panels;

use App\Domain\Ally\AllyType;

/** Cohortes de reservas y calificaciones de un periodo, de toda la plataforma o acotadas a un aliado o tipo de aliado. */
interface BookingCohortReader
{
    /**
     * Reservas CREADAS en el periodo. Con `$allyId`, solo las de ese aliado; con `$allyType`, solo las de aliados de ese tipo; con
     * `$excludeAllyId`, sin las de ese aliado (para comparar a un aliado contra sus pares).
     *
     * @return list<CohortBooking>
     */
    public function cohort(DateRange $range, ?string $allyId = null, ?AllyType $allyType = null, ?string $excludeAllyId = null): array;

    /** Reseñas creadas en el periodo (solo visibles si `$visibleOnly`), con los mismos filtros que `cohort`. */
    public function ratings(
        DateRange $range,
        ?string $allyId = null,
        ?AllyType $allyType = null,
        ?string $excludeAllyId = null,
        bool $visibleOnly = true,
    ): RatingAggregate;
}
