<?php

declare(strict_types=1);

namespace App\Http\Presenters;

use App\Application\ReadModels\BookingView;
use App\Domain\Booking\Allergen;
use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingSelection;

/**
 * Reservas en JSON (sección «Serialización» y acuerdo 5 de docs/API.md). Lo reutilizan otras áreas (administración, postventa):
 * **mantén estables las claves**; el front (`src/infrastructure/api/revive.ts`) las reconstruye tal cual.
 *
 * `BookingDto` (`booking()`): TODAS las propiedades de `BookingProps`, en su orden y sin omitir ninguna (`null` explícito):
 *
 *     id, folio, dinerId, allyId, packageId, zoneId,
 *     startsAt, endsAt                       ISO‑8601 UTC con milisegundos y `Z` ("2027-02-10T01:00:00.000Z")
 *     address, guests,
 *     selections                             [{ courseId, dishId }]
 *     dietaryRestrictions, hasHealthRestrictions, sensitiveDataConsentAt (ISO|null), notes,
 *     invoice                                { rfc, legalName, postalCode, taxRegime, cfdiUse } | null
 *     termsVersion, termsAcceptedAt (ISO),
 *     pricePerPerson, total, commission, allyPayout      centavos enteros
 *     status                                 'requested' | 'accepted' | 'confirmed' | …
 *     acceptanceDeadline (ISO), paymentDeadline (ISO|null), nonRefundable, checkoutUrl, rejectionReason,
 *     cancelledAt (ISO|null), cancelledBy ('diner'|'ally'|null),
 *     cancellation                           RefundOutcome de `CancellationPresenter::refund()` | null
 *     rescheduleUntil, reminderSentAt, acceptedAt, paidAt, completedAt, settledAt   ISO|null
 *     createdAt, updatedAt (ISO), version (entero)
 *     allergens ([código]), allergySeverity ('none'|'mild'|'severe'), allergiesConfirmedAt,
 *     attendanceConfirmedAt, onTheWayAt, startedAt, finishedAt   ISO|null      (F5, docs/API-F5-OPERACION.md)
 *
 * `BookingView` (`view()`): `{ booking: BookingDto, diner, ally, package, zone }`:
 *
 *     diner   { id, fullName, email, phone, locale }
 *     ally    { id, userId, displayName, slug, type, email, locale }     (`id` = perfil, `userId` = cuenta)
 *     package { id, name: { es, en } }
 *     zone    { id, slug, name }
 */
final class BookingPresenter
{
    /** @return array<string, mixed> `BookingDto` (ver el docblock de la clase). */
    public static function booking(Booking $booking): array
    {
        $p = $booking->props;

        return [
            'id' => $p->id,
            'folio' => $p->folio,
            'dinerId' => $p->dinerId,
            'allyId' => $p->allyId,
            'packageId' => $p->packageId,
            'zoneId' => $p->zoneId,
            'startsAt' => Json::date($p->startsAt),
            'endsAt' => Json::date($p->endsAt),
            'address' => $p->address,
            'guests' => $p->guests,
            'selections' => array_map(
                static fn (BookingSelection $selection): array => ['courseId' => $selection->courseId, 'dishId' => $selection->dishId],
                $p->selections,
            ),
            'dietaryRestrictions' => $p->dietaryRestrictions,
            'hasHealthRestrictions' => $p->hasHealthRestrictions,
            'sensitiveDataConsentAt' => Json::date($p->sensitiveDataConsentAt),
            'notes' => $p->notes,
            'invoice' => $p->invoice?->toArray(),
            'termsVersion' => $p->termsVersion,
            'termsAcceptedAt' => Json::date($p->termsAcceptedAt),
            'pricePerPerson' => Json::money($p->pricePerPerson),
            'total' => Json::money($p->total),
            'commission' => Json::money($p->commission),
            'allyPayout' => Json::money($p->allyPayout),
            'status' => $p->status->value,
            'acceptanceDeadline' => Json::date($p->acceptanceDeadline),
            'paymentDeadline' => Json::date($p->paymentDeadline),
            'nonRefundable' => $p->nonRefundable,
            'checkoutUrl' => $p->checkoutUrl,
            'rejectionReason' => $p->rejectionReason,
            'cancelledAt' => Json::date($p->cancelledAt),
            'cancelledBy' => $p->cancelledBy?->value,
            'cancellation' => $p->cancellation === null ? null : CancellationPresenter::refund($p->cancellation),
            'rescheduleUntil' => Json::date($p->rescheduleUntil),
            'reminderSentAt' => Json::date($p->reminderSentAt),
            'acceptedAt' => Json::date($p->acceptedAt),
            'paidAt' => Json::date($p->paidAt),
            'completedAt' => Json::date($p->completedAt),
            'settledAt' => Json::date($p->settledAt),
            'createdAt' => Json::date($p->createdAt),
            'updatedAt' => Json::date($p->updatedAt),
            'version' => $p->version,
            // Operación del evento (F5, docs/API-F5-OPERACION.md).
            'allergens' => array_map(static fn (Allergen $allergen): string => $allergen->value, $p->allergens),
            'allergySeverity' => $p->allergySeverity->value,
            'allergiesConfirmedAt' => Json::date($p->allergiesConfirmedAt),
            'attendanceConfirmedAt' => Json::date($p->attendanceConfirmedAt),
            'onTheWayAt' => Json::date($p->onTheWayAt),
            'startedAt' => Json::date($p->startedAt),
            'finishedAt' => Json::date($p->finishedAt),
        ];
    }

    /** @return array{booking: array<string, mixed>, diner: array<string, string>, ally: array<string, string>, package: array{id: string, name: array{es: string, en: string}}, zone: array{id: string, slug: string, name: string}} */
    public static function view(BookingView $view): array
    {
        return [
            'booking' => self::booking($view->booking),
            'diner' => [
                'id' => $view->diner->id,
                'fullName' => $view->diner->fullName,
                'email' => $view->diner->email,
                'phone' => $view->diner->phone,
                'locale' => $view->diner->locale->value,
            ],
            'ally' => [
                'id' => $view->ally->id,
                'userId' => $view->ally->userId,
                'displayName' => $view->ally->displayName,
                'slug' => $view->ally->slug,
                'type' => $view->ally->type->value,
                'email' => $view->ally->email,
                'locale' => $view->ally->locale->value,
            ],
            'package' => [
                'id' => $view->package->id,
                'name' => Json::text($view->package->name),
            ],
            'zone' => [
                'id' => $view->zone->id,
                'slug' => $view->zone->slug,
                'name' => $view->zone->name,
            ],
        ];
    }

    /**
     * @param  list<BookingView>  $views
     * @return list<array<string, mixed>>
     */
    public static function views(array $views): array
    {
        return array_map(self::view(...), $views);
    }

    /** @return array{view: array<string, mixed>, hasReview: bool} Respuesta de `GET /bookings/{folio}`. */
    public static function detail(BookingView $view, bool $hasReview): array
    {
        return ['view' => self::view($view), 'hasReview' => $hasReview];
    }
}
