<?php

declare(strict_types=1);

namespace App\Application\UseCases\Moderation;

use App\Domain\Ally\AllyStatus;

/** Decisión del administrador sobre una solicitud de alta (`'approve' | 'reject'` del TS). */
enum ApplicationDecision: string
{
    case Approve = 'approve';
    case Reject = 'reject';

    /** Estatus al que pasa el aliado con esta decisión. */
    public function targetStatus(): AllyStatus
    {
        return $this === self::Approve ? AllyStatus::Approved : AllyStatus::Rejected;
    }
}
