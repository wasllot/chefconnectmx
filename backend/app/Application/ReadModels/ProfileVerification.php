<?php

declare(strict_types=1);

namespace App\Application\ReadModels;

use App\Domain\Ally\VerificationCheck;
use DateTimeImmutable;

/**
 * Qué se verificó de un aliado, para su perfil público (P-02): solo los puntos respaldados por evidencia guardada
 * (`AllyVerification`) y la fecha en que el equipo aprobó su solicitud. Nunca lleva el dato verificado (CURP, RFC, CLABE…).
 */
final readonly class ProfileVerification
{
    /**
     * @param  ?DateTimeImmutable  $reviewedAt  Aprobación de la solicitud (la primera, si se volvió a aprobar).
     * @param  list<VerificationCheck>  $checks
     */
    public function __construct(
        public ?DateTimeImmutable $reviewedAt = null,
        public array $checks = [],
    ) {}
}
