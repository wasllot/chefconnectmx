<?php

declare(strict_types=1);

namespace App\Application\UseCases\Bookings;

/** Qué pasó con una notificación de pago (`WebhookOutcome` del TS). El valor es el que viaja en la respuesta HTTP. */
enum WebhookOutcome: string
{
    /** El pago se aplicó y la reserva quedó pagada y confirmada. */
    case Confirmed = 'confirmed';
    /** Notificación válida que no requiere acción (pago pendiente, rechazado, ya aplicado…). */
    case Ignored = 'ignored';
    /** El mismo evento ya se había procesado. */
    case Duplicate = 'duplicate';
    /** Pago aprobado que no se pudo aplicar; quedó marcado para revisión del administrador. */
    case Flagged = 'flagged';
    /** El pago apunta a un folio que no existe. */
    case UnknownBooking = 'unknown_booking';
}
