<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Domain\Shared\Money;
use DateTimeImmutable;

interface RefundRepository
{
    public function create(NewRefund $refund): RefundRecord;

    public function findById(string $id): ?RefundRecord;

    /**
     * Reembolsos en estado `pending`, los más antiguos primero.
     *
     * @return list<RefundRecord>
     */
    public function findPending(): array;

    /**
     * Cargos a aliados (comisión de pasarela por cancelar) que aún no se descuentan de ninguna liquidación.
     *
     * @return list<UnsettledAllyCharge>
     */
    public function unsettledAllyCharges(string $allyId): array;

    /**
     * Marca esos cargos como descontados en la liquidación `$payoutId`.
     *
     * @param  list<string>  $refundIds
     */
    public function markAllyChargesSettled(array $refundIds, string $payoutId): void;

    /** Suma de los reembolsos ya pedidos (o ejecutados) sobre un pago, para no devolver de más. */
    public function totalRequestedFor(string $paymentId): Money;

    /** Marca el reembolso como ejecutado en la pasarela. */
    public function markExecuted(string $id, string $providerRefundId, string $executedBy, DateTimeImmutable $executedAt): void;
}
