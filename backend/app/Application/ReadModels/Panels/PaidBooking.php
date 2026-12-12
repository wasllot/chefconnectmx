<?php

declare(strict_types=1);

namespace App\Application\ReadModels\Panels;

use App\Domain\Ally\AllyType;
use App\Domain\Booking\BookingStatus;
use App\Domain\Shared\Money;
use DateTimeImmutable;

/** Una reserva pagada en el periodo (GMV y comisión se cuentan por la fecha de pago). */
final readonly class PaidBooking
{
    public function __construct(
        public DateTimeImmutable $paidAt,
        public BookingStatus $status,
        public Money $total,
        public Money $commission,
        public string $zoneId,
        public string $zoneSlug,
        public string $zoneName,
        public AllyType $allyType,
    ) {}

    /** ¿Su comisión cuenta como ingreso? (no si la reserva terminó cancelada o reembolsada). */
    public function keepsCommission(): bool
    {
        return $this->status !== BookingStatus::Cancelled && $this->status !== BookingStatus::Refunded;
    }
}
