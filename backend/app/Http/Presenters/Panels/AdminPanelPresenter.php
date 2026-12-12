<?php

declare(strict_types=1);

namespace App\Http\Presenters\Panels;

use App\Application\ReadModels\Panels\AdminAllyRow;
use App\Application\ReadModels\Panels\AdminBookingRow;
use App\Application\ReadModels\Panels\AdminClaimRow;
use App\Application\ReadModels\Panels\AdminPayoutRow;
use App\Application\ReadModels\Panels\AdminRefundRow;
use App\Application\ReadModels\Panels\AdminReviewRow;
use App\Application\ReadModels\Panels\AdminUserRow;
use App\Application\ReadModels\Panels\AuditRow;
use App\Application\ReadModels\Panels\BookingTimeline;
use App\Application\ReadModels\Panels\DateRange;
use App\Application\ReadModels\Panels\Page;
use App\Application\ReadModels\Panels\PersonRef;
use App\Application\ReadModels\Panels\TimelineEvent;
use App\Application\UseCases\Panels\Admin\AdminOverview;
use App\Application\UseCases\Panels\Admin\Kpis;
use App\Application\UseCases\Panels\Admin\QueueItem;
use App\Application\UseCases\Panels\Admin\RoleChange;
use App\Application\UseCases\Panels\Admin\SeriesPoint;
use App\Application\UseCases\Panels\Admin\Timeseries;
use App\Application\UseCases\Panels\Admin\TypeBreakdown;
use App\Application\UseCases\Panels\Admin\WorkQueue;
use App\Application\UseCases\Panels\Admin\ZoneBreakdown;
use App\Http\Presenters\Json;

/**
 * JSON del panel de administración (F4): exactamente las claves de docs/API-PANELS.md, fechas ISO‑8601 UTC con milisegundos,
 * dinero en centavos y `null` explícito (nunca se omite una clave).
 */
final class AdminPanelPresenter
{
    /** @return array{from: string, to: string} */
    public static function range(DateRange $range): array
    {
        return ['from' => $range->from, 'to' => $range->to];
    }

    /** @return array<string, mixed> */
    public static function overview(AdminOverview $overview): array
    {
        return [
            'range' => self::range($overview->range),
            'previousRange' => self::range($overview->previousRange),
            'current' => self::kpis($overview->current),
            'previous' => self::kpis($overview->previous),
            'byZone' => array_map(static fn (ZoneBreakdown $zone): array => [
                'zoneId' => $zone->zoneId,
                'zoneSlug' => $zone->zoneSlug,
                'zoneName' => $zone->zoneName,
                'requests' => $zone->requests,
                'paid' => $zone->paid,
                'gmv' => Json::money($zone->gmv),
            ], $overview->byZone),
            'byAllyType' => array_map(static fn (TypeBreakdown $type): array => [
                'type' => $type->type->value,
                'requests' => $type->requests,
                'paid' => $type->paid,
                'gmv' => Json::money($type->gmv),
            ], $overview->byAllyType),
            'supply' => [
                'approvedAllies' => $overview->supply->approvedAllies,
                'publishedAllies' => $overview->supply->publishedAllies,
                'pendingApplications' => $overview->supply->pendingApplications,
            ],
        ];
    }

    /** @return array<string, int|float|null> */
    public static function kpis(Kpis $kpis): array
    {
        return [
            'requests' => $kpis->requests,
            'accepted' => $kpis->accepted,
            'paid' => $kpis->paid,
            'completed' => $kpis->completed,
            'gmv' => Json::money($kpis->gmv),
            'commission' => Json::money($kpis->commission),
            'acceptanceRate' => $kpis->acceptanceRate,
            'avgResponseMinutes' => $kpis->avgResponseMinutes,
            'expired' => $kpis->expired,
            'cancelled' => $kpis->cancelled,
            'claims' => $kpis->claims,
            'claimsPer100' => $kpis->claimsPer100,
            'refundsCount' => $kpis->refundsCount,
            'refundsAmount' => Json::money($kpis->refundsAmount),
            'averageRating' => $kpis->averageRating,
            'reviews' => $kpis->reviews,
        ];
    }

    /** @return array<string, mixed> */
    public static function timeseries(Timeseries $series): array
    {
        return [
            'metric' => $series->metric->value,
            'granularity' => $series->granularity->value,
            'from' => $series->range->from,
            'to' => $series->range->to,
            'points' => array_map(static fn (SeriesPoint $point): array => ['bucket' => $point->bucket, 'value' => $point->value], $series->points),
        ];
    }

