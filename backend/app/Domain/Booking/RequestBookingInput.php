<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use App\Domain\Pricing\Quote;
use DateTimeImmutable;

/** Datos para crear una solicitud de reserva con `Booking::request()`. */
final readonly class RequestBookingInput
{
    /**
     * @param  list<BookingSelection>  $selections
     * @param  list<Allergen>  $allergens  Alérgenos declarados (P-05); se validan con su gravedad en `Booking::request()`.
     */
    public function __construct(
        public string $id,
        public string $folio,
        public string $dinerId,
        public string $allyId,
        public string $packageId,
        public string $zoneId,
        public DateTimeImmutable $startsAt,
        public int $durationMinutes,
        public string $address,
        public Quote $quote,
        public array $selections,
        public ?string $dietaryRestrictions,
        public bool $hasHealthRestrictions,
        public ?DateTimeImmutable $sensitiveDataConsentAt,
        public ?string $notes,
        public ?InvoiceData $invoice,
        public string $termsVersion,
        public DateTimeImmutable $now,
        public array $allergens = [],
        public AllergySeverity $allergySeverity = AllergySeverity::None,
    ) {}
}
