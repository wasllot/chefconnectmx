<?php

declare(strict_types=1);

namespace App\Application\UseCases\Bookings;

use App\Domain\Booking\Allergen;
use App\Domain\Booking\AllergySeverity;
use App\Domain\Booking\BookingSelection;
use App\Domain\Booking\InvoiceData;
use DateTimeImmutable;

/** Solicitud de reserva (`SubmitBookingRequestInput` del TS). `dinerId` sale del token, nunca del cuerpo de la petición. */
final readonly class SubmitBookingRequestInput
{
    /**
     * @param  list<BookingSelection>  $selections
     * @param  bool  $healthConsent  Consentimiento expreso para compartir datos de salud con el aliado.
     * @param  list<Allergen>  $allergens  Alérgenos de la lista cerrada (P-05); con ellos, la gravedad no puede ser `none`.
     */
    public function __construct(
        public string $dinerId,
        public string $allyId,
        public string $packageId,
        public string $zoneId,
        public DateTimeImmutable $startsAt,
        public string $address,
        public int $guests,
        public array $selections,
        public ?string $dietaryRestrictions,
        public bool $hasHealthRestrictions,
        public bool $healthConsent,
        public ?string $notes,
        public ?InvoiceData $invoice,
        public bool $acceptedTerms,
        public array $allergens = [],
        public AllergySeverity $allergySeverity = AllergySeverity::None,
    ) {}
}
