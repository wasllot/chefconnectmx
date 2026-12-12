<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use App\Domain\Pricing\PriceTiers;
use App\Domain\Rules\BusinessRules;
use App\Domain\Shared\GatewayFeeBearer;
use App\Domain\Shared\MexicoTime;
use App\Domain\Shared\Money;
use App\Domain\Shared\RoundingMode;

/** Política de cancelación (RF-11, T&C v2), equivale a `booking/cancellation.ts`. */
final class CancellationPolicy
{
    private const FULL_REFUND_BPS = 10_000;

    /**
     * Evalúa una cancelación.
     *
     * Contabilidad: lo que Mercado Pago deposita es `total − comisión de pasarela`. De ahí salen
     * el reembolso, el pago al aliado y la comisión de ChefConnectMX, de modo que
     * `refund + allyPayout + commission = total − gatewayFee` (verificado en las pruebas).
     *
     * Supuesto documentado: si lo retenido es tan poco que el reembolso no alcanza para cubrir la
     * comisión de la pasarela, el faltante lo absorbe ChefConnectMX (nunca el aliado).
     *
     * - Sin pago: `NoChargeOutcome`.
     * - Fuerza mayor: `RescheduleOutcome` (reprogramar sin costo dentro de `rescheduleWindowMonths`).
     * - Cancela el aliado: reembolso total al comensal; la comisión de la pasarela se le cobra al aliado.
     * - Cancela el comensal: tramos por anticipación (más de 20 días 100 %, más de 7 días 50 %, si no 0 %).
     */
    public static function evaluate(CancellationInput $input, BusinessRules $rules): CancellationOutcome
    {
        if (! $input->paid) {
            return new NoChargeOutcome;
        }

        if ($input->reason === CancellationReason::ForceMajeure) {
            return new RescheduleOutcome(
                MexicoTime::addMonths($input->cancelledAt, $rules->cancellation->rescheduleWindowMonths),
            );
        }

        return $input->party === CancelledBy::Ally
            ? self::evaluateAllyCancellation($input)
            : self::evaluateDinerCancellation($input, $rules);
    }

    private static function evaluateAllyCancellation(CancellationInput $input): RefundOutcome
    {
        return new RefundOutcome(
            party: CancelledBy::Ally,
            tier: RefundTier::AllyFault,
            refund: $input->total,
            retained: Money::zero(),
            commission: Money::zero(),
            allyPayout: Money::zero(),
            allyCharge: $input->gatewayFee,
            gatewayFeeBearer: GatewayFeeBearer::Ally,
            offerAlternativeAlly: true,
        );
    }

    private static function evaluateDinerCancellation(CancellationInput $input, BusinessRules $rules): RefundOutcome
    {
        $cancellation = $rules->cancellation;
        $daysUntilService = MexicoTime::daysBetween($input->cancelledAt, $input->startsAt);

        if ($daysUntilService > $cancellation->fullRefundMoreThanDays) {
            [$tier, $refundBps] = [RefundTier::Full, self::FULL_REFUND_BPS];
        } elseif ($daysUntilService > $cancellation->partialRefundMoreThanDays) {
            [$tier, $refundBps] = [RefundTier::Partial, $cancellation->partialRefundBps];
        } else {
            [$tier, $refundBps] = [RefundTier::None, 0];
        }

        $refundable = $input->total->percentage($refundBps, RoundingMode::Floor);
        $retained = $input->total->subtract($refundable);
        $refund = $refundable->subtract($input->gatewayFee)->max(Money::zero());
        $split = PriceTiers::splitCommission($retained, $rules->commissionBps);

        return new RefundOutcome(
            party: CancelledBy::Diner,
            tier: $tier,
            refund: $refund,
            retained: $retained,
            commission: $split->commission,
            allyPayout: $split->allyPayout,
            allyCharge: Money::zero(),
            gatewayFeeBearer: $refund->isPositive() ? GatewayFeeBearer::Diner : GatewayFeeBearer::Platform,
            offerAlternativeAlly: false,
        );
    }
}
