<?php

declare(strict_types=1);

namespace App\Application\Ports\Risk;

use App\Domain\Shared\Money;
use DateTimeImmutable;

/** Contracargo nuevo (nace `open`). */
final readonly class NewDispute
{
    /**
     * @param  array<string, mixed>  $raw  Respuesta de la pasarela.
     */
    public function __construct(
        public string $id,
        public ?string $bookingId,
        public ?string $paymentId,
        public string $provider,
        public string $providerDisputeId,
        public ?string $providerPaymentId,
        public ?string $providerStatus,
        public Money $amount,
        public string $currency,
        public ?string $reason,
        public DateTimeImmutable $openedAt,
        public DateTimeImmutable $deadlineAt,
        public array $raw,
    ) {}
}
