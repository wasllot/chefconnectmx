<?php

declare(strict_types=1);

namespace App\Domain\Risk;

use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Result;
use DateTimeImmutable;

/**
 * ¿Se le puede pagar hoy a un aliado? (M-06). Funciones puras.
 *
 * Prioridad: la lista de bloqueo y la regla de velocidad **bloquean** hasta revisión; un cambio reciente de CLABE **retiene**
 * hasta que se cumpla su plazo (si hay varios, manda el que termina más tarde).
 */
final class PayoutGate
{
    /**
     * @param  list<ActiveHold>  $holds  Retenciones registradas y no liberadas.
     */
    public static function evaluate(array $holds, bool $clabeBlocklisted, DateTimeImmutable $now): PayoutRisk
    {
        if ($clabeBlocklisted) {
            return new PayoutRisk(PayoutRiskStatus::Blocked, PayoutRiskReason::Blocklist, null, null);
        }

        $held = null;
        foreach ($holds as $hold) {
            if (! $hold->isInForce($now)) {
                continue;
            }
            if ($hold->kind === PayoutHoldKind::Velocity) {
                return new PayoutRisk(PayoutRiskStatus::Blocked, PayoutRiskReason::Velocity, null, $hold->id);
            }
            if ($held === null || ($hold->heldUntil !== null && $held->heldUntil !== null && $hold->heldUntil > $held->heldUntil)) {
                $held = $hold;
            }
        }

        return $held === null
            ? PayoutRisk::clear()
            : new PayoutRisk(PayoutRiskStatus::Held, PayoutRiskReason::ClabeChange, $held->heldUntil, $held->id);
    }

    /**
     * Error claro para quien intenta registrar un pago: `payout_blocked` o `payout_on_hold` (con la causa y hasta cuándo).
     *
     * @return Result<null>
     */
    public static function check(PayoutRisk $risk): Result
    {
        return match ($risk->status) {
            PayoutRiskStatus::Clear => Result::ok(),
            PayoutRiskStatus::Blocked => Result::fail(ErrorCode::PayoutBlocked, 'Los pagos a este aliado están bloqueados hasta revisión', [
                'reason' => $risk->reason?->value,
            ]),
            PayoutRiskStatus::Held => Result::fail(ErrorCode::PayoutOnHold, 'El pago a este aliado está retenido por un cambio reciente de CLABE', [
                'reason' => $risk->reason?->value,
                'until' => $risk->heldUntil?->format('Y-m-d\TH:i:s.v\Z'),
            ]),
        };
    }
}
