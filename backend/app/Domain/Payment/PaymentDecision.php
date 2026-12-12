<?php

declare(strict_types=1);

namespace App\Domain\Payment;

/**
 * Decisión sobre un pago reportado por la pasarela (`PaymentDecision` del TS):
 * confirmar, ignorar (con motivo) o marcar una anomalía. Se construye con `confirm()`, `ignore()` o `flag()`.
 *
 * `reason` solo viene con `Ignore` y `anomaly` solo con `Flag`.
 */
final readonly class PaymentDecision
{
    private function __construct(
        public PaymentAction $action,
        public ?PaymentIgnoreReason $reason = null,
        public ?PaymentAnomaly $anomaly = null,
    ) {}

    public static function confirm(): self
    {
        return new self(PaymentAction::Confirm);
    }

    public static function ignore(PaymentIgnoreReason $reason): self
    {
        return new self(PaymentAction::Ignore, reason: $reason);
    }

    public static function flag(PaymentAnomaly $anomaly): self
    {
        return new self(PaymentAction::Flag, anomaly: $anomaly);
    }
}
