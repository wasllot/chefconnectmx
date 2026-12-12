<?php

declare(strict_types=1);

namespace App\Application\ReadModels\Risk;

use App\Application\Ports\ClaimStatus;
use App\Domain\Booking\ClaimOutcome;
use App\Domain\Booking\ClaimType;
use App\Domain\Shared\Money;
use DateTimeImmutable;

/**
 * Reclamación completa (M-03): lo que reportó el comensal, la respuesta del aliado, la evidencia de ambos, los plazos y la
 * resolución con sus montos. La ven el comensal que la abrió, el aliado de la reserva y el administrador.
 */
final readonly class ClaimDetail
{
    /**
     * @param  list<ClaimEvidenceView>  $evidence
     */
    public function __construct(
        public string $id,
        public string $bookingId,
        public string $folio,
        public ClaimType $type,
        public ClaimStatus $status,
        public string $description,
        public string $dinerId,
        public string $openedByName,
        public string $allyId,
        public string $allyUserId,
        public string $allyName,
        public DateTimeImmutable $createdAt,
        public ?DateTimeImmutable $allyResponseDeadline,
        public ?string $allyResponse,
        public ?DateTimeImmutable $allyRespondedAt,
        public array $evidence,
        public ?string $resolution,
        public ?ClaimOutcome $outcome,
        public ?Money $refundAmount,
        public ?Money $creditAmount,
        public Money $allyCharge,
        public ?string $refundId,
        public ?DateTimeImmutable $resolvedAt,
        public ?string $resolvedByName,
        /** Total de la reserva. */
        public Money $paidTotal,
        /** Pago al aliado de la reserva (tope del descuento). */
        public Money $allyPayout,
        /** Lo que aún se puede devolver del pago aprobado (pagado − reembolsos pedidos o ejecutados). */
        public Money $refundable,
    ) {}
}
