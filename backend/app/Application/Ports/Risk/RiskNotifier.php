<?php

declare(strict_types=1);

namespace App\Application\Ports\Risk;

use App\Application\Ports\Recipient;
use App\Domain\Shared\Money;
use DateTimeImmutable;

/**
 * Avisos de dinero y riesgo (F5). Son de mejor esfuerzo: quien los llama usa `BestEffort` (un correo caído no revierte nada).
 * Los avisos al equipo van al buzón `SUPPORT_EMAIL`, en español.
 */
interface RiskNotifier
{
    /** Llegó un contracargo: al equipo y, si se conoce la reserva, al aliado (su pago queda retenido). */
    public function disputeOpened(?string $folio, Money $amount, DateTimeImmutable $deadline, ?Recipient $ally): void;

    /** El aliado cambió su CLABE: se le avisa (si no fue él, es la señal de una toma de cuenta) y cuánto se retiene su pago. */
    public function clabeChanged(Recipient $ally, string $last4, ?DateTimeImmutable $heldUntil, bool $blocked): void;

    /** El aliado respondió una reclamación: al equipo, para resolverla. */
    public function claimAnswered(string $folio, string $allyName): void;
}