    /** @return array<string, mixed> */
    public static function queue(WorkQueue $queue): array
    {
        return [
            'items' => array_map(static fn (QueueItem $item): array => [
                'kind' => $item->kind->value,
                'id' => $item->id,
                'reference' => $item->reference,
                'title' => $item->title,
                'detail' => $item->detail,
                'amount' => Json::money($item->amount),
                'since' => Json::date($item->since),
                'ageHours' => $item->ageHours,
                'slaHours' => $item->slaHours,
                'overdue' => $item->overdue,
                'startsAt' => Json::date($item->startsAt),
            ], $queue->items),
            'counts' => $queue->counts,
        ];
    }

    /**
     * Página de una tabla: `{ items, total, page, perPage }`.
     *
     * @param  Page<object>  $page
     * @return array{items: list<array<string, mixed>>, total: int, page: int, perPage: int}
     */
    public static function page(Page $page): array
    {
        return [
            'items' => array_values(array_map(self::row(...), $page->items)),
            'total' => $page->total,
            'page' => $page->page,
            'perPage' => $page->perPage,
        ];
    }

    /** @return array<string, mixed> */
    public static function row(object $row): array
    {
        return match (true) {
            $row instanceof AdminBookingRow => self::booking($row),
            $row instanceof AdminAllyRow => self::ally($row),
            $row instanceof AdminUserRow => self::user($row),
            $row instanceof AdminRefundRow => self::refund($row),
            $row instanceof AdminPayoutRow => self::payout($row),
            $row instanceof AdminClaimRow => self::claim($row),
            $row instanceof AdminReviewRow => self::review($row),
            $row instanceof AuditRow => self::audit($row),
            default => [],
        };
    }

    /** @return array<string, mixed> */
    public static function booking(AdminBookingRow $row): array
    {
        return [
            'id' => $row->id,
            'folio' => $row->folio,
            'status' => $row->status->value,
            'createdAt' => Json::date($row->createdAt),
            'startsAt' => Json::date($row->startsAt),
            'endsAt' => Json::date($row->endsAt),
            'guests' => $row->guests,
            'total' => Json::money($row->total),
            'commission' => Json::money($row->commission),
            'allyPayout' => Json::money($row->allyPayout),
            'acceptanceDeadline' => Json::date($row->acceptanceDeadline),
            'paymentDeadline' => Json::date($row->paymentDeadline),
            'paidAt' => Json::date($row->paidAt),
            'cancelledAt' => Json::date($row->cancelledAt),
            'cancelledBy' => $row->cancelledBy,
            'diner' => ['id' => $row->dinerId, 'fullName' => $row->dinerName, 'email' => $row->dinerEmail],
            'ally' => ['id' => $row->allyId, 'displayName' => $row->allyName, 'slug' => $row->allySlug, 'type' => $row->allyType->value],
            'package' => ['id' => $row->packageId, 'name' => Json::text($row->packageName)],
            'zone' => ['id' => $row->zoneId, 'slug' => $row->zoneSlug, 'name' => $row->zoneName],
            'hasOpenClaim' => $row->hasOpenClaim,
            'hasReview' => $row->hasReview,
        ];
    }

    /** @return array<string, mixed> */
    public static function ally(AdminAllyRow $row): array
    {
        return [
            'allyId' => $row->allyId,
            'userId' => $row->userId,
            'displayName' => $row->displayName,
            'slug' => $row->slug,
            'type' => $row->type->value,
            'status' => $row->status->value,
            'published' => $row->publishedAt !== null,
            'publishedAt' => Json::date($row->publishedAt),
            'approvedAt' => Json::date($row->approvedAt),
            'createdAt' => Json::date($row->createdAt),
            'email' => $row->email,
            'phone' => $row->phone,
            'warnings' => $row->warnings,
            'zones' => array_values($row->zones),
            'hasPayoutAccount' => $row->hasPayoutAccount,
            'rating' => $row->rating,
            'reviews' => $row->reviews,
            'requests' => $row->requests,
            'completed' => $row->completed,
            'acceptanceRate' => $row->acceptanceRate,
        ];
    }

