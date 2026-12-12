<?php

declare(strict_types=1);

namespace App\Application\ReadModels;

use App\Domain\Booking\Booking;

/** Reserva con los datos de las personas involucradas, lista para notificar o mostrar. */
final readonly class BookingView
{
    public function __construct(
        public Booking $booking,
        public BookingDiner $diner,
        public BookingAlly $ally,
        public BookingPackageRef $package,
        public BookingZoneRef $zone,
    ) {}
}
