<?php

declare(strict_types=1);

namespace App\Domain\Booking;

/** Tipo de resultado de evaluar una cancelación (discriminante de `CancellationOutcome`). */
enum OutcomeKind: string
{
    /** Se devuelve dinero (total o parcialmente) o se retiene todo: ver `RefundOutcome`. */
    case Refund = 'refund';
    /** Fuerza mayor: sin reembolso, reprogramación sin costo: ver `RescheduleOutcome`. */
    case Reschedule = 'reschedule';
    /** Se canceló antes de pagar: ver `NoChargeOutcome`. */
    case NoCharge = 'no_charge';
}
