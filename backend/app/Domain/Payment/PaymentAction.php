<?php

declare(strict_types=1);

namespace App\Domain\Payment;

/** Qué hacer con un pago reportado por la pasarela (ver `PaymentDecision`). */
enum PaymentAction: string
{
    /** Confirmar la reserva (pago aprobado, monto exacto, reserva aceptada). */
    case Confirm = 'confirm';
    /** No hacer nada (ver `PaymentIgnoreReason`). */
    case Ignore = 'ignore';
    /** Registrar una anomalía para revisión manual (ver `PaymentAnomaly`). */
    case Flag = 'flag';
}
