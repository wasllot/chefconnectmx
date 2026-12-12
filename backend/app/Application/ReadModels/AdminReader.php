<?php

declare(strict_types=1);

namespace App\Application\ReadModels;

use App\Application\Ports\ClaimStatus;
use App\Domain\Ally\AllyStatus;
use DateTimeImmutable;

/**
 * Lado de lectura del panel de administración. El orden de cada lista es el del sistema anterior (se indica en cada método).
 */
interface AdminReader
{
    /** Contadores del tablero; `$payoutDelayHours` es `BusinessRules::$payoutDelayHours`. */
    public function counts(DateTimeImmutable $now, int $payoutDelayHours): AdminCounts;

    /**
     * Solicitudes de alta en esos estatus, las más antiguas primero.
     *
     * @param  list<AllyStatus>  $statuses
     * @return list<AllyApplicationView>
     */
    public function listApplications(array $statuses): array;

    /**
     * Todos los aliados, por nombre.
     *
     * @return list<AllyAdminRow>
     */
    public function listAllies(): array;

    /**
     * Reembolsos pendientes de ejecutar, los más antiguos primero.
     *
     * @return list<RefundView>
     */
    public function listPendingRefunds(): array;

    /**
     * Pagos con anomalía, los más antiguos primero.
     *
     * @return list<PaymentAnomalyView>
     */
    public function listPaymentAnomalies(): array;

    /**
     * Reclamaciones en ese estado: las abiertas, las más antiguas primero; las resueltas, las más recientes primero.
     *
     * @return list<ClaimView>
     */
    public function listClaims(ClaimStatus $status): array;

    /**
     * Pagos que ya proceden por aliado: reservas `completed` cuyo servicio terminó hace `$payoutDelayHours` o más y sin
     * reclamación abierta (dentro de cada grupo, por hora de término ascendente).
     *
     * @return list<DuePayoutGroup>
     */
    public function listDuePayouts(DateTimeImmutable $now, int $payoutDelayHours): array;

    /**
     * Los últimos pagos registrados, el más reciente primero.
     *
     * @return list<PayoutRow>
     */
    public function listPayouts(int $limit): array;

    /**
     * Las reseñas más recientes (visibles y ocultas), la más reciente primero.
     *
     * @return list<ReviewRow>
     */
    public function listReviews(int $limit): array;

    /** Ubicación de un documento privado por su id; `null` si no existe. */
    public function findDocument(string $id): ?StoredDocument;
}
