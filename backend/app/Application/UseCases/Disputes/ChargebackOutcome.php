<?php

declare(strict_types=1);

namespace App\Application\UseCases\Disputes;

/** Qué pasó con una notificación de contracargo. El valor viaja en la respuesta HTTP del webhook. */
enum ChargebackOutcome: string
{
    /** Contracargo nuevo sobre un pago conocido: se registró y se retuvo el pago al aliado. */
    case Opened = 'opened';
    /** Contracargo ya registrado: se actualizó lo que reporta la pasarela. */
    case Updated = 'updated';
    /** El mismo evento ya se había procesado. */
    case Duplicate = 'duplicate';
    /** Contracargo sobre un pago que no conocemos: se registró como anomalía para revisión. */
    case Unmatched = 'unmatched';
    /** La notificación no era de un contracargo. */
    case Ignored = 'ignored';
}
