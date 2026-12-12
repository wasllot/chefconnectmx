<?php

declare(strict_types=1);

namespace App\Application\UseCases\Panels\Ally;

/** En qué va el pago al aliado de una reserva pagada. */
enum PayoutStatus: string
{
    /** El servicio aún no se realiza. */
    case Scheduled = 'scheduled';
    /** Realizado: corre el plazo de `payoutDelayHours` antes de liquidar. */
    case Waiting = 'waiting';
    /** Hay una reclamación abierta: el pago queda en pausa. */
    case InReview = 'in_review';
    /** Ya procede la liquidación. */
    case Due = 'due';
    /** Liquidado. */
    case Paid = 'paid';
}
