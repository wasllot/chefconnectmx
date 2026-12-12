<?php

declare(strict_types=1);

namespace Tests\Integration\Bookings;

use App\Application\Errors\PaymentGatewayError;
use App\Application\Ports\IncomingWebhook;
use App\Application\Ports\PaymentGateway;
use App\Application\UseCases\Bookings\ExpireOverdueBookings;
use App\Application\UseCases\Bookings\ProcessPaymentWebhook;
use App\Application\UseCases\Bookings\SubmitBookingRequestOutput;
use App\Application\UseCases\Bookings\WebhookOutcome;
use App\Domain\Booking\BookingStatus;
use App\Domain\Payment\PaymentStatus;
use App\Domain\Shared\Money;
use App\Domain\Shared\Result;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Fakes\FakeWebhookVerifier;

/** Webhook de Mercado Pago (porta `tests/integration/payment-webhook.test.ts`). */
final class PaymentWebhookTest extends BookingTestCase
{
    private static function total(): Money
    {
        return Money::pesos(7800);
    }

    /** @return Result<WebhookOutcome> */
    private function process(IncomingWebhook $webhook): Result
    {
        return $this->make(ProcessPaymentWebhook::class)->execute($webhook);
    }

    /** @return Result<WebhookOutcome> */
    private function notify(string $paymentId = 'MP-1'): Result
    {
        return $this->process(FakeWebhookVerifier::webhookFor($paymentId));
    }

    /** @param  Result<WebhookOutcome>  $result */
    private static function outcome(Result $result): string
    {
        return $result->isOk() ? $result->value()->value : $result->error()->errorCode->value;
    }

    private function acceptedBooking(): SubmitBookingRequestOutput
    {
        return $this->submitAndAccept();
    }

    /** @return Collection<int, \stdClass> */
    private function paymentsOf(string $folio): Collection
    {
        return DB::table('payments as p')
            ->join('bookings as b', 'b.id', '=', 'p.booking_id')
            ->where('b.folio', $folio)
            ->select('p.*')
            ->get();
    }

    public function test_un_pago_aprobado_por_el_monto_exacto_deja_la_reserva_pagada_y_confirmada(): void
    {
        $created = $this->acceptedBooking();
        $this->fakes->gateway->givenPayment(externalReference: $created->folio, amount: self::total(), gatewayFee: Money::pesos(312.5));

        $result = $this->notify();

        $this->assertSame('confirmed', self::outcome($result));
        $booking = $this->booking($created->bookingId);
        $this->assertSame(BookingStatus::Confirmed, $booking->status());
        $this->assertNotNull($booking->props->paidAt);
        $this->assertNull($booking->props->checkoutUrl);

        $payment = $this->paymentsOf($created->folio)->first() ?? $this->fail('No se registró el pago');
        $this->assertSame('approved', $payment->status);
        $this->assertSame(780_000, (int) $payment->amount_cents);
        $this->assertSame(31_250, (int) $payment->gateway_fee_cents);
        $this->assertNull($payment->anomaly);
        $this->assertContains('paymentConfirmed', $this->fakes->notifier->types());
    }

    public function test_procesa_una_sola_vez_una_notificacion_repetida(): void
    {
        $created = $this->acceptedBooking();
        $this->fakes->gateway->givenPayment(externalReference: $created->folio, amount: self::total());

        $outcomes = [self::outcome($this->notify()), self::outcome($this->notify()), self::outcome($this->notify())];

        $this->assertSame(['confirmed', 'duplicate', 'duplicate'], $outcomes);
        // insert (1) + aceptar (2) + confirmar (3): las repeticiones no vuelven a tocar la reserva.
        $this->assertSame(3, $this->booking($created->bookingId)->props->version);
        $this->assertCount(1, $this->paymentsOf($created->folio));
        $this->assertCount(1, array_filter($this->fakes->notifier->types(), static fn (string $t): bool => $t === 'paymentConfirmed'));
    }

