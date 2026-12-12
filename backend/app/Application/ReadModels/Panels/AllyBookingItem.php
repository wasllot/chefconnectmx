<?php

declare(strict_types=1);

namespace App\Application\ReadModels\Panels;

use App\Domain\Booking\Allergen;
use App\Domain\Booking\AllergySeverity;
use App\Domain\Booking\BookingStatus;
use App\Domain\Shared\Locale;
use App\Domain\Shared\LocalizedText;
use App\Domain\Shared\Money;
use DateTimeImmutable;

/**
 * Una reserva vista por su aliado ("Hoy", bandeja de solicitudes y calendario). Los campos de F5 (detalle antes de aceptar,
 * alergias y check-in) tienen valor por omisión para no romper a quien arma la fila sin ellos.
 */
final readonly class AllyBookingItem
{
    /**
     * @param  list<BookingDish>  $dishes  Platillos elegidos, en el orden del paquete.
     * @param  list<Allergen>  $allergens  Solo con consentimiento de datos de salud (RF-08); si no, vacío.
     */
    public function __construct(
        public string $bookingId,
        public string $folio,
        public BookingStatus $status,
        public DateTimeImmutable $startsAt,
        public DateTimeImmutable $endsAt,
        public int $guests,
        public LocalizedText $packageName,
        public string $dinerName,
        public string $zoneName,
        public string $address,
        public Money $total,
        public Money $allyPayout,
        /** Solo si el comensal consintió compartir datos sensibles (RF-08); si no, `null`. */
        public ?string $dietaryRestrictions,
        public DateTimeImmutable $acceptanceDeadline,
        public ?DateTimeImmutable $paymentDeadline,
        public Locale $dinerLocale = Locale::Es,
        public ?string $notes = null,
        public array $dishes = [],
        public array $allergens = [],
        public AllergySeverity $allergySeverity = AllergySeverity::None,
        public ?DateTimeImmutable $allergiesConfirmedAt = null,
        public ?DateTimeImmutable $attendanceConfirmedAt = null,
        public ?DateTimeImmutable $onTheWayAt = null,
        public ?DateTimeImmutable $startedAt = null,
        public ?DateTimeImmutable $finishedAt = null,
        public ?string $rejectionReason = null,
    ) {}
}
