<?php

declare(strict_types=1);

namespace App\Application\UseCases\Panels\Ally;

use App\Application\ReadModels\Panels\AllyBookingItem;
use App\Application\ReadModels\Panels\AllyPanelReader;
use App\Domain\Booking\BookingStatus;
use App\Domain\Rules\BusinessRules;
use App\Domain\Shared\MexicoTime;
use DateTimeImmutable;

/**
 * Agrupa las reservas activas del aliado como las muestran «Hoy» y la bandeja de solicitudes (A-01, A-02, A-04):
 *
 * - `pending`: solicitadas con plazo de aceptación vigente, por plazo;
 * - `awaitingPayment`: aceptadas que aún no terminan, por plazo de pago;
 * - `upcoming`: confirmadas que aún no terminan (y empiezan antes de `$horizon`, si lo hay) más las **en curso**: ya marcó
 *   «Voy en camino» y no «Terminé», dentro de la ventana del check-in (aunque el planificador ya la haya pasado a `completed`).
 */
final readonly class AllyInbox
{
    /**
     * @param  list<AllyBookingItem>  $pending
     * @param  list<AllyBookingItem>  $awaitingPayment
     * @param  list<AllyBookingItem>  $upcoming
     */
    private function __construct(
        public array $pending,
        public array $awaitingPayment,
        public array $upcoming,
    ) {}

    public static function load(
        AllyPanelReader $panel,
        string $allyId,
        DateTimeImmutable $now,
        BusinessRules $rules,
        ?DateTimeImmutable $horizon = null,
    ): self {
        $closesAfter = $rules->operations->checkInClosesMinutesAfter;
        $bookings = $panel->bookings(
            $allyId,
            [BookingStatus::Requested, BookingStatus::Accepted, BookingStatus::Confirmed, BookingStatus::Completed],
            MexicoTime::addMinutes($now, -$closesAfter),
        );

        $pending = array_values(array_filter($bookings, static fn (AllyBookingItem $b): bool => $b->status === BookingStatus::Requested && $b->acceptanceDeadline > $now));
        usort($pending, static fn (AllyBookingItem $a, AllyBookingItem $b): int => [$a->acceptanceDeadline, $a->folio] <=> [$b->acceptanceDeadline, $b->folio]);

        $awaiting = array_values(array_filter($bookings, static fn (AllyBookingItem $b): bool => $b->status === BookingStatus::Accepted && $b->endsAt > $now));
        usort($awaiting, static fn (AllyBookingItem $a, AllyBookingItem $b): int => [$a->paymentDeadline ?? $a->startsAt, $a->folio] <=> [$b->paymentDeadline ?? $b->startsAt, $b->folio]);

        $upcoming = array_values(array_filter($bookings, static function (AllyBookingItem $b) use ($now, $horizon): bool {
            $inProgress = ($b->status === BookingStatus::Confirmed || $b->status === BookingStatus::Completed)
                && $b->onTheWayAt !== null && $b->finishedAt === null;
            $ahead = $b->status === BookingStatus::Confirmed && $b->endsAt > $now && ($horizon === null || $b->startsAt < $horizon);

            return $inProgress || $ahead;
        }));
        usort($upcoming, static fn (AllyBookingItem $a, AllyBookingItem $b): int => [$a->startsAt, $a->folio] <=> [$b->startsAt, $b->folio]);

        return new self($pending, $awaiting, $upcoming);
    }

    /** @return list<string> Ids de todas las reservas agrupadas. */
    public function ids(): array
    {
        return array_map(
            static fn (AllyBookingItem $item): string => $item->bookingId,
            [...$this->pending, ...$this->awaitingPayment, ...$this->upcoming],
        );
    }
}