    /**
     * En el TS, `Promise.all` entregaba tres notificaciones a la vez. Aquí se entrelazan: cada una llega mientras la anterior
     * consulta el pago a la pasarela (antes de su transacción), así que todas ven la reserva sin pagar y solo el registro único del
     * evento (`webhook_events`, dentro de la transacción que confirma) impide aplicarlo dos veces.
     */
    public function test_notificaciones_simultaneas_del_mismo_pago_una_confirma_y_las_demas_se_descartan(): void
    {
        $created = $this->acceptedBooking();
        $this->fakes->gateway->givenPayment(externalReference: $created->folio, amount: self::total());
        $gateway = new InterleavingGateway($this->fakes->gateway);
        $this->app->instance(PaymentGateway::class, $gateway);

        $outcomes = [];
        $gateway->beforeNextCall(function () use (&$outcomes, $gateway): void {
            $gateway->beforeNextCall(function () use (&$outcomes): void {
                $outcomes[] = self::outcome($this->notify());
            });
            $outcomes[] = self::outcome($this->notify());
        });
        $outcomes[] = self::outcome($this->notify());

        sort($outcomes);
        $this->assertSame(['confirmed', 'duplicate', 'duplicate'], $outcomes);
        $this->assertCount(1, $this->paymentsOf($created->folio));
        $this->assertCount(1, array_filter($this->fakes->notifier->types(), static fn (string $t): bool => $t === 'paymentConfirmed'));
    }

    public function test_rechaza_una_firma_invalida_sin_consultar_la_pasarela_ni_cambiar_nada(): void
    {
        $created = $this->acceptedBooking();
        $this->fakes->gateway->givenPayment(externalReference: $created->folio, amount: self::total());

        $result = $this->process(FakeWebhookVerifier::webhookFor('MP-1', 'firma-falsa'));

        $this->assertSame('invalid_webhook_signature', self::outcome($result));
        $this->assertSame(BookingStatus::Accepted, $this->booking($created->bookingId)->status());
        $this->assertCount(0, $this->paymentsOf($created->folio));
        $this->assertTrue($this->logger->has('warning', 'firma inválida'));
    }

    public function test_un_monto_distinto_al_calculado_en_el_servidor_no_confirma_queda_para_revision(): void
    {
        $created = $this->acceptedBooking();
        $this->fakes->gateway->givenPayment(externalReference: $created->folio, amount: Money::pesos(7799.99));

        $result = $this->notify();

        $this->assertSame('flagged', self::outcome($result));
        $this->assertSame(BookingStatus::Accepted, $this->booking($created->bookingId)->status());
        $this->assertSame('amount_mismatch', $this->paymentsOf($created->folio)->first()?->anomaly);
        $audit = DB::table('audit_log')->where('action', 'payment.anomaly')->get();
        $this->assertCount(1, $audit);
        $this->assertSame($created->folio, $audit[0]->entity_id);
        $this->assertNotContains('paymentConfirmed', $this->fakes->notifier->types());
        $this->assertTrue($this->logger->has('error', 'revisión manual'));
    }

    public function test_un_pago_aprobado_sobre_una_reserva_vencida_no_se_pierde_queda_marcado_para_reembolso(): void
    {
        $created = $this->acceptedBooking();
        $this->clock->advanceHours(25);
        $this->make(ExpireOverdueBookings::class)->execute();
        $this->assertSame(BookingStatus::Expired, $this->booking($created->bookingId)->status());

        $this->fakes->gateway->givenPayment(externalReference: $created->folio, amount: self::total());
        $result = $this->notify();

        $this->assertSame('flagged', self::outcome($result));
        $this->assertSame(BookingStatus::Expired, $this->booking($created->bookingId)->status());
        $this->assertSame('booking_not_payable', $this->paymentsOf($created->folio)->first()?->anomaly);
    }

