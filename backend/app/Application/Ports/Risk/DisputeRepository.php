<?php

declare(strict_types=1);

namespace App\Application\Ports\Risk;

use App\Domain\Risk\DisputeStatus;
use DateTimeImmutable;

/** Contracargos (M-04). Participa en la transacción de `UnitOfWork` (`Repositories::$disputes`). */
interface DisputeRepository
{
    /** El pago que la pasarela identifica con ese id, o `null` si no es nuestro. */
    public function findPayment(string $provider, string $providerPaymentId): ?PaymentRef;

    public function findByProviderId(string $provider, string $providerDisputeId): ?DisputeRecord;

    /** Con candado de fila (dentro de una transacción). */
    public function lockById(string $id): ?DisputeRecord;

    public function create(NewDispute $dispute): void;

    /**
     * Actualiza lo que reporta la pasarela de un contracargo ya registrado.
     *
     * @param  array<string, mixed>  $raw
     */
    public function updateFromProvider(string $id, ?string $providerStatus, array $raw, DateTimeImmutable $now): void;

    /** Cambio de estado decidido por el administrador (marca `submitted_at` o `resolved_at` según el estado). */
    public function changeStatus(string $id, DisputeStatus $status, ?string $note, string $by, DateTimeImmutable $at): void;

    /**
     * De estas reservas, cuáles tienen un contracargo en curso (retiene el pago al aliado). Conjunto con los ids como clave.
     *
     * @param  list<string>  $bookingIds
     * @return array<string, true>
     */
    public function activeBookingIds(array $bookingIds): array;
}
