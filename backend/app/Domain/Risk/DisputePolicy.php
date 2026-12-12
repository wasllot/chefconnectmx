<?php

declare(strict_types=1);

namespace App\Domain\Risk;

use App\Domain\Rules\RiskRules;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\MexicoTime;
use App\Domain\Shared\Result;
use DateTimeImmutable;

/** Reglas de los contracargos (M-04). Funciones puras. */
final class DisputePolicy
{
    /**
     * Fecha límite para documentar: `RiskRules::$disputeResponseDays` días corridos desde que se abrió o, si la pasarela informa
     * un plazo más corto, ese (Mercado Pago cuenta en días corridos y no espera).
     */
    public static function deadline(DateTimeImmutable $openedAt, ?DateTimeImmutable $providerDeadline, RiskRules $rules): DateTimeImmutable
    {
        $ours = MexicoTime::addDays($openedAt, $rules->disputeResponseDays);

        return $providerDeadline !== null && $providerDeadline < $ours ? $providerDeadline : $ours;
    }

    /**
     * Cambio de estado decidido por el administrador.
     *
     * @return Result<null>
     */
    public static function transition(DisputeStatus $from, DisputeStatus $to): Result
    {
        if (! $from->canMoveTo($to)) {
            return Result::fail(ErrorCode::InvalidTransition, "El contracargo no puede pasar de {$from->value} a {$to->value}", [
                'from' => $from->value,
                'to' => $to->value,
            ]);
        }

        return Result::ok();
    }

    /** Horas que faltan para el plazo (negativo si ya venció), con un decimal. */
    public static function hoursLeft(DateTimeImmutable $deadline, DateTimeImmutable $now): float
    {
        return round(MexicoTime::hoursBetween($now, $deadline), 1);
    }
}
