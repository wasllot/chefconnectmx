<?php

declare(strict_types=1);

namespace App\Application\ReadModels;

/** Horario público de un aliado para el formulario de reserva (ventanas, fechas bloqueadas y tope semanal). */
interface AllyAvailabilityReader
{
    /** `null` si el aliado no existe. */
    public function find(string $allyId): ?AllyAvailabilityProfile;
}
