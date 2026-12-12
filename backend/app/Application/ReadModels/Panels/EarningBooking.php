<?php

declare(strict_types=1);

namespace App\Application\ReadModels\Panels;

use App\Domain\Booking\BookingStatus;
use App\Domain\Shared\LocalizedText;
use App\Domain\Shared\Money;
use DateTimeImmutable;

/** Una reserva pagada del aliado con lo que le toca y, si ya se liquidó, en qué pago. */
final readonly class EarningBooking
{
    public function __construct(
        public string $bookingId,
        public string $folio,
        public BookingStatus $status,
        public DateTimeImmutable $startsAt,
        public DateTimeImmutable $endsAt,
        public LocalizedText $packageName,
        public int $guests,
        public Money $total,
        public Money $commission,
        public Money $allyPayout,
        public bool $hasOpenClaim,
        public ?string $payoutId,
        public ?DateTimeImmutable $payoutPaidAt,
    ) {}
}
