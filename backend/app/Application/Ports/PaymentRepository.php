<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Domain\Payment\PaymentAnomaly;
use App\Domain\Payment\PaymentSnapshot;

interface PaymentRepository
{
    /** Registra o actualiza lo que reporta la pasarela (idempotente por pago: la llave es el id del pago en la pasarela). */
    public function upsert(string $bookingId, PaymentSnapshot $payment, ?PaymentAnomaly $anomaly): StoredPayment;

    /** El pago aprobado (sin anomalías) que confirmó la reserva, si existe. */
    public function findApprovedFor(string $bookingId): ?StoredPayment;

    public function findById(string $id): ?StoredPayment;
}
