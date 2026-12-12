<?php

declare(strict_types=1);

namespace App\Http\Presenters\Panels;

use App\Application\ReadModels\Panels\AllyBookingItem;
use App\Application\ReadModels\Panels\AllyCharge;
use App\Application\ReadModels\Panels\AllyPayoutRow;
use App\Application\ReadModels\Panels\AllyReviewRow;
use App\Application\ReadModels\Panels\AllySummary;
use App\Application\ReadModels\Panels\BookingDish;
use App\Application\UseCases\Panels\Ally\AllyCalendar;
use App\Application\UseCases\Panels\Ally\AllyEarnings;
use App\Application\UseCases\Panels\Ally\AllyRequests;
use App\Application\UseCases\Panels\Ally\AllyReviews;
use App\Application\UseCases\Panels\Ally\AllyStats;
use App\Application\UseCases\Panels\Ally\AllyToday;
use App\Application\UseCases\Panels\Ally\EarningItem;
use App\Domain\Booking\Allergen;
use App\Domain\Catalog\AvailabilityPolicy;
use App\Domain\Catalog\WeeklyWindow;
use App\Domain\Shared\MexicoTime;
use App\Http\Presenters\Json;

/** JSON del panel del aliado (F4): exactamente las claves de docs/API-PANELS.md; nunca se omite una clave. */
final class AllyPanelPresenter
{
    /** @return array<string, mixed> `GET /panel/ally/summary` */
    public static function summary(AllySummary $ally): array
    {
        return [
            'allyId' => $ally->allyId,
            'displayName' => $ally->displayName,
            'type' => $ally->type->value,
            'status' => $ally->status->value,
            'published' => $ally->publishedAt !== null,
            'publishedAt' => Json::date($ally->publishedAt),
        ];
    }

    /** @return array<string, mixed> */
    public static function today(AllyToday $today): array
    {
        return [
            'allyId' => $today->ally->allyId,
            'displayName' => $today->ally->displayName,
            'status' => $today->ally->status->value,
            'published' => $today->ally->publishedAt !== null,
            'pending' => array_map(self::item(...), $today->pending),
            'awaitingPayment' => array_map(self::item(...), $today->awaitingPayment),
            'upcoming' => array_map(self::item(...), $today->upcoming),
            'tasks' => array_map(static fn (string $key): array => ['key' => $key], $today->tasks),
        ];
    }

    /** @return array<string, mixed> */
    public static function item(AllyBookingItem $item): array
    {
        return [
            'bookingId' => $item->bookingId,
            'folio' => $item->folio,
            'status' => $item->status->value,
            'startsAt' => Json::date($item->startsAt),
            'endsAt' => Json::date($item->endsAt),
            'guests' => $item->guests,
            'packageName' => Json::text($item->packageName),
            'dinerName' => $item->dinerName,
            'zoneName' => $item->zoneName,
            'address' => $item->address,
            'total' => Json::money($item->total),
            'allyPayout' => Json::money($item->allyPayout),
            'dietaryRestrictions' => $item->dietaryRestrictions,
            'acceptanceDeadline' => Json::date($item->acceptanceDeadline),
            'paymentDeadline' => Json::date($item->paymentDeadline),
            // F5 (docs/API-F5-OPERACION.md): detalle antes de aceptar, alergias y check-in.
            'dinerLocale' => $item->dinerLocale->value,
            'notes' => $item->notes,
            'dishes' => array_map(static fn (BookingDish $dish): array => [
                'courseName' => Json::text($dish->courseName),
                'dishName' => Json::text($dish->dishName),
            ], $item->dishes),
            'allergens' => array_map(static fn (Allergen $allergen): string => $allergen->value, $item->allergens),
            'allergySeverity' => $item->allergySeverity->value,
            'allergiesConfirmedAt' => Json::date($item->allergiesConfirmedAt),
            'attendanceConfirmedAt' => Json::date($item->attendanceConfirmedAt),
            'onTheWayAt' => Json::date($item->onTheWayAt),
            'startedAt' => Json::date($item->startedAt),
            'finishedAt' => Json::date($item->finishedAt),
            'rejectionReason' => $item->rejectionReason,
        ];
    }

    /** @return array<string, mixed> `GET /panel/ally/requests` */
    public static function requests(AllyRequests $requests): array
    {
        return [
            'pending' => array_map(self::item(...), $requests->pending),
            'awaitingPayment' => array_map(self::item(...), $requests->awaitingPayment),
            'upcoming' => array_map(self::item(...), $requests->upcoming),
            'history' => array_map(self::item(...), $requests->history),
        ];
    }