    public function test_un_segundo_pago_distinto_sobre_una_reserva_ya_pagada_se_marca_como_duplicado(): void
    {
        $created = $this->acceptedBooking();
        $this->fakes->gateway->givenPayment(externalReference: $created->folio, providerPaymentId: 'MP-1', amount: self::total());
        $this->notify('MP-1');

        $this->fakes->gateway->givenPayment(externalReference: $created->folio, providerPaymentId: 'MP-2', amount: self::total());
        $result = $this->notify('MP-2');

        $this->assertSame('flagged', self::outcome($result));
        $payments = $this->paymentsOf($created->folio);
        $this->assertCount(2, $payments);
        $this->assertSame('duplicate_payment', $payments->firstWhere('provider_payment_id', 'MP-2')?->anomaly);
    }

    /** @return array<string, array{PaymentStatus}> */
    public static function unpaidStatuses(): array
    {
        return [
            'pending' => [PaymentStatus::Pending],
            'rejected' => [PaymentStatus::Rejected],
            'cancelled' => [PaymentStatus::Cancelled],
        ];
    }

    #[DataProvider('unpaidStatuses')]
    public function test_un_pago_no_aprobado_no_confirma_la_reserva(PaymentStatus $status): void
    {
        $created = $this->acceptedBooking();
        $this->fakes->gateway->givenPayment(externalReference: $created->folio, status: $status, amount: self::total());

        $result = $this->notify();

        $this->assertSame('ignored', self::outcome($result));
        $this->assertSame(BookingStatus::Accepted, $this->booking($created->bookingId)->status());
    }

    public function test_un_pago_pendiente_que_luego_se_aprueba_si_confirma_eventos_distintos_del_mismo_pago(): void
    {
        $created = $this->acceptedBooking();
        $this->fakes->gateway->givenPayment(externalReference: $created->folio, status: PaymentStatus::Pending, amount: self::total());
        $this->notify();

        $this->fakes->gateway->givenPayment(externalReference: $created->folio, status: PaymentStatus::Approved, amount: self::total());
        $result = $this->notify();

        $this->assertSame('confirmed', self::outcome($result));
        $this->assertSame(BookingStatus::Confirmed, $this->booking($created->bookingId)->status());
        $this->assertCount(1, $this->paymentsOf($created->folio));
    }

    public function test_un_pago_sin_reserva_asociada_se_ignora_sin_romper(): void
    {
        $this->fakes->gateway->givenPayment(externalReference: 'CCMX-NOEXISTE', amount: self::total());

        $this->assertSame('unknown_booking', self::outcome($this->notify()));
        $this->assertTrue($this->logger->has('warning', 'Pago sin reserva asociada'));
    }

    public function test_una_notificacion_que_no_es_de_un_pago_se_ignora(): void
    {
        $result = $this->process(new IncomingWebhook(
            headers: ['x-signature' => FakeWebhookVerifier::VALID_SIGNATURE],
            query: [],
            body: ['type' => 'merchant_order'],
        ));

        $this->assertSame('ignored', self::outcome($result));
    }

    public function test_si_la_pasarela_no_responde_el_error_se_propaga_para_que_reintente_la_notificacion(): void
    {
        $this->acceptedBooking();

        $this->expectException(PaymentGatewayError::class);
        $this->notify('MP-DESCONOCIDO');
    }

    public function test_un_correo_caido_no_revierte_la_confirmacion_del_pago(): void
    {
        $created = $this->acceptedBooking();
        $this->fakes->notifier->fail = true;
        $this->fakes->gateway->givenPayment(externalReference: $created->folio, amount: self::total());

        $result = $this->notify();

        $this->assertSame('confirmed', self::outcome($result));
        $this->assertSame(BookingStatus::Confirmed, $this->booking($created->bookingId)->status());
        $this->assertTrue($this->logger->has('error', 'paymentConfirmed'));
    }

    public function test_una_solicitud_sin_aceptar_no_se_puede_pagar(): void
    {
        $created = $this->submit();
        $this->fakes->gateway->givenPayment(externalReference: $created->folio, amount: self::total());

        $result = $this->notify();

        $this->assertSame('flagged', self::outcome($result));
        $this->assertSame(BookingStatus::Requested, $this->booking($created->bookingId)->status());
    }
}
