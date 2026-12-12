<?php

declare(strict_types=1);

namespace App\Application\ReadModels\Panels;

use App\Domain\Booking\BookingStatus;
use App\Domain\Shared\Money;
use DateTimeImmutable;

/** Lado de lectura del panel del aliado (F4): reservas, estado de cuenta y reseñas. La autorización la deciden los casos de uso. */
interface AllyPanelReader
{
    public function findByUserId(string $userId): ?AllySummary;

    public function findById(string $allyId): ?AllySummary;

    /**
     * Reservas del aliado en esos estados que terminan después de `$endsAfter` y empiezan antes de `$startsBefore` (cada límite es
     * opcional), por inicio ascendente.
     *
     * @param  list<BookingStatus>  $statuses
     * @return list<AllyBookingItem>
     */
    public function bookings(string $allyId, array $statuses, ?DateTimeImmutable $endsAfter = null, ?DateTimeImmutable $startsBefore = null): array;

    /**
     * Historial del aliado (cualquier estado) sin las reservas `$excluding`, por inicio descendente, hasta `$limit`.
     *
     * @param  list<string>  $excluding  Ids que ya se muestran en otra pestaña de la bandeja.
     * @return list<AllyBookingItem>
     */
    public function bookingHistory(string $allyId, array $excluding, int $limit): array;

    /**
     * Reservas pagadas (`confirmed`, `completed`, `settled`), por inicio descendente; con `$range`, solo las que empiezan en él.
     *
     * @return list<EarningBooking>
     */
    public function paidBookings(string $allyId, ?DateRange $range = null): array;

    /**
     * Cargos al aliado por cancelar, los más recientes primero.
     *
     * @return list<AllyCharge>
     */
    public function charges(string $allyId): array;

    /**
     * Liquidaciones recibidas (con `$range`, solo las pagadas en él), la más reciente primero.
     *
     * @return list<AllyPayoutRow>
     */
    public function payouts(string $allyId, ?DateRange $range = null): array;

    /** Σ de lo que le toca al aliado de las reservas realizadas (`completed_at`) en el periodo. */
    public function completedEarnings(string $allyId, DateRange $range): Money;

    /**
     * Reseñas del aliado (visibles y ocultas), las más recientes primero.
     *
     * @return Page<AllyReviewRow>
     */
    public function reviews(string $allyId, ?int $rating, PageRequest $page): Page;

    public function reviewSummary(string $allyId): ReviewSummary;
}
