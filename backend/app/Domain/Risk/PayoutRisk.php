<?php

declare(strict_types=1);

namespace App\Domain\Risk;

use DateTimeImmutable;

/** Estado de pagos de un aliado en un momento dado (resultado de `PayoutGate::evaluate`). */
final readonly class PayoutRisk
{
    public function __construct(
        public PayoutRiskStatus $status,
        public ?PayoutRiskReason $reason,
        /** Hasta cuándo dura la retención (`held`); `null` si está libre o bloqueado hasta revisión. */
        public ?DateTimeImmutable $heldUntil,
        /** Retención activa que lo explica (la que el administrador puede liberar), si la hay. */
        public ?string $holdId,
    ) {}

    public static function clear(): self
    {
        return new self(PayoutRiskStatus::Clear, null, null, null);
    }
}
