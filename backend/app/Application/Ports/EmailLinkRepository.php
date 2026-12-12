<?php

declare(strict_types=1);

namespace App\Application\Ports;

use DateTimeImmutable;

/** Enlaces de un solo uso que se mandan por correo (verificación de cuenta y recuperación de contraseña). */
interface EmailLinkRepository
{
    public function create(NewEmailLink $link): void;

    /**
     * Canjea el enlace cuyo código tiene ese SHA-256: lo marca como usado si existe, no se ha usado y no ha vencido. Es atómico
     * (dos canjes simultáneos del mismo código: solo uno gana). Null si no se pudo canjear.
     */
    public function consume(string $tokenHash, DateTimeImmutable $now): ?ConsumedEmailLink;

    /** Invalida (marca como usados) los enlaces pendientes de ese tipo de la persona. */
    public function invalidatePending(string $userId, EmailLinkType $type, DateTimeImmutable $at): void;
}
