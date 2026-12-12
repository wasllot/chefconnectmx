<?php

declare(strict_types=1);

namespace App\Domain\Catalog;

use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\MexicoTime;
use App\Domain\Shared\Result;
use DateTimeImmutable;

/** Disponibilidad del aliado (RF-06), equivale a `catalog/availability.ts`. Funciones puras. */
final class AvailabilityPolicy
{
    private const MINUTES_PER_DAY = 24 * 60;

    /**
     * ¿Puede el aliado atender un evento entre `$startsAt` y `$endsAt`? (RF-06)
     * Revisa fechas bloqueadas, que el evento termine el mismo día local, ventana semanal, empalmes
     * (`slot_taken`) y máximo de eventos por semana. El instante final es exclusivo.
     *
     * @param  list<HeldEvent>  $heldEvents  Eventos que ya ocupan la agenda (aceptados o confirmados).
     * @return Result<null>
     */
    public static function canHostEvent(
        AvailabilityProfile $profile,
        DateTimeImmutable $startsAt,
        DateTimeImmutable $endsAt,
        array $heldEvents,
    ): Result {
        $start = MexicoTime::toLocalDateTime($startsAt);
        $end = MexicoTime::toLocalDateTime(MexicoTime::addMilliseconds($endsAt, -1)); // el instante final es exclusivo

        if (in_array($start->date, $profile->blockedDates, true)) {
            return Result::fail(ErrorCode::AllyUnavailable, 'El aliado bloqueó esa fecha', ['date' => $start->date]);
        }
        if ($end->date !== $start->date) {
            return Result::fail(ErrorCode::AllyUnavailable, 'El evento no puede cruzar la medianoche');
        }

        $endMinute = $end->minutesOfDay + 1;
        $insideWindow = false;
        foreach ($profile->windows as $window) {
            if ($window->isoWeekday === $start->isoWeekday
                && $start->minutesOfDay >= $window->startMinute
                && $endMinute <= $window->endMinute) {
                $insideWindow = true;
                break;
            }
        }
        if (! $insideWindow) {
            return Result::fail(ErrorCode::AllyUnavailable, 'Fuera del horario de trabajo del aliado');
        }

        foreach ($heldEvents as $event) {
            if ($event->startsAt < $endsAt && $startsAt < $event->endsAt) {
                return Result::fail(ErrorCode::SlotTaken, 'Ese horario ya está apartado');
            }
        }

        $weekStart = MexicoTime::startOfLocalWeek($startsAt);
        $weekEnd = MexicoTime::addDays($weekStart, 7);
        $eventsThisWeek = 0;
        foreach ($heldEvents as $event) {
            if ($event->startsAt >= $weekStart && $event->startsAt < $weekEnd) {
                $eventsThisWeek++;
            }
        }
        if ($eventsThisWeek >= $profile->maxEventsPerWeek) {
            return Result::fail(ErrorCode::AllyUnavailable, 'El aliado alcanzó su máximo de eventos esa semana');
        }

        return Result::ok();
    }

    /**
     * "HH:mm" (o "HH:mm:ss") → minutos desde la medianoche (acepta "24:00"); `null` si no es válida.
     */
    public static function parseTimeOfDay(string $value): ?int
    {
        if (preg_match('/^([0-9]{2}):([0-9]{2})(?::[0-9]{2})?$/D', $value, $match) !== 1) {
            return null;
        }
        $minutes = (int) $match[1] * 60 + (int) $match[2];

        return $minutes <= self::MINUTES_PER_DAY ? $minutes : null;
    }

    /**
     * Valida el horario semanal que captura el aliado: días 1–7, horas dentro del día, fin posterior al inicio y
     * sin empalmes dentro de un mismo día. Valida también las fechas bloqueadas (YYYY-MM-DD, calendario real).
     * Devuelve las ventanas ordenadas (día y hora) y las fechas sin repetir y ordenadas.
     *
     * @param  list<WeeklyWindow>  $windows
     * @param  list<string>  $blockedDates
     * @return Result<AvailabilitySchedule>
     */
    public static function validate(array $windows, array $blockedDates): Result
    {
        foreach ($windows as $window) {
            $valid = $window->isoWeekday >= 1
                && $window->isoWeekday <= 7
                && $window->startMinute >= 0
                && $window->endMinute <= self::MINUTES_PER_DAY
                && $window->endMinute > $window->startMinute;
            if (! $valid) {
                return Result::fail(ErrorCode::AvailabilityInvalid, 'Ventana de horario inválida', ['window' => $window]);
            }
        }

        $sorted = array_values($windows);
        usort($sorted, static fn (WeeklyWindow $a, WeeklyWindow $b): int => ($a->isoWeekday <=> $b->isoWeekday) ?: ($a->startMinute <=> $b->startMinute));
        for ($i = 1; $i < count($sorted); $i++) {
            $previous = $sorted[$i - 1];
            $current = $sorted[$i];
            if ($previous->isoWeekday === $current->isoWeekday && $current->startMinute < $previous->endMinute) {
                return Result::fail(ErrorCode::AvailabilityInvalid, 'Hay horarios empalmados el mismo día', [
                    'previous' => $previous,
                    'current' => $current,
                ]);
            }
        }

        foreach ($blockedDates as $date) {
            if (! self::isCalendarDate($date)) {
                return Result::fail(ErrorCode::AvailabilityInvalid, 'Fecha bloqueada inválida', ['date' => $date]);
            }
        }
        $dates = array_values(array_unique($blockedDates));
        sort($dates, SORT_STRING);

        return Result::ok(new AvailabilitySchedule($sorted, $dates));
    }

    /** Minutos desde la medianoche → "HH:mm" (1440 → "24:00"). */
    public static function formatTimeOfDay(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    /**
     * ¿Es una fecha real "YYYY-MM-DD"? Más estricta que el TS: este aceptaba "2027-02-31" (el `Date.parse` de V8
     * normaliza los días 29–31 de cualquier mes); aquí se exige que el día exista en el calendario.
     */
    private static function isCalendarDate(string $date): bool
    {
        if (preg_match('/^([0-9]{4})-(0[1-9]|1[0-2])-(0[1-9]|[12][0-9]|3[01])$/D', $date, $match) !== 1) {
            return false;
        }

        return checkdate((int) $match[2], (int) $match[3], (int) $match[1]);
    }
}
