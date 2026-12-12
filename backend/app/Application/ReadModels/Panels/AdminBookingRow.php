<?php

declare(strict_types=1);

namespace App\Application\ReadModels\Panels;

use App\Domain\Ally\AllyType;
use App\Domain\Booking\BookingStatus;
use App\Domain\Shared\LocalizedText;
use App\Domain\Shared\Money;
use DateTimeImmutable;

/** Fila de la tabla de reservas del administrador. */
final readonly class AdminBookingRow
{
    public function __construct(
        public string $id,
        public string $folio,
        public BookingStatus $status,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $startsAt,
        public DateTimeImmutable $endsAt,
        public int $guests,
        public Money $total,
        public Money $commission,
        public Money $allyPayout,
        public DateTimeImmutable $acceptanceDeadline,
        public ?DateTimeImmutable $paymentDeadline,
        public ?DateTimeImmutable $paidAt,
        public ?DateTimeImmutable $cancelledAt,
        public ?string $cancelledBy,
        public string $dinerId,
        public string $dinerName,
        public string $dinerEmail,
        public string $allyId,
        public string $allyName,
        public string $allySlug,
        public AllyType $allyType,
        public string $packageId,
        public LocalizedText $packageName,
        public string $zoneId,
        public string $zoneSlug,
        public string $zoneName,
        public bool $hasOpenClaim,
        public bool $hasReview,
    ) {}
}
