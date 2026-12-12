<?php

declare(strict_types=1);

namespace App\Application\UseCases\Bookings;

use App\Application\Ports\BookingRepository;
use App\Application\Ports\Clock;
use App\Application\ReadModels\AllyAvailabilityReader;
use App\Application\ReadModels\Panels\DateRange;
use App\Domain\Catalog\HeldEvent;
use App\Domain\Rules\BusinessRules;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\MexicoTime;
use App\Domain\Shared\Result;

/**
 * `GET /allies/{allyId}/availability` (pública): horario semanal, fechas bloqueadas, horarios ocupados y semanas llenas de un
 * aliado reservable, para que el formulario de reserva muestre qué se puede elegir. Es informativa: `SubmitBookingRequest`
 * vuelve a validar con `AvailabilityPolicy` al enviar.
 */
final readonly class GetAllyAvailability
{
    /** Por omisión: de hoy a 60 días después. */
    public const DEFAULT_DAYS_AHEAD = 60;

    public const MAX_DAYS = 92;

    public function __construct(
        private AllyAvailabilityReader $reader,
        private BookingRepository $bookings,
        private Clock $clock,
        private BusinessRules $rules,
    ) {}

    /** @return Result<AllyAvailability> */
    public function execute(GetAllyAvailabilityInput $input): Result
    {
        $profile = $this->reader->find($input->allyId);
        if ($profile === null || ! $profile->isBookable()) {
            return Result::fail(ErrorCode::NotFound, 'El aliado no está disponible');
        }

        $now = $this->clock->now();
        $from = $input->from ?? MexicoTime::toLocalDateTime($now)->date;
        $to = $input->to ?? DateRange::shiftDate($from, self::DEFAULT_DAYS_AHEAD) ?? $from;
        $range = DateRange::fromLocalDates($from, $to, self::MAX_DAYS);
        if ($range->isErr()) {
            return $range;
        }
        $period = $range->value();

        // Semanas completas alrededor del periodo, para contar bien el tope semanal de la primera y la última.
        $weeksStart = MexicoTime::startOfLocalWeek($period->start);
        $weeksEnd = MexicoTime::addDays(MexicoTime::startOfLocalWeek(MexicoTime::addMilliseconds($period->end, -1)), 7);
        $held = $this->bookings->heldEvents($profile->allyId, $weeksStart, $weeksEnd);

        $busy = array_values(array_filter(
            $held,
            static fn (HeldEvent $event): bool => $event->startsAt < $period->end && $event->endsAt > $period->start,
        ));

        $perWeek = [];
        foreach ($held as $event) {
            $monday = MexicoTime::toLocalDateTime(MexicoTime::startOfLocalWeek($event->startsAt))->date;
            $perWeek[$monday] = ($perWeek[$monday] ?? 0) + 1;
        }
        $max = $profile->availability->maxEventsPerWeek;
        $fullWeeks = array_keys(array_filter($perWeek, static fn (int $count): bool => $count >= $max));
        sort($fullWeeks, SORT_STRING);

        $blocked = array_values(array_filter(
            $profile->availability->blockedDates,
            static fn (string $date): bool => $period->containsDate($date),
        ));

        return Result::ok(new AllyAvailability(
            allyId: $profile->allyId,
            from: $period->from,
            to: $period->to,
            earliestStartsAt: MexicoTime::addHours($now, $this->rules->minLeadTimeHours),
            maxEventsPerWeek: $max,
            windows: $profile->availability->windows,
            blockedDates: $blocked,
            busy: $busy,
            fullWeeks: array_map('strval', $fullWeeks),
        ));
    }
}
