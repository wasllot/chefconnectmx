<?php

declare(strict_types=1);

namespace App\Application\ReadModels\Risk;

use App\Domain\Shared\LocalizedText;
use App\Domain\Shared\Money;
use DateTimeImmutable;

/**
 * Hechos de la reserva para el paquete de evidencia de un contracargo: aceptación de T&C, aceptación y pago, el servicio y, si ya
 * existen, el check-in del aliado y la confirmación de alergias (columnas que agrega otra área; si aún no existen, llegan en null).
 */
final readonly class DisputeBookingFacts
{
    public function __construct(
        public string $folio,
        public string $status,
        public DateTimeImmutable $requestedAt,
        public string $termsVersion,
        public DateTimeImmutable $termsAcceptedAt,
        public ?DateTimeImmutable $acceptedAt,
        public ?DateTimeImmutable $paidAt,
        public DateTimeImmutable $startsAt,
        public DateTimeImmutable $endsAt,
        public ?DateTimeImmutable $completedAt,
        public string $address,
        public string $zoneName,
        public int $guests,
        public LocalizedText $packageName,
        public Money $total,
        public string $dinerName,
        public string $dinerEmail,
        public string $dinerPhone,
        public string $allyName,
        public string $allyType,
        public ?DateTimeImmutable $onTheWayAt,
        public ?DateTimeImmutable $startedAt,
        public ?DateTimeImmutable $finishedAt,
        public ?string $allergens,
        public ?string $allergySeverity,
        public ?DateTimeImmutable $allergiesConfirmedAt,
    ) {}
}
