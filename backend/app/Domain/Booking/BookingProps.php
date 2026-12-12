<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use App\Domain\Shared\Money;
use DateTimeImmutable;

/**
 * Todas las propiedades de una reserva (`BookingProps` del TS). Es lo que persiste el repositorio y lo que
 * `Booking::rehydrate()` recibe. Los identificadores son `string` (UUID); las fechas, `DateTimeImmutable` en UTC.
 *
 * Para rehidratar desde la base se construye con argumentos con nombre:
 * `new BookingProps(id: $row->id, folio: $row->folio, …)`. Para leer todo, `toArray()`.
 */
final readonly class BookingProps
{
    /**
     * @param  list<BookingSelection>  $selections
     * @param  list<Allergen>  $allergens
     */
    public function __construct(
        public string $id,
        public string $folio,
        public string $dinerId,
        public string $allyId,
        public string $packageId,
        public string $zoneId,
        public DateTimeImmutable $startsAt,
        public DateTimeImmutable $endsAt,
        public string $address,
        public int $guests,
        public array $selections,
        public ?string $dietaryRestrictions,
        public bool $hasHealthRestrictions,
        /** Consentimiento expreso para compartir datos de salud con el aliado. */
        public ?DateTimeImmutable $sensitiveDataConsentAt,
        public ?string $notes,
        public ?InvoiceData $invoice,
        /** Versión de los T&C aceptada al enviar la solicitud (RF-21)… */
        public string $termsVersion,
        /** …y cuándo se aceptó. */
        public DateTimeImmutable $termsAcceptedAt,
        // Montos: instantánea calculada en el servidor al crear la solicitud.
        public Money $pricePerPerson,
        public Money $total,
        public Money $commission,
        public Money $allyPayout,
        public BookingStatus $status,
        public DateTimeImmutable $acceptanceDeadline,
        public ?DateTimeImmutable $paymentDeadline,
        /** Se avisa al comensal antes de cobrar: no es reembolsable (evento a 7 días o menos). */
        public bool $nonRefundable,
        public ?string $checkoutUrl,
        public ?string $rejectionReason,
        public ?DateTimeImmutable $cancelledAt,
        public ?CancelledBy $cancelledBy,
        public ?RefundOutcome $cancellation,
        /** Fuerza mayor: hasta cuándo se puede reprogramar sin costo. */
        public ?DateTimeImmutable $rescheduleUntil,
        public ?DateTimeImmutable $reminderSentAt,
        public ?DateTimeImmutable $acceptedAt,
        public ?DateTimeImmutable $paidAt,
        public ?DateTimeImmutable $completedAt,
        public ?DateTimeImmutable $settledAt,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        /** Versión para control de concurrencia optimista (la gestiona el repositorio). */
        public int $version,
        // ---- Operación del evento (F5). Con valor por omisión para no romper a quien construye props sin ellas. ----
        /**
         * Alérgenos declarados (P-05), sin repetir y en el orden de `Allergen`.
         *
         * @var list<Allergen>
         */
        public array $allergens = [],
        public AllergySeverity $allergySeverity = AllergySeverity::None,
        /** El aliado confirmó expresamente, al aceptar, que puede atender las alergias. */
        public ?DateTimeImmutable $allergiesConfirmedAt = null,
        /** Check-in del aliado (A-04): confirmó su asistencia, va en camino, inició y terminó. */
        public ?DateTimeImmutable $attendanceConfirmedAt = null,
        public ?DateTimeImmutable $onTheWayAt = null,
        public ?DateTimeImmutable $startedAt = null,
        public ?DateTimeImmutable $finishedAt = null,
    ) {}

    /**
     * Todas las propiedades por nombre (los objetos de valor se devuelven como objetos, no serializados).
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return get_object_vars($this);
    }

    /**
     * Copia con algunos campos cambiados (`{...props, ...patch}` del TS). Un valor `null` en el parche sí se aplica.
     * Las claves son nombres de propiedad; una clave desconocida lanza `Error` (es un bug).
     *
     * @param  array<string, mixed>  $patch
     */
    public function with(array $patch): self
    {
        return new self(...[...$this->toArray(), ...$patch]);
    }
}
