<?php

declare(strict_types=1);

namespace App\Domain\Payment;

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingStatus;

/** Política de pagos (`payment/payment-policy.ts`). */
final class PaymentPolicy
{
    /**
     * Decide qué hacer con un pago reportado por la pasarela. Función pura: el caso de uso
     * solo ejecuta la decisión. Los montos se comparan contra el total calculado en el servidor,
     * nunca contra lo que diga el navegador.
     *
     * Un pago aprobado que no podemos aplicar (monto distinto, reserva vencida, pago duplicado)
     * se registra como anomalía para que el administrador lo reembolse; nunca se descarta en silencio.
     *
     * @param  ?string  $confirmedPaymentId  Id del pago de la pasarela que ya confirmó esta reserva, si lo hay.
     */
    public static function decideOutcome(Booking $booking, PaymentSnapshot $payment, ?string $confirmedPaymentId): PaymentDecision
    {
        if ($payment->externalReference !== $booking->props->folio) {
            return PaymentDecision::flag(PaymentAnomaly::ReferenceMismatch);
        }
        if ($payment->status !== PaymentStatus::Approved) {
            return PaymentDecision::ignore(PaymentIgnoreReason::NotApproved);
        }

        $status = $booking->status();
        if ($status === BookingStatus::Confirmed || $status === BookingStatus::Completed || $status === BookingStatus::Settled) {
            return $confirmedPaymentId === $payment->providerPaymentId
                ? PaymentDecision::ignore(PaymentIgnoreReason::AlreadyConfirmed)
                : PaymentDecision::flag(PaymentAnomaly::DuplicatePayment);
        }

        if ($payment->currency !== 'MXN' || ! $payment->amount->equals($booking->props->total)) {
            return PaymentDecision::flag(PaymentAnomaly::AmountMismatch);
        }

        return $status === BookingStatus::Accepted
            ? PaymentDecision::confirm()
            : PaymentDecision::flag(PaymentAnomaly::BookingNotPayable);
    }
}
