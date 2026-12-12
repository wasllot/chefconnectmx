<?php

declare(strict_types=1);

namespace App\Application\ReadModels\Panels;

use App\Domain\Booking\BookingStatus;

/** Historia completa de una reserva para soporte: fechas propias, pagos, reembolsos, reclamación, reseña, liquidación y bitácora. */
final readonly class BookingTimeline
{
    /**
     * @param  list<TimelineEvent>  $events  En orden cronológico.
     */
    public function __construct(
        public string $bookingId,
        public string $folio,
        public BookingStatus $status,
        public array $events,
    ) {}
}
