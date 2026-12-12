<?php

declare(strict_types=1);

namespace App\Domain\Booking;

/**
 * Resultado de evaluar una cancelación. Unión cerrada: `RefundOutcome`, `RescheduleOutcome` o `NoChargeOutcome`
 * (se distingue con `kind()` o con `instanceof`).
 */
interface CancellationOutcome
{
    public function kind(): OutcomeKind;
}
