<?php

declare(strict_types=1);

namespace App\Application\ReadModels\Risk;

/** Estado de entrega de un correo de la bandeja de salida (M-07). */
enum EmailDeliveryStatus: string
{
    /** Aún no sale (primer intento en cola o esperando el siguiente reintento). */
    case Pending = 'pending';
    case Sent = 'sent';
    /** Agotó los intentos: el administrador puede reenviarlo. */
    case Failed = 'failed';
}
