<?php

declare(strict_types=1);

namespace App\Domain\Payment;

/** Por qué se ignora un pago reportado por la pasarela. */
enum PaymentIgnoreReason: string
{
    /** El pago aún no está aprobado (pendiente, rechazado, cancelado…). */
    case NotApproved = 'not_approved';
    /** Es el mismo pago que ya confirmó la reserva (idempotencia). */
    case AlreadyConfirmed = 'already_confirmed';
}
