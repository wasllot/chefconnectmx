<?php

declare(strict_types=1);

namespace App\Domain\Risk;

use App\Domain\Shared\Money;
use DateTimeImmutable;

/**
 * Lo que reporta la pasarela de un contracargo, consultado a su API (nunca se confía en el cuerpo del webhook). Equivale a la
 * respuesta de `GET /v1/chargebacks/{id}` de Mercado Pago, reducida a lo que usamos.
 */
final readonly class ChargebackSnapshot
{
    /**
     * @param  list<string>  $providerPaymentIds  Pagos disputados (Mercado Pago puede agrupar varios; usamos el primero que conozcamos).
     * @param  ?string  $providerStatus  Estado de la documentación en la pasarela (`pending`, `review_pending`…), tal cual.
     * @param  ?DateTimeImmutable  $documentationDeadline  Fecha límite que fija la pasarela para documentar, si la informa.
     * @param  array<string, mixed>  $raw  Respuesta original (para la bitácora y el paquete de evidencia).
     */
    public function __construct(
        public string $provider,
        public string $providerChargebackId,
        public array $providerPaymentIds,
        public Money $amount,
        public string $currency,
        public ?string $providerStatus,
        public ?string $reason,
        public ?DateTimeImmutable $documentationDeadline,
        public DateTimeImmutable $createdAt,
        public array $raw,
    ) {}
}
