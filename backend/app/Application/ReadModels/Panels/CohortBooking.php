<?php

declare(strict_types=1);

namespace App\Application\ReadModels\Panels;

use App\Domain\Ally\AllyType;
use App\Domain\Booking\BookingStatus;
use App\Domain\Shared\Money;
use DateTimeImmutable;

/** Una reserva de la cohorte de un periodo (creada en él), con lo necesario para el embudo y las tasas. */
final readonly class CohortBooking
{
    public function __construct(
        public BookingStatus $status,
        public DateTimeImmutable $createdAt,
        public ?DateTimeImmutable $acceptedAt,
        public ?DateTimeImmutable $paidAt,
        public ?DateTimeImmutable $completedAt,
        /** Última modificación: en una reserva rechazada o vencida (estados finales) es el momento del rechazo o vencimiento. */
        public DateTimeImmutable $updatedAt,
        public ?string $cancelledBy,
        public ?string $rejectionReason,
        public string $zoneId,
        public string $zoneSlug,
        public string $zoneName,
        public AllyType $allyType,
        public Money $total,
    ) {}
}
