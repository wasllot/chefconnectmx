<?php

declare(strict_types=1);

namespace App\Application\UseCases\Panels\Ally;

use App\Application\Ports\AllyStudioRepository;
use App\Application\ReadModels\Panels\AllyPanelReader;
use App\Application\ReadModels\Panels\DateRange;
use App\Domain\Booking\BookingStatus;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Result;

/**
 * `GET /panel/ally/calendar?from&to`: reservas que se empalman con el rango (solicitadas, aceptadas, confirmadas, realizadas y
 * liquidadas), el horario semanal y las fechas bloqueadas del rango. Rango obligatorio de hasta 100 días.
 */
final readonly class GetAllyCalendar
{
    public const MAX_DAYS = 100;

    public function __construct(
        private AllyPanelAccess $access,
        private AllyPanelReader $panel,
        private AllyStudioRepository $studio,
    ) {}

    /** @return Result<AllyCalendar> */
    public function execute(AllyPanelInput $input): Result
    {
        $resolved = $this->access->resolve($input->actor, $input->allyId);
        if ($resolved->isErr()) {
            return $resolved;
        }
        if ($input->from === null || $input->to === null) {
            return Result::fail(ErrorCode::ValidationFailed, 'Indica el rango del calendario', ['fields' => ['from' => ['Obligatorio'], 'to' => ['Obligatorio']]]);
        }
        $range = DateRange::fromLocalDates($input->from, $input->to, self::MAX_DAYS);
        if ($range->isErr()) {
            return $range;
        }
        $ally = $resolved->value();
        $period = $range->value();

        $events = $this->panel->bookings($ally->allyId, [
            BookingStatus::Requested, BookingStatus::Accepted, BookingStatus::Confirmed, BookingStatus::Completed, BookingStatus::Settled,
        ], $period->start, $period->end);

        $view = $this->studio->getByUserId($ally->userId);

        return Result::ok(new AllyCalendar(
            events: $events,
            windows: $view === null ? [] : array_values($view->windows),
            blockedDates: $view === null ? [] : array_values(array_filter($view->blockedDates, $period->containsDate(...))),
        ));
    }
}
