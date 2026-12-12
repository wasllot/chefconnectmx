<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use App\Domain\Rules\BusinessRules;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\MexicoTime;
use App\Domain\Shared\Result;
use DateTimeImmutable;

/** Plazos de la reserva (RF-07, RF-08, RF-10), equivale a `booking/deadlines.ts`. Funciones puras. */
final class Deadlines
{
    /**
     * Ventana (en horas) para responder o pagar, medida desde `$reference`.
     * Si el evento está a menos de `urgentThresholdHours`, la ventana se acorta (6 h en vez de 24 h).
     */
    public static function responseWindowHours(DateTimeImmutable $reference, DateTimeImmutable $startsAt, BusinessRules $rules): int
    {
        return MexicoTime::hoursBetween($reference, $startsAt) < $rules->urgentThresholdHours
            ? $rules->urgentWindowHours
            : $rules->responseWindowHours;
    }

    /** Fecha límite para que el aliado acepte o rechace la solicitud. */
    public static function acceptanceDeadline(DateTimeImmutable $requestedAt, DateTimeImmutable $startsAt, BusinessRules $rules): DateTimeImmutable
    {
        return MexicoTime::addHours($requestedAt, self::responseWindowHours($requestedAt, $startsAt, $rules));
    }

    /** Fecha límite para que el comensal pague tras la aceptación (también vence el enlace de pago). */
    public static function paymentDeadline(DateTimeImmutable $acceptedAt, DateTimeImmutable $startsAt, BusinessRules $rules): DateTimeImmutable
    {
        return MexicoTime::addHours($acceptedAt, self::responseWindowHours($acceptedAt, $startsAt, $rules));
    }

    /**
     * Anticipación mínima de 48 horas (RF-07).
     *
     * @return Result<null>
     */
    public static function validateLeadTime(DateTimeImmutable $requestedAt, DateTimeImmutable $startsAt, BusinessRules $rules): Result
    {
        $leadHours = MexicoTime::hoursBetween($requestedAt, $startsAt);

        return $leadHours >= $rules->minLeadTimeHours
            ? Result::ok()
            : Result::fail(ErrorCode::LeadTimeTooShort, 'La reserva requiere más anticipación', [
                'minimumHours' => $rules->minLeadTimeHours,
                'leadHours' => $leadHours,
            ]);
    }

    /**
     * Una reserva a 7 días o menos no es reembolsable: se avisa al comensal antes de cobrar (RF-10).
     * Usa el mismo umbral que el tramo "sin reembolso" de la política de cancelación.
     */
    public static function isNonRefundable(DateTimeImmutable $chargedAt, DateTimeImmutable $startsAt, BusinessRules $rules): bool
    {
        return MexicoTime::daysBetween($chargedAt, $startsAt) <= $rules->cancellation->partialRefundMoreThanDays;
    }

    /** Fecha en que se debe liquidar al aliado: 48 h después de terminar el servicio. */
    public static function payoutDueAt(DateTimeImmutable $serviceEndsAt, BusinessRules $rules): DateTimeImmutable
    {
        return MexicoTime::addHours($serviceEndsAt, $rules->payoutDelayHours);
    }
}
