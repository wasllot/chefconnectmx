<?php

declare(strict_types=1);

namespace App\Application\UseCases\PayoutRisk;

use App\Application\Ports\Repositories;
use App\Domain\Risk\PayoutGate;
use App\Domain\Risk\PayoutRisk;
use DateTimeImmutable;

/** Estado de pagos de un aliado dentro de una transacción (lo usa `RegisterPayout` antes de liquidar). */
final class PayoutRiskAssessor
{
    public static function assess(Repositories $r, string $allyId, DateTimeImmutable $now): PayoutRisk
    {
        return PayoutGate::evaluate(
            $r->payoutRisk->unreleasedHolds($allyId),
            $r->payoutRisk->isCurrentClabeBlocklisted($allyId),
            $now,
        );
    }
}
