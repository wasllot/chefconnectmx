<?php

declare(strict_types=1);

namespace App\Domain\Risk;

/** Estado de los pagos a un aliado: libres, retenidos hasta una fecha o bloqueados hasta revisión. */
enum PayoutRiskStatus: string
{
    case Clear = 'clear';
    case Held = 'held';
    case Blocked = 'blocked';
}