    /** @return array<string, mixed> */
    public static function calendar(AllyCalendar $calendar): array
    {
        return [
            'timezone' => MexicoTime::TIME_ZONE,
            'events' => array_map(static fn (AllyBookingItem $item): array => [
                'bookingId' => $item->bookingId,
                'folio' => $item->folio,
                'status' => $item->status->value,
                'startsAt' => Json::date($item->startsAt),
                'endsAt' => Json::date($item->endsAt),
                'guests' => $item->guests,
                'packageName' => Json::text($item->packageName),
                'dinerName' => $item->dinerName,
                'zoneName' => $item->zoneName,
            ], $calendar->events),
            'windows' => array_map(static fn (WeeklyWindow $window): array => [
                'isoWeekday' => $window->isoWeekday,
                'start' => AvailabilityPolicy::formatTimeOfDay($window->startMinute),
                'end' => AvailabilityPolicy::formatTimeOfDay($window->endMinute),
            ], $calendar->windows),
            'blockedDates' => array_values($calendar->blockedDates),
        ];
    }

    /** @return array<string, mixed> */
    public static function earnings(AllyEarnings $earnings): array
    {
        $summary = $earnings->summary;

        return [
            'payoutDelayHours' => $earnings->payoutDelayHours,
            'summary' => [
                'gross' => Json::money($summary->gross),
                'commission' => Json::money($summary->commission),
                'allyPayout' => Json::money($summary->allyPayout),
                'pendingCharges' => Json::money($summary->pendingCharges),
                'paid' => Json::money($summary->paid),
                'pending' => Json::money($summary->pending),
                'nextPayoutAt' => Json::date($summary->nextPayoutAt),
            ],
            'items' => array_map(static fn (EarningItem $item): array => [
                'bookingId' => $item->booking->bookingId,
                'folio' => $item->booking->folio,
                'status' => $item->booking->status->value,
                'startsAt' => Json::date($item->booking->startsAt),
                'endsAt' => Json::date($item->booking->endsAt),
                'packageName' => Json::text($item->booking->packageName),
                'guests' => $item->booking->guests,
                'total' => Json::money($item->booking->total),
                'commission' => Json::money($item->booking->commission),
                'allyPayout' => Json::money($item->booking->allyPayout),
                'payoutStatus' => $item->payoutStatus->value,
                'estimatedPayoutAt' => Json::date($item->estimatedPayoutAt),
                'payoutId' => $item->booking->payoutId,
                'paidAt' => Json::date($item->booking->payoutPaidAt),
            ], $earnings->items),
            'charges' => array_map(static fn (AllyCharge $charge): array => [
                'refundId' => $charge->refundId,
                'folio' => $charge->folio,
                'amount' => Json::money($charge->amount),
                'createdAt' => Json::date($charge->createdAt),
                'settled' => $charge->settled,
            ], $earnings->charges),
            'payouts' => array_map(static fn (AllyPayoutRow $payout): array => [
                'id' => $payout->id,
                'amount' => Json::money($payout->amount),
                'paidAt' => Json::date($payout->paidAt),
                'transferReference' => $payout->transferReference,
                'folios' => array_values($payout->folios),
            ], $earnings->payouts),
        ];
    }

    /** @return array<string, mixed> */
    public static function stats(AllyStats $stats): array
    {
        $metrics = $stats->metrics;
        $reasons = [];
        foreach ($metrics->rejectionReasons as $reason => $count) {
            $reasons[] = ['reason' => (string) $reason, 'count' => $count];
        }

        return [
            'range' => AdminPanelPresenter::range($stats->range),
            'requests' => $metrics->requests,
            'accepted' => $metrics->accepted,
            'rejected' => $metrics->rejected,
            'expired' => $metrics->expired,
            'completed' => $metrics->completed,
            'cancelledByAlly' => $metrics->cancelledByAlly,
            'cancelledByDiner' => $metrics->cancelledByDiner,
            'acceptanceRate' => $metrics->acceptanceRate,
            'avgResponseMinutes' => $metrics->avgResponseMinutes,
            'rating' => ['average' => $stats->rating->average, 'count' => $stats->rating->count],
            'earnings' => Json::money($stats->earnings),
            'benchmark' => [
                'acceptanceRate' => $stats->benchmark->acceptanceRate,
                'avgResponseMinutes' => $stats->benchmark->avgResponseMinutes,
                'averageRating' => $stats->benchmarkRating->average,
            ],
            'rejectionReasons' => $reasons,
        ];
    }

    /** @return array<string, mixed> */
    public static function reviews(AllyReviews $reviews): array
    {
        $distribution = [];
        foreach ($reviews->summary->distribution as $stars => $count) {
            $distribution[(string) $stars] = $count;
        }

        return [
            'items' => array_map(static fn (AllyReviewRow $row): array => [
                'id' => $row->id,
                'folio' => $row->folio,
                'reviewerName' => $row->reviewerName,
                'rating' => $row->rating,
                'comment' => $row->comment,
                'visible' => $row->visible,
                'createdAt' => Json::date($row->createdAt),
            ], $reviews->page->items),
            'total' => $reviews->page->total,
            'page' => $reviews->page->page,
            'perPage' => $reviews->page->perPage,
            'summary' => [
                'average' => $reviews->summary->average,
                'count' => $reviews->summary->count,
                // Objeto con claves "1"…"5" (un arreglo PHP con claves 1…5 saldría como objeto igual, pero así es explícito).
                'distribution' => (object) $distribution,
            ],
        ];
    }
}