    /** @return array<string, mixed> */
    public static function user(AdminUserRow $row): array
    {
        return [
            'id' => $row->id,
            'fullName' => $row->fullName,
            'email' => $row->email,
            'phone' => $row->phone,
            'role' => $row->role->value,
            'locale' => $row->locale,
            'emailVerified' => $row->emailVerified,
            'createdAt' => Json::date($row->createdAt),
            'allyId' => $row->allyId,
            'bookings' => $row->bookings,
        ];
    }

    /** @return array<string, mixed> */
    public static function refund(AdminRefundRow $row): array
    {
        return [
            'id' => $row->id,
            'bookingId' => $row->bookingId,
            'folio' => $row->folio,
            'dinerName' => $row->dinerName,
            'allyName' => $row->allyName,
            'paymentId' => $row->paymentId,
            'amount' => Json::money($row->amount),
            'allyCharge' => Json::money($row->allyCharge),
            'reason' => $row->reason,
            'status' => $row->status->value,
            'cancelledBy' => $row->cancelledBy,
            'gatewayFeeBorneBy' => $row->gatewayFeeBorneBy,
            'createdAt' => Json::date($row->createdAt),
            'executedAt' => Json::date($row->executedAt),
            'executedByName' => $row->executedByName,
        ];
    }

    /** @return array<string, mixed> */
    public static function payout(AdminPayoutRow $row): array
    {
        return [
            'id' => $row->id,
            'allyId' => $row->allyId,
            'allyName' => $row->allyName,
            'amount' => Json::money($row->amount),
            'paidAt' => Json::date($row->paidAt),
            'transferReference' => $row->transferReference,
            'folios' => array_values($row->folios),
            'registeredByName' => $row->registeredByName,
            'createdAt' => Json::date($row->createdAt),
        ];
    }

    /** @return array<string, mixed> */
    public static function claim(AdminClaimRow $row): array
    {
        return [
            'id' => $row->id,
            'bookingId' => $row->bookingId,
            'folio' => $row->folio,
            'type' => $row->type->value,
            'status' => $row->status->value,
            'description' => $row->description,
            'resolution' => $row->resolution,
            'openedByName' => $row->openedByName,
            'allyName' => $row->allyName,
            'evidencePaths' => array_values($row->evidencePaths),
            'createdAt' => Json::date($row->createdAt),
            'resolvedAt' => Json::date($row->resolvedAt),
            'resolvedByName' => $row->resolvedByName,
        ];
    }

    /** @return array<string, mixed> */
    public static function review(AdminReviewRow $row): array
    {
        return [
            'id' => $row->id,
            'bookingId' => $row->bookingId,
            'folio' => $row->folio,
            'allyId' => $row->allyId,
            'allyName' => $row->allyName,
            'reviewerName' => $row->reviewerName,
            'rating' => $row->rating,
            'comment' => $row->comment,
            'visible' => $row->visible,
            'createdAt' => Json::date($row->createdAt),
        ];
    }

    /** @return array<string, mixed> */
    public static function audit(AuditRow $row): array
    {
        return [
            'id' => $row->id,
            'actor' => self::person($row->actor),
            'action' => $row->action,
            'entity' => $row->entity,
            'entityId' => $row->entityId,
            // `{}` y no `[]` cuando está vacío: el detalle siempre es un objeto.
            'detail' => (object) $row->detail,
            'createdAt' => Json::date($row->createdAt),
        ];
    }

    /** @return array<string, mixed> */
    public static function timeline(BookingTimeline $timeline): array
    {
        return [
            'booking' => ['id' => $timeline->bookingId, 'folio' => $timeline->folio, 'status' => $timeline->status->value],
            'events' => array_map(static fn (TimelineEvent $event): array => [
                'at' => Json::date($event->at),
                'kind' => $event->kind,
                'actor' => self::person($event->actor),
                'detail' => (object) $event->detail,
            ], $timeline->events),
        ];
    }

    /** @return array{id: string, role: string, previousRole: string} */
    public static function roleChange(RoleChange $change): array
    {
        return ['id' => $change->userId, 'role' => $change->role->value, 'previousRole' => $change->previousRole->value];
    }

    /** @return array{id: string, fullName: string, role: string}|null */
    public static function person(?PersonRef $person): ?array
    {
        return $person === null ? null : ['id' => $person->id, 'fullName' => $person->fullName, 'role' => $person->role->value];
    }
}
