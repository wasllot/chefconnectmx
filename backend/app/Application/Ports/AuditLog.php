<?php

declare(strict_types=1);

namespace App\Application\Ports;

/** Bitácora de acciones sensibles (RF-17). */
interface AuditLog
{
    public function record(AuditEntry $entry): void;
}
