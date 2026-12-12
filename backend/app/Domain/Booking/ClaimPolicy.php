<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use App\Domain\Rules\BusinessRules;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\MexicoTime;
use App\Domain\Shared\Result;
use DateTimeImmutable;

/** Reclamaciones y momento de pago al aliado (RF-12), equivale a `booking/claims.ts`. Funciones puras. */
final class ClaimPolicy
{
    /** Fecha límite para reclamar: el incumplimiento, 1 h después del servicio; salud o daños, 24 h (RF-12). */
    public static function deadline(ClaimType $type, DateTimeImmutable $serviceEndsAt, BusinessRules $rules): DateTimeImmutable
    {
        $hours = match ($type) {
            ClaimType::Noncompliance => $rules->claimWindowHours->noncompliance,
            ClaimType::Health => $rules->claimWindowHours->health,
            ClaimType::Damage => $rules->claimWindowHours->damage,
        };

        return MexicoTime::addHours($serviceEndsAt, $hours);
    }

    /**
     * Se puede reclamar desde que inicia el servicio hasta que vence la ventana del tipo de reclamo,
     * y solo una reserva pagada (`confirmed` o `completed`).
     *
     * @return Result<null>
     */
    public static function canOpen(Booking $booking, ClaimType $type, DateTimeImmutable $now, BusinessRules $rules): Result
    {
        $props = $booking->props;
        $paid = $props->status === BookingStatus::Confirmed || $props->status === BookingStatus::Completed;
        if (! $paid || $now < $props->startsAt || $now > self::deadline($type, $props->endsAt, $rules)) {
            return Result::fail(ErrorCode::ClaimWindowClosed, 'La ventana para reclamar ya cerró');
        }

        return Result::ok();
    }

    /**
     * ¿Corresponde pagar ya al aliado? Servicio concluido, 48 h cumplidas y sin reclamación abierta
     * (una reclamación abierta retiene el pago hasta que el administrador la resuelve).
     */
    public static function isPayoutDue(Booking $booking, DateTimeImmutable $now, bool $hasOpenClaim, BusinessRules $rules): bool
    {
        return $booking->status() === BookingStatus::Completed
            && ! $hasOpenClaim
            && $now >= Deadlines::payoutDueAt($booking->props->endsAt, $rules);
    }
}
