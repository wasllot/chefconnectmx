<?php

declare(strict_types=1);

namespace App\Application\ReadModels\Panels;

use DateTimeImmutable;

/**
 * Lado de lectura del panel de administración (F4): agregados del tablero, series, tablas paginadas y línea de tiempo.
 * Ninguna operación modifica nada; la autorización la deciden los casos de uso de `UseCases\Panels\Admin`.
 */
interface AdminPanelReader
{
    /**
     * Reservas con `paid_at` dentro del periodo.
     *
     * @return list<PaidBooking>
     */
    public function paidIn(DateRange $range): array;

    public function activity(DateRange $range): ActivityTotals;

    public function supply(): SupplySnapshot;

    /**
     * Los hechos de una métrica dentro del periodo (sin agrupar: el caso de uso los agrupa en hora local).
     *
     * @return list<TimedValue>
     */
    public function series(SeriesMetric $metric, DateRange $range): array;

    /** @return Page<AdminBookingRow> */
    public function bookings(TableFilters $filters, PageRequest $page): Page;

    /** @return Page<AdminAllyRow> */
    public function allies(TableFilters $filters, PageRequest $page): Page;

    /** @return Page<AdminUserRow> */
    public function users(TableFilters $filters, PageRequest $page): Page;

    /** @return Page<AdminRefundRow> */
    public function refunds(TableFilters $filters, PageRequest $page): Page;

    /** @return Page<AdminPayoutRow> */
    public function payouts(TableFilters $filters, PageRequest $page): Page;

    /** @return Page<AdminClaimRow> */
    public function claims(TableFilters $filters, PageRequest $page): Page;

    /** @return Page<AdminReviewRow> */
    public function reviews(TableFilters $filters, PageRequest $page): Page;

    /** @return Page<AuditRow> */
    public function audit(TableFilters $filters, PageRequest $page): Page;

    /** Línea de tiempo de la reserva con ese folio (o UUID); `null` si no existe. */
    public function timeline(string $reference): ?BookingTimeline;

    /**
     * Reservas `confirmed` sin `attendance_confirmed_at` que empiezan a más tardar en `$startsUntil` y aún no terminan
     * (`ends_at > $endsAfter`), por inicio ascendente.
     *
     * @return list<UnconfirmedAttendance>
     */
    public function unconfirmedAttendance(DateTimeImmutable $startsUntil, DateTimeImmutable $endsAfter): array;
}
