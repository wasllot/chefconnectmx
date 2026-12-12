<?php

declare(strict_types=1);

namespace App\Http\Presenters;

use App\Application\Ports\StoredMessageTemplate;
use App\Application\UseCases\Bookings\AllyAvailability;
use App\Application\UseCases\Bookings\CheckInBookingOutput;
use App\Domain\Catalog\AvailabilityPolicy;
use App\Domain\Catalog\HeldEvent;
use App\Domain\Catalog\WeeklyWindow;
use App\Domain\Shared\MexicoTime;

/** JSON de la operación de reservas (F5): check-in, plantillas de mensaje y disponibilidad pública (docs/API-F5-OPERACION.md). */
final class OperationsPresenter
{
    /** @return array<string, mixed> */
    public static function checkIn(CheckInBookingOutput $output): array
    {
        $p = $output->booking->props;

        return [
            'step' => $output->step->value,
            'at' => Json::date($output->at),
            'checkIn' => [
                'attendanceConfirmedAt' => Json::date($p->attendanceConfirmedAt),
                'onTheWayAt' => Json::date($p->onTheWayAt),
                'startedAt' => Json::date($p->startedAt),
                'finishedAt' => Json::date($p->finishedAt),
            ],
        ];
    }

    /** @return array<string, mixed> */
    public static function template(StoredMessageTemplate $template): array
    {
        return [
            'id' => $template->id,
            'purpose' => $template->purpose,
            'name' => $template->name,
            'reasonCode' => $template->reasonCode?->value,
            'body' => Json::text($template->body),
            'createdAt' => Json::date($template->createdAt),
            'updatedAt' => Json::date($template->updatedAt),
        ];
    }

    /**
     * @param  list<StoredMessageTemplate>  $templates
     * @return list<array<string, mixed>>
     */
    public static function templates(array $templates): array
    {
        return array_map(self::template(...), $templates);
    }

    /** @return array<string, mixed> */
    public static function availability(AllyAvailability $availability): array
    {
        return [
            'allyId' => $availability->allyId,
            'timezone' => MexicoTime::TIME_ZONE,
            'from' => $availability->from,
            'to' => $availability->to,
            'earliestStartsAt' => Json::date($availability->earliestStartsAt),
            'maxEventsPerWeek' => $availability->maxEventsPerWeek,
            'windows' => array_map(static fn (WeeklyWindow $window): array => [
                'isoWeekday' => $window->isoWeekday,
                'start' => AvailabilityPolicy::formatTimeOfDay($window->startMinute),
                'end' => AvailabilityPolicy::formatTimeOfDay($window->endMinute),
            ], $availability->windows),
            'blockedDates' => $availability->blockedDates,
            'busy' => array_map(static fn (HeldEvent $event): array => [
                'startsAt' => Json::date($event->startsAt),
                'endsAt' => Json::date($event->endsAt),
            ], $availability->busy),
            'fullWeeks' => $availability->fullWeeks,
        ];
    }
}
