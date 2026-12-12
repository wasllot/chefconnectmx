<?php

declare(strict_types=1);

namespace App\Domain\Booking;

/** Resultado tipificado con el que el administrador resuelve una reclamación (M-03). */
enum ClaimOutcome: string
{
    /** Se devuelve una parte del pago al comensal. */
    case PartialRefund = 'partial_refund';
    /** Se devuelve todo lo que queda por reembolsar del pago. */
    case FullRefund = 'full_refund';
    /** Crédito para una reserva futura del comensal (no mueve dinero hoy). */
    case Credit = 'credit';
    /** La reclamación no procede: no hay devolución ni cargo. */
    case NoChange = 'no_change';

    /** ¿Este resultado devuelve dinero al comensal (crea un reembolso)? */
    public function refunds(): bool
    {
        return $this === self::PartialRefund || $this === self::FullRefund;
    }
}
