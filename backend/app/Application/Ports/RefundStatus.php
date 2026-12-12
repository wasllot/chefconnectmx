<?php

declare(strict_types=1);

namespace App\Application\Ports;

/** Estado de un reembolso: pendiente de ejecutar por el administrador, ejecutado en la pasarela, o fallido. */
enum RefundStatus: string
{
    case Pending = 'pending';
    case Executed = 'executed';
    case Failed = 'failed';
}
