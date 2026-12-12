<?php

declare(strict_types=1);

namespace App\Application\UseCases\Money;

use App\Domain\Shared\Money;

/** Liquidación registrada (`RegisterPayoutOutput` del TS): lo que suman las reservas, lo descontado y lo transferido. */
final readonly class RegisterPayoutOutput
{
    public function __construct(
        public string $payoutId,
        public Money $gross,
        public Money $deductions,
        public Money $net,
    ) {}
}
