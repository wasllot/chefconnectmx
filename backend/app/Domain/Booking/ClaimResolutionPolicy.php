<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use App\Domain\Rules\RiskRules;
use App\Domain\Shared\Err;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\MexicoTime;
use App\Domain\Shared\Money;
use App\Domain\Shared\Result;
use DateTimeImmutable;

/**
 * Plazos y resultados de una reclamación (M-03). Funciones puras.
 *
 * - El comensal reclama dentro de la ventana de su tipo (`ClaimPolicy::deadline`) y adjunta su evidencia al abrirla.
 * - El aliado responde (versión y evidencia) dentro de `RiskRules::$claimAllyResponseHours` desde que se abrió, una sola vez.
 * - El administrador resuelve con un resultado tipificado. Los montos se validan contra lo que de verdad se puede devolver
 *   (lo pagado menos lo ya reembolsado) y el cargo al aliado nunca excede su pago de la reserva ni lo que se devuelve.
 */
final class ClaimResolutionPolicy
{
    /** Fecha límite para que el aliado responda. */
    public static function allyResponseDeadline(DateTimeImmutable $openedAt, RiskRules $rules): DateTimeImmutable
    {
        return MexicoTime::addHours($openedAt, $rules->claimAllyResponseHours);
    }

    /**
     * ¿Puede el aliado responder ahora? Solo con la reclamación abierta, sin respuesta previa y antes del plazo.
     *
     * @return Result<null>
     */
    public static function canRespond(bool $isOpen, ?DateTimeImmutable $respondedAt, DateTimeImmutable $deadline, DateTimeImmutable $now): Result
    {
        if (! $isOpen || $respondedAt !== null || $now > $deadline) {
            return Result::fail(ErrorCode::ClaimResponseClosed, 'El plazo para responder ya cerró o ya se respondió', [
                'deadline' => $deadline->format(DATE_ATOM),
            ]);
        }

        return Result::ok();
    }

    /**
     * Valida el resultado elegido y calcula los montos definitivos.
     *
     * @param  ?Money  $amount  Monto que captura el administrador: obligatorio en reembolso parcial y crédito; se ignora en
     *                          reembolso total (se devuelve todo lo reembolsable) y debe faltar en "sin cambio".
     * @param  Money  $allyCharge  Lo que se descuenta al aliado; solo acompaña a un reembolso.
     * @param  Money  $refundable  Lo pagado menos lo ya reembolsado (o pedido) sobre el pago aprobado.
     * @param  Money  $paidTotal  Total pagado de la reserva (tope del crédito).
     * @param  Money  $allyPayout  Pago al aliado de esa reserva (tope del cargo).
     * @return Result<ClaimSettlement>
     */
    public static function settle(
        ClaimOutcome $outcome,
        ?Money $amount,
        Money $allyCharge,
        Money $refundable,
        Money $paidTotal,
        Money $allyPayout,
    ): Result {
        if ($allyCharge->isNegative() || ($amount !== null && $amount->isNegative())) {
            return self::invalid('Los montos no pueden ser negativos');
        }

        $zero = Money::zero();
        if ($outcome === ClaimOutcome::NoChange) {
            if (($amount !== null && ! $amount->isZero()) || ! $allyCharge->isZero()) {
                return self::invalid('Sin cambio no lleva montos');
            }

            return Result::ok(new ClaimSettlement($outcome, $zero, $zero, $zero));
        }

        if ($outcome === ClaimOutcome::Credit) {
            if ($amount === null || ! $amount->isPositive() || $amount->compare($paidTotal) > 0) {
                return self::invalid('El crédito debe ser positivo y no mayor a lo pagado', ['maxCents' => $paidTotal->cents]);
            }
            if (! $allyCharge->isZero()) {
                return self::invalid('El descuento al aliado solo acompaña a un reembolso');
            }

            return Result::ok(new ClaimSettlement($outcome, $zero, $amount, $zero));
        }

        if ($outcome === ClaimOutcome::FullRefund) {
            $refund = $refundable;
            if (! $refund->isPositive()) {
                return self::invalid('No queda nada por reembolsar de este pago');
            }
        } else {
            if ($amount === null || ! $amount->isPositive() || $amount->compare($refundable) > 0) {
                return self::invalid('El reembolso debe ser positivo y no mayor a lo reembolsable', ['maxCents' => $refundable->cents]);
            }
            $refund = $amount;
        }

        if ($allyCharge->compare($refund) > 0 || $allyCharge->compare($allyPayout) > 0) {
            return self::invalid('El descuento al aliado no puede exceder el reembolso ni su pago de la reserva', [
                'maxCents' => $refund->min($allyPayout)->cents,
            ]);
        }

        return Result::ok(new ClaimSettlement($outcome, $refund, $zero, $allyCharge));
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private static function invalid(string $message, array $details = []): Err
    {
        return Result::fail(ErrorCode::ClaimResolutionInvalid, $message, $details);
    }
}
