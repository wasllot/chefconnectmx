<?php

declare(strict_types=1);

namespace App\Application\ReadModels\Risk;

use App\Domain\Risk\DisputeStatus;
use App\Domain\Shared\Money;
use DateTimeImmutable;

/** Contracargo tal como lo ve el administrador (lista y detalle). Sin reserva = no se pudo asociar a un pago conocido. */
final readonly class DisputeRow
{
    public function __construct(
        public string $id,
        public ?string $bookingId,
        public ?string $folio,
        public ?string $allyId,
        public ?string $allyName,
        public ?string $dinerName,
        public string $provider,
        public string $providerDisputeId,
        public ?string $providerPaymentId,
        public DisputeStatus $status,
        public ?string $providerStatus,
        public Money $amount,
        public ?string $reason,
        public DateTimeImmutable $openedAt,
        public DateTimeImmutable $deadlineAt,
        public ?DateTimeImmutable $submittedAt,
        public ?DateTimeImmutable $resolvedAt,
        public ?string $resolution,
        public ?string $resolvedByName,
        /** ¿Ya se le pagó al aliado esa reserva? (entonces la retención ya no alcanza ese pago). */
        public bool $allyPaid,
    ) {}
}
