<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\Booking\Allergen;
use App\Domain\Booking\AllergySeverity;
use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingProps;
use App\Domain\Booking\BookingSelection;
use App\Domain\Booking\BookingStatus;
use App\Domain\Booking\CancelledBy;
use App\Domain\Booking\InvoiceData;
use App\Domain\Booking\RefundOutcome;
use App\Domain\Shared\Money;
use App\Infrastructure\Persistence\Support\Sql;
use Illuminate\Database\ConnectionInterface;
use stdClass;

/**
 * Fila de `bookings` ⇄ agregado `Booking` (equivale a `booking-mapper.ts`). Las selecciones de platillos viven en
 * `booking_selections` y se cargan por lotes con `loadSelections` (una sola consulta para varias reservas: sin N+1).
 *
 * `invoice` y `cancellation` son columnas JSON con las mismas claves que el mapeador TS (`InvoiceData::toArray()` y
 * `RefundOutcome::toArray()`: `refundCents`, `retainedCents`…). Un JSON corrupto lanza `TypeError`/`ValueError`: es un bug, no un
 * fallo esperado.
 */
final class BookingRowMapper
{
    /**
     * Columnas de `bookings` a partir de la reserva (todas, incluido `version`).
     *
     * @return array<string, mixed>
     */
    public static function toRow(Booking $booking): array
    {
        $p = $booking->props;

        return [
            'id' => $p->id,
            'folio' => $p->folio,
            'diner_id' => $p->dinerId,
            'ally_id' => $p->allyId,
            'package_id' => $p->packageId,
            'zone_id' => $p->zoneId,
            'starts_at' => Sql::dateTime($p->startsAt),
            'ends_at' => Sql::dateTime($p->endsAt),
            'address' => $p->address,
            'guests' => $p->guests,
            'dietary_restrictions' => $p->dietaryRestrictions,
            'has_health_restrictions' => $p->hasHealthRestrictions,
            'sensitive_data_consent_at' => Sql::dateTimeOrNull($p->sensitiveDataConsentAt),
            'notes' => $p->notes,
            'invoice' => $p->invoice === null ? null : Sql::json($p->invoice->toArray()),
            'terms_version' => $p->termsVersion,
            'terms_accepted_at' => Sql::dateTime($p->termsAcceptedAt),
            'price_per_person_cents' => $p->pricePerPerson->cents,
            'total_cents' => $p->total->cents,
            'commission_cents' => $p->commission->cents,
            'ally_payout_cents' => $p->allyPayout->cents,
            'status' => $p->status->value,
            'acceptance_deadline' => Sql::dateTime($p->acceptanceDeadline),
            'payment_deadline' => Sql::dateTimeOrNull($p->paymentDeadline),
            'non_refundable' => $p->nonRefundable,
            'checkout_url' => $p->checkoutUrl,
            'rejection_reason' => $p->rejectionReason,
            'cancelled_at' => Sql::dateTimeOrNull($p->cancelledAt),
            'cancelled_by' => $p->cancelledBy?->value,
            'cancellation' => $p->cancellation === null ? null : Sql::json($p->cancellation->toArray()),
            'reschedule_until' => Sql::dateTimeOrNull($p->rescheduleUntil),
            'reminder_sent_at' => Sql::dateTimeOrNull($p->reminderSentAt),
            'accepted_at' => Sql::dateTimeOrNull($p->acceptedAt),
            'paid_at' => Sql::dateTimeOrNull($p->paidAt),
            'completed_at' => Sql::dateTimeOrNull($p->completedAt),
            'settled_at' => Sql::dateTimeOrNull($p->settledAt),
            'created_at' => Sql::dateTime($p->createdAt),
            'updated_at' => Sql::dateTime($p->updatedAt),
            'version' => $p->version,
            // Operación del evento (F5).
            'allergens' => Sql::json(array_map(static fn (Allergen $allergen): string => $allergen->value, $p->allergens)),
            'allergy_severity' => $p->allergySeverity->value,
            'allergies_confirmed_at' => Sql::dateTimeOrNull($p->allergiesConfirmedAt),
            'attendance_confirmed_at' => Sql::dateTimeOrNull($p->attendanceConfirmedAt),
            'on_the_way_at' => Sql::dateTimeOrNull($p->onTheWayAt),
            'started_at' => Sql::dateTimeOrNull($p->startedAt),
            'finished_at' => Sql::dateTimeOrNull($p->finishedAt),
        ];
    }

    /**
     * Alérgenos de la columna JSON (códigos desconocidos se ignoran; `null` de filas viejas = ninguno).
     *
     * @return list<Allergen>
     */
    public static function allergens(mixed $value): array
    {
        $allergens = [];
        foreach (Sql::stringList($value) as $code) {
            $allergen = Allergen::tryFrom($code);
            if ($allergen !== null) {
                $allergens[] = $allergen;
            }
        }

        return $allergens;
    }

