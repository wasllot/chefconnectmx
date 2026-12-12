<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Payment;

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingStatus;
use App\Domain\Payment\PaymentAction;
use App\Domain\Payment\PaymentAnomaly;
use App\Domain\Payment\PaymentDecision;
use App\Domain\Payment\PaymentIgnoreReason;
use App\Domain\Payment\PaymentPolicy;
use App\Domain\Payment\PaymentSnapshot;
use App\Domain\Payment\PaymentStatus;
use App\Domain\Shared\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Unit\Domain\Support\DomainBuilders as B;

final class PaymentPolicyTest extends TestCase
{
    /**
     * @param  array<string, mixed>  $overrides  Nombres de propiedad de `PaymentSnapshot`.
     */
    private function payment(array $overrides = []): PaymentSnapshot
    {
        $values = [
            'provider' => 'mercadopago',
            'providerPaymentId' => 'MP-1',
            'status' => PaymentStatus::Approved,
            'amount' => Money::pesos(5000),
            'currency' => 'MXN',
            'gatewayFee' => Money::pesos(200),
            'externalReference' => 'CCMX-TEST0001',
            'paidAt' => B::now(),
            'raw' => [],
            ...$overrides,
        ];

        return new PaymentSnapshot(...$values);
    }

    private function accepted(): Booking
    {
        return B::aBooking(['status' => BookingStatus::Accepted, 'paidAt' => null]);
    }

    #[Test]
    public function confirma_un_pago_aprobado_por_el_monto_exacto_de_una_reserva_aceptada(): void
    {
        $this->assertEquals(PaymentDecision::confirm(), PaymentPolicy::decideOutcome($this->accepted(), $this->payment(), null));
    }

    #[Test]
    public function ignora_pagos_que_aun_no_estan_aprobados(): void
    {
        foreach ([PaymentStatus::Pending, PaymentStatus::Rejected, PaymentStatus::Cancelled] as $status) {
            $this->assertEquals(
                PaymentDecision::ignore(PaymentIgnoreReason::NotApproved),
                PaymentPolicy::decideOutcome($this->accepted(), $this->payment(['status' => $status]), null),
            );
        }
    }

    #[Test]
    public function es_idempotente_el_mismo_pago_repetido_sobre_una_reserva_ya_confirmada_se_ignora(): void
    {
        $confirmed = B::aBooking(['status' => BookingStatus::Confirmed]);

        $this->assertEquals(
            PaymentDecision::ignore(PaymentIgnoreReason::AlreadyConfirmed),
            PaymentPolicy::decideOutcome($confirmed, $this->payment(), 'MP-1'),
        );
    }

    #[Test]
    public function un_segundo_pago_distinto_sobre_una_reserva_ya_pagada_se_marca_como_duplicado(): void
    {
        $confirmed = B::aBooking(['status' => BookingStatus::Confirmed]);

        $this->assertEquals(
            PaymentDecision::flag(PaymentAnomaly::DuplicatePayment),
            PaymentPolicy::decideOutcome($confirmed, $this->payment(['providerPaymentId' => 'MP-2']), 'MP-1'),
        );
    }

    #[Test]
    public function marca_como_anomalia_un_monto_distinto_al_calculado_en_el_servidor(): void
    {
        $this->assertEquals(
            PaymentDecision::flag(PaymentAnomaly::AmountMismatch),
            PaymentPolicy::decideOutcome($this->accepted(), $this->payment(['amount' => Money::pesos(4999.99)]), null),
        );
    }

    #[Test]
    public function marca_como_anomalia_una_moneda_distinta_de_mxn(): void
    {
        $this->assertEquals(
            PaymentDecision::flag(PaymentAnomaly::AmountMismatch),
            PaymentPolicy::decideOutcome($this->accepted(), $this->payment(['currency' => 'USD']), null),
        );
    }

    #[Test]
    public function marca_la_referencia_que_no_corresponde_a_la_reserva(): void
    {
        $this->assertEquals(
            PaymentDecision::flag(PaymentAnomaly::ReferenceMismatch),
            PaymentPolicy::decideOutcome($this->accepted(), $this->payment(['externalReference' => 'CCMX-OTRO']), null),
        );
    }

    /**
     * @return array<string, array{BookingStatus}>
     */
    public static function nonPayableStatuses(): array
    {
        return [
            'expired' => [BookingStatus::Expired],
            'cancelled' => [BookingStatus::Cancelled],
            'rejected' => [BookingStatus::Rejected],
            'requested' => [BookingStatus::Requested],
        ];
    }

    #[Test]
    #[DataProvider('nonPayableStatuses')]
    public function un_pago_aprobado_sobre_una_reserva_no_pagable_no_se_descarta_queda_marcado_para_reembolso(BookingStatus $status): void
    {
        $booking = B::aBooking(['status' => $status, 'paidAt' => null]);

        $this->assertEquals(
            PaymentDecision::flag(PaymentAnomaly::BookingNotPayable),
            PaymentPolicy::decideOutcome($booking, $this->payment(), null),
        );
    }

    #[Test]
    public function la_decision_expone_la_accion_el_motivo_y_la_anomalia(): void
    {
        $confirm = PaymentDecision::confirm();
        $this->assertSame(PaymentAction::Confirm, $confirm->action);
        $this->assertNull($confirm->reason);
        $this->assertNull($confirm->anomaly);

        $ignore = PaymentDecision::ignore(PaymentIgnoreReason::NotApproved);
        $this->assertSame(PaymentAction::Ignore, $ignore->action);
        $this->assertSame(PaymentIgnoreReason::NotApproved, $ignore->reason);

        $flag = PaymentDecision::flag(PaymentAnomaly::DuplicatePayment);
        $this->assertSame(PaymentAction::Flag, $flag->action);
        $this->assertSame(PaymentAnomaly::DuplicatePayment, $flag->anomaly);
    }
}
