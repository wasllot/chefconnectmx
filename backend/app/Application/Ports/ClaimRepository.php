<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Application\Ports\Risk\NewClaimEvidence;
use App\Domain\Booking\ClaimSettlement;
use DateTimeImmutable;

interface ClaimRepository
{
    public function create(NewClaim $claim): ClaimRecord;

    public function findById(string $id): ?ClaimRecord;

    /** Como `findById`, con candado de fila (dentro de una transacción). */
    public function lockById(string $id): ?ClaimRecord;

    /**
     * Cierra la reclamación (pasa a `resolved`) con la resolución del administrador y, si la hay, el resultado tipificado y el
     * reembolso que generó.
     */
    public function resolve(
        string $id,
        string $resolution,
        string $resolvedBy,
        DateTimeImmutable $resolvedAt,
        ?ClaimSettlement $settlement = null,
        ?string $refundId = null,
    ): void;

    /** Guarda la versión del aliado. */
    public function recordAllyResponse(string $id, string $response, DateTimeImmutable $respondedAt): void;

    /** Registra un archivo de evidencia (ya guardado en el disco privado). */
    public function addEvidence(NewClaimEvidence $evidence): void;

    /**
     * De estas reservas, cuáles tienen una reclamación abierta (retiene el pago al aliado).
     * Devuelve un conjunto con los ids como CLAVE (`['id-1' => true]`): se consulta con `isset($set[$id])`.
     *
     * @param  list<string>  $bookingIds
     * @return array<string, true>
     */
    public function openBookingIds(array $bookingIds): array;
}