    /**
     * Rehidrata la reserva desde su fila (puede traer columnas extra de un JOIN; se ignoran).
     *
     * @param  list<BookingSelection>  $selections
     */
    public static function fromRow(stdClass $row, array $selections): Booking
    {
        $invoice = Sql::map($row->invoice);
        $cancellation = Sql::map($row->cancellation);

        return Booking::rehydrate(new BookingProps(
            id: (string) $row->id,
            folio: (string) $row->folio,
            dinerId: (string) $row->diner_id,
            allyId: (string) $row->ally_id,
            packageId: (string) $row->package_id,
            zoneId: (string) $row->zone_id,
            startsAt: Sql::requireDate($row->starts_at),
            endsAt: Sql::requireDate($row->ends_at),
            address: (string) $row->address,
            guests: (int) $row->guests,
            selections: $selections,
            dietaryRestrictions: self::nullableString($row->dietary_restrictions),
            hasHealthRestrictions: (bool) $row->has_health_restrictions,
            sensitiveDataConsentAt: Sql::toDate($row->sensitive_data_consent_at),
            notes: self::nullableString($row->notes),
            invoice: $invoice === null ? null : InvoiceData::fromArray($invoice),
            termsVersion: (string) $row->terms_version,
            termsAcceptedAt: Sql::requireDate($row->terms_accepted_at),
            pricePerPerson: Money::fromCents((int) $row->price_per_person_cents),
            total: Money::fromCents((int) $row->total_cents),
            commission: Money::fromCents((int) $row->commission_cents),
            allyPayout: Money::fromCents((int) $row->ally_payout_cents),
            status: BookingStatus::from((string) $row->status),
            acceptanceDeadline: Sql::requireDate($row->acceptance_deadline),
            paymentDeadline: Sql::toDate($row->payment_deadline),
            nonRefundable: (bool) $row->non_refundable,
            checkoutUrl: self::nullableString($row->checkout_url),
            rejectionReason: self::nullableString($row->rejection_reason),
            cancelledAt: Sql::toDate($row->cancelled_at),
            cancelledBy: $row->cancelled_by === null ? null : CancelledBy::from((string) $row->cancelled_by),
            cancellation: $cancellation === null ? null : RefundOutcome::fromArray($cancellation),
            rescheduleUntil: Sql::toDate($row->reschedule_until),
            reminderSentAt: Sql::toDate($row->reminder_sent_at),
            acceptedAt: Sql::toDate($row->accepted_at),
            paidAt: Sql::toDate($row->paid_at),
            completedAt: Sql::toDate($row->completed_at),
            settledAt: Sql::toDate($row->settled_at),
            createdAt: Sql::requireDate($row->created_at),
            updatedAt: Sql::requireDate($row->updated_at),
            version: (int) $row->version,
            allergens: self::allergens($row->allergens ?? null),
            allergySeverity: AllergySeverity::tryFrom((string) ($row->allergy_severity ?? '')) ?? AllergySeverity::None,
            allergiesConfirmedAt: Sql::toDate($row->allergies_confirmed_at ?? null),
            attendanceConfirmedAt: Sql::toDate($row->attendance_confirmed_at ?? null),
            onTheWayAt: Sql::toDate($row->on_the_way_at ?? null),
            startedAt: Sql::toDate($row->started_at ?? null),
            finishedAt: Sql::toDate($row->finished_at ?? null),
        ));
    }

    /**
     * Rehidrata varias filas cargando sus selecciones en una sola consulta.
     *
     * @param  iterable<stdClass>  $rows
     * @return list<Booking>
     */
    public static function hydrate(ConnectionInterface $db, iterable $rows): array
    {
        $list = [];
        foreach ($rows as $row) {
            $list[] = $row;
        }
        $selections = self::loadSelections($db, array_map(static fn (stdClass $row): string => (string) $row->id, $list));

        $bookings = [];
        foreach ($list as $row) {
            $bookings[] = self::fromRow($row, $selections[(string) $row->id] ?? []);
        }

        return $bookings;
    }

    /**
     * Selecciones de platillos de varias reservas en un solo viaje, agrupadas por reserva.
     *
     * @param  list<string>  $bookingIds
     * @return array<string, list<BookingSelection>>
     */
    public static function loadSelections(ConnectionInterface $db, array $bookingIds): array
    {
        if ($bookingIds === []) {
            return [];
        }

        $rows = $db->table('booking_selections')
            ->whereIn('booking_id', array_values(array_unique($bookingIds)))
            ->orderBy('booking_id')
            ->orderBy('course_id')
            ->orderBy('dish_id')
            ->get();

        $grouped = [];
        foreach ($rows as $row) {
            $grouped[(string) $row->booking_id][] = new BookingSelection((string) $row->course_id, (string) $row->dish_id);
        }

        return $grouped;
    }

    /**
     * Filas de `booking_selections` de una reserva.
     *
     * @return list<array{booking_id: string, course_id: string, dish_id: string}>
     */
    public static function selectionRows(Booking $booking): array
    {
        $rows = [];
        foreach ($booking->props->selections as $selection) {
            $rows[] = ['booking_id' => $booking->id(), 'course_id' => $selection->courseId, 'dish_id' => $selection->dishId];
        }

        return $rows;
    }

    private static function nullableString(mixed $value): ?string
    {
        return $value === null ? null : (string) $value;
    }
}
