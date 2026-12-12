<?php

declare(strict_types=1);

namespace App\Application\UseCases\Claims;

use App\Application\Actor;
use App\Domain\Booking\ClaimOutcome;
use App\Domain\Shared\Money;

/**
 * Resolución de una reclamación por el administrador (`ResolveClaimInput` del TS) con su resultado tipificado (M-03).
 * Sin `outcome` se resuelve como "sin cambio" (el contrato anterior solo mandaba el texto).
 */
final readonly class ResolveClaimInput
{
    /**
     * @param  ?Money  $amount  Reembolso parcial o crédito; se ignora en reembolso total.
     * @param  ?Money  $allyCharge  Descuento al aliado (de sus pagos futuros); solo con un reembolso.
     */
    public function __construct(
        public string $claimId,
        public Actor $actor,
        public string $resolution,
        public ClaimOutcome $outcome = ClaimOutcome::NoChange,
        public ?Money $amount = null,
        public ?Money $allyCharge = null,
    ) {}
}
