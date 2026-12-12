<?php

declare(strict_types=1);

namespace App\Http\Presenters;

use App\Application\UseCases\Bookings\CancelBookingOutput;
use App\Domain\Booking\CancellationOutcome;
use App\Domain\Booking\RefundOutcome;
use App\Domain\Booking\RescheduleOutcome;

/**
 * Desenlaces de una cancelación en JSON (acuerdo 5 de docs/API.md). Siempre llevan `kind`:
 *
 * - `refund`: `{ kind, party, tier, refund, retained, commission, allyPayout, allyCharge, gatewayFeeBearer, offerAlternativeAlly }`
 *   con los montos en **centavos enteros** (las claves del TS, no las `…Cents` de la base).
 * - `reschedule`: `{ kind, rescheduleUntil }` (ISO‑8601 UTC con `Z`).
 * - `no_charge`: `{ kind }`.
 *
 * `BookingPresenter` lo usa para `booking.cancellation` (que solo puede ser `refund` o `null`) y `POST /bookings/{folio}/cancel`
 * para `CancelBookingOutput`.
 */
final class CancellationPresenter
{
    /**
     * @return array{kind: 'refund', party: string, tier: string, refund: int, retained: int, commission: int, allyPayout: int, allyCharge: int, gatewayFeeBearer: string, offerAlternativeAlly: bool}
     */
    public static function refund(RefundOutcome $outcome): array
    {
        return [
            'kind' => 'refund',
            'party' => $outcome->party->value,
            'tier' => $outcome->tier->value,
            'refund' => $outcome->refund->cents,
            'retained' => $outcome->retained->cents,
            'commission' => $outcome->commission->cents,
            'allyPayout' => $outcome->allyPayout->cents,
            'allyCharge' => $outcome->allyCharge->cents,
            'gatewayFeeBearer' => $outcome->gatewayFeeBearer->value,
            'offerAlternativeAlly' => $outcome->offerAlternativeAlly,
        ];
    }

    /** @return array<string, mixed> `RefundOutcome`, `RescheduleOutcome` o `NoChargeOutcome` (ver el docblock de la clase). */
    public static function outcome(CancellationOutcome $outcome): array
    {
        if ($outcome instanceof RefundOutcome) {
            return self::refund($outcome);
        }
        if ($outcome instanceof RescheduleOutcome) {
            return ['kind' => $outcome->kind()->value, 'rescheduleUntil' => Json::date($outcome->rescheduleUntil)];
        }

        return ['kind' => $outcome->kind()->value];
    }

    /** @return array{outcome: array<string, mixed>, status: string} `CancelBookingOutput` del TS. */
    public static function cancelOutput(CancelBookingOutput $output): array
    {
        return ['outcome' => self::outcome($output->outcome), 'status' => $output->status->value];
    }
}
