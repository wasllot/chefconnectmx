<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Booking;

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingProps;
use App\Domain\Booking\BookingStatus;
use App\Domain\Booking\CancelBookingInput;
use App\Domain\Booking\CancellationReason;
use App\Domain\Booking\CancelledBy;
use App\Domain\Booking\InvoiceData;
use App\Domain\Booking\OutcomeKind;
use App\Domain\Booking\RequestBookingInput;
use App\Domain\Booking\RescheduleInput;
use App\Domain\Pricing\PriceTier;
use App\Domain\Pricing\PriceTiers;
use App\Domain\Pricing\Quote;
use App\Domain\Rules\BusinessRules;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\MexicoTime;
use App\Domain\Shared\Money;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Unit\Domain\Support\AssertsInstants;
use Tests\Unit\Domain\Support\DomainBuilders as B;

final class BookingTest extends TestCase
{
    use AssertsInstants;

    private BusinessRules $rules;

    private Quote $quote;

    protected function setUp(): void
    {
        $this->rules = BusinessRules::defaults();
        $this->quote = PriceTiers::quote(
            [new PriceTier(2, 12, Money::pesos(1250))],
            4,
            $this->rules,
        )->unwrap();
    }

    /**
     * @param  array<string, mixed>  $overrides  Nombres de propiedad de `RequestBookingInput`.
     */
    private function requestInput(array $overrides = []): RequestBookingInput
    {
        $values = [
            'id' => B::BOOKING,
            'folio' => 'CCMX-AAAA1111',
            'dinerId' => B::DINER,
            'allyId' => B::ALLY,
            'packageId' => B::PACKAGE,
            'zoneId' => B::ZONE,
            'startsAt' => B::daysFromNow(30),
            'durationMinutes' => 180,
            'address' => 'Calle Mar 12',
            'quote' => $this->quote,
            'selections' => [],
            'dietaryRestrictions' => null,
            'hasHealthRestrictions' => false,
            'sensitiveDataConsentAt' => null,
            'notes' => null,
            'invoice' => null,
            'termsVersion' => 'terms-test',
            'now' => B::now(),
            ...$overrides,
        ];

        return new RequestBookingInput(...$values);
    }

    private function requested(): Booking
    {
        return Booking::request($this->requestInput(), $this->rules)->unwrap();
    }

    private function cancelInput(CancelledBy $party, CancellationReason $reason, Money $fee, ?DateTimeImmutable $now = null): CancelBookingInput
    {
        return new CancelBookingInput(party: $party, reason: $reason, gatewayFee: $fee, now: $now ?? B::now());
    }

    // ---- Booking::request ----

    #[Test]
    public function request_crea_una_solicitud_sin_pago_con_los_montos_calculados_en_el_servidor(): void
    {
        $booking = $this->requested();

        $this->assertSame(BookingStatus::Requested, $booking->status());
        $this->assertSame(500_000, $booking->props->total->cents);
        $this->assertSame(90_000, $booking->props->commission->cents);
        $this->assertSame(410_000, $booking->props->allyPayout->cents);
        $this->assertInstant(B::hoursFromNow(24), $booking->props->acceptanceDeadline);
        $this->assertNull($booking->props->paymentDeadline);
        $this->assertSame(0, $booking->props->version);
        $this->assertSame(4, $booking->props->guests);
        $this->assertSame(B::BOOKING, $booking->id());
        $this->assertInstant(B::now(), $booking->props->termsAcceptedAt);
        $this->assertInstant(B::now(), $booking->props->createdAt);
        $this->assertFalse($booking->props->nonRefundable);
    }

    #[Test]
    public function request_calcula_la_hora_de_termino_con_la_duracion_del_paquete(): void
    {
        $booking = Booking::request($this->requestInput(['durationMinutes' => 150]), $this->rules)->unwrap();

        $this->assertSame(
            150 * 60_000,
            MexicoTime::toMillis($booking->props->endsAt) - MexicoTime::toMillis($booking->props->startsAt),
        );
    }

    #[Test]
    public function request_usa_el_plazo_urgente_de_6_horas_si_el_evento_es_a_menos_de_72_horas(): void
    {
        $booking = Booking::request($this->requestInput(['startsAt' => B::hoursFromNow(60)]), $this->rules)->unwrap();

        $this->assertInstant(B::hoursFromNow(6), $booking->props->acceptanceDeadline);
    }

    #[Test]
    public function request_rechaza_menos_de_48_horas_de_anticipacion(): void
    {
        $result = Booking::request($this->requestInput(['startsAt' => B::hoursFromNow(40)]), $this->rules);

        $this->assertTrue($result->isErr());
        $this->assertSame(ErrorCode::LeadTimeTooShort, $result->error()->errorCode);
    }

    #[Test]
    public function request_exige_consentimiento_expreso_si_hay_restricciones_por_salud(): void
    {
        $without = Booking::request($this->requestInput(['hasHealthRestrictions' => true]), $this->rules);
        $this->assertTrue($without->isErr());
        $this->assertSame(ErrorCode::HealthConsentRequired, $without->error()->errorCode);

        $withConsent = Booking::request(
            $this->requestInput(['hasHealthRestrictions' => true, 'sensitiveDataConsentAt' => B::now()]),
            $this->rules,
        );
        $this->assertTrue($withConsent->isOk());
    }

    #[Test]
    public function request_rechaza_una_cotizacion_inconsistente(): void
    {
        $tampered = new Quote(
            $this->quote->guests,
            $this->quote->pricePerPerson,
            Money::pesos(1),
            $this->quote->commission,
            $this->quote->allyPayout,
        );

        $result = Booking::request($this->requestInput(['quote' => $tampered]), $this->rules);

        $this->assertTrue($result->isErr());
        $this->assertSame(ErrorCode::InvariantViolation, $result->error()->errorCode);
    }

    #[Test]
    public function request_conserva_los_datos_fiscales_y_las_notas(): void
    {
        $invoice = new InvoiceData('XAXX010101000', 'Ana López', '48300', '601', 'G03');
        $booking = Booking::request(
            $this->requestInput(['invoice' => $invoice, 'notes' => 'Sin gluten', 'dietaryRestrictions' => 'Vegetariano']),
            $this->rules,
        )->unwrap();

        $this->assertEquals($invoice, $booking->props->invoice);
        $this->assertSame('Sin gluten', $booking->props->notes);
        $this->assertSame('Vegetariano', $booking->props->dietaryRestrictions);
    }

    // ---- aceptación y pago ----

    #[Test]
    public function al_aceptar_aparta_la_fecha_y_abre_el_plazo_de_pago_de_24_horas(): void
    {
        $acceptedAt = B::hoursFromNow(5);
        $accepted = $this->requested()->accept($acceptedAt, 'https://pay/x', $this->rules)->unwrap();

        $this->assertSame(BookingStatus::Accepted, $accepted->status());
        $this->assertTrue($accepted->isHoldingSlot());
        $this->assertInstant(B::hoursFromNow(29), $accepted->props->paymentDeadline);
        $this->assertSame('https://pay/x', $accepted->props->checkoutUrl);
        $this->assertFalse($accepted->props->nonRefundable);
        $this->assertInstant($acceptedAt, $accepted->props->acceptedAt);
        $this->assertInstant($acceptedAt, $accepted->props->updatedAt);
    }

    #[Test]
    public function marca_la_reserva_como_no_reembolsable_si_el_evento_es_a_7_dias_o_menos(): void
    {
        $booking = Booking::request($this->requestInput(['startsAt' => B::daysFromNow(5)]), $this->rules)->unwrap();
        $accepted = $booking->accept(B::hoursFromNow(1), 'u', $this->rules)->unwrap();

        $this->assertTrue($accepted->props->nonRefundable);
    }

    #[Test]
    public function no_permite_aceptar_despues_del_plazo(): void
    {
        $result = $this->requested()->accept(B::hoursFromNow(24.01), 'u', $this->rules);

        $this->assertTrue($result->isErr());
        $this->assertSame(ErrorCode::ResponseDeadlinePassed, $result->error()->errorCode);
    }

    #[Test]
    public function el_pago_confirmado_solo_aplica_a_una_reserva_aceptada(): void
    {
        $this->assertTrue($this->requested()->confirmPayment(B::hoursFromNow(2))->isErr());

        $accepted = $this->requested()->accept(B::hoursFromNow(2), 'u', $this->rules)->unwrap();
        $confirmed = $accepted->confirmPayment(B::hoursFromNow(3))->unwrap();

        $this->assertSame(BookingStatus::Confirmed, $confirmed->status());
        $this->assertInstant(B::hoursFromNow(3), $confirmed->props->paidAt);
        $this->assertNull($confirmed->props->checkoutUrl);
    }

    #[Test]
    public function rechazar_libera_la_solicitud_sin_cobro(): void
    {
        $rejected = $this->requested()->reject(B::hoursFromNow(2), 'Sin fecha')->unwrap();

        $this->assertSame(BookingStatus::Rejected, $rejected->status());
        $this->assertSame('Sin fecha', $rejected->props->rejectionReason);
        $this->assertFalse($rejected->isHoldingSlot());
    }

    #[Test]
    public function una_transicion_invalida_devuelve_invalid_transition_con_de_y_a(): void
    {
        $result = $this->requested()->confirmPayment(B::now());

        $this->assertTrue($result->isErr());
        $this->assertSame(ErrorCode::InvalidTransition, $result->error()->errorCode);
        $this->assertSame('No se puede pasar de requested a confirmed', $result->error()->getMessage());
        $this->assertSame(['from' => 'requested', 'to' => 'confirmed'], $result->error()->details);
    }

    // ---- vencimientos ----

    #[Test]
    public function una_solicitud_sin_respuesta_vence_al_cumplirse_el_plazo_del_aliado(): void
    {
        $this->assertTrue($this->requested()->expire(B::hoursFromNow(23))->isErr());
        $this->assertSame(BookingStatus::Expired, $this->requested()->expire(B::hoursFromNow(25))->unwrap()->status());
    }

    #[Test]
    public function una_aceptacion_sin_pago_vence_y_libera_la_fecha(): void
    {
        $accepted = $this->requested()->accept(B::hoursFromNow(2), 'u', $this->rules)->unwrap();

        $this->assertTrue($accepted->expire(B::hoursFromNow(20))->isErr());
        $expired = $accepted->expire(B::hoursFromNow(27))->unwrap();
        $this->assertSame(BookingStatus::Expired, $expired->status());
        $this->assertFalse($expired->isHoldingSlot());
        $this->assertNull($expired->props->checkoutUrl);
    }

    #[Test]
    public function is_overdue_refleja_el_plazo_vigente(): void
    {
        $this->assertTrue($this->requested()->isOverdue(B::hoursFromNow(25)));
        $this->assertFalse($this->requested()->isOverdue(B::hoursFromNow(23)));
        $this->assertFalse(B::aBooking(['status' => BookingStatus::Confirmed])->isOverdue(B::now()));
    }

    // ---- cancelación ----

    #[Test]
    public function antes_del_pago_cancela_sin_mover_dinero(): void
    {
        $accepted = B::aBooking([
            'status' => BookingStatus::Accepted,
            'paidAt' => null,
            'paymentDeadline' => B::hoursFromNow(10),
        ]);

        $result = $accepted->cancel($this->cancelInput(CancelledBy::Diner, CancellationReason::Standard, Money::zero()), $this->rules)->unwrap();

        $this->assertSame(BookingStatus::Cancelled, $result->booking->status());
        $this->assertSame(OutcomeKind::NoCharge, $result->outcome->kind());
        $this->assertNull($result->booking->props->cancellation);
    }

    #[Test]
    public function una_reserva_pagada_guarda_el_calculo_de_reembolso_y_quien_cancelo(): void
    {
        $confirmed = B::aBooking(['status' => BookingStatus::Confirmed, 'startsAt' => B::daysFromNow(30)]);

        $result = $confirmed->cancel($this->cancelInput(CancelledBy::Diner, CancellationReason::Standard, Money::pesos(200)), $this->rules)->unwrap();

        $this->assertSame(BookingStatus::Cancelled, $result->booking->status());
        $this->assertSame(CancelledBy::Diner, $result->booking->props->cancelledBy);
        $this->assertSame(OutcomeKind::Refund, $result->outcome->kind());
        $this->assertSame(480_000, $result->booking->props->cancellation?->refund->cents);
        $this->assertInstant(B::now(), $result->booking->props->cancelledAt);
        $this->assertNull($result->booking->props->checkoutUrl);
    }

    #[Test]
    public function por_fuerza_mayor_la_reserva_sigue_confirmada_y_se_concede_reprogramar(): void
    {
        $confirmed = B::aBooking(['status' => BookingStatus::Confirmed]);

        $result = $confirmed->cancel($this->cancelInput(CancelledBy::Diner, CancellationReason::ForceMajeure, Money::zero()), $this->rules)->unwrap();

        $this->assertSame(OutcomeKind::Reschedule, $result->outcome->kind());
        $this->assertSame(BookingStatus::Confirmed, $result->booking->status());
        $this->assertInstant(new DateTimeImmutable('2027-07-10T18:00:00.000Z'), $result->booking->props->rescheduleUntil);
    }

    #[Test]
    public function reprograma_dentro_de_la_ventana_y_reinicia_el_recordatorio(): void
    {
        $granted = B::aBooking([
            'status' => BookingStatus::Confirmed,
            'rescheduleUntil' => new DateTimeImmutable('2027-07-10T18:00:00.000Z'),
            'reminderSentAt' => B::now(),
        ]);
        $newStart = B::daysFromNow(90);

        $moved = $granted->reschedule(new RescheduleInput($newStart, 180, B::now()), $this->rules)->unwrap();

        $this->assertInstant($newStart, $moved->props->startsAt);
        $this->assertInstant(MexicoTime::addMinutes($newStart, 180), $moved->props->endsAt);
        $this->assertNull($moved->props->rescheduleUntil);
        $this->assertNull($moved->props->reminderSentAt);
    }

    #[Test]
    public function no_reprograma_fuera_de_la_ventana_ni_sin_haberla_concedido(): void
    {
        $granted = B::aBooking(['status' => BookingStatus::Confirmed, 'rescheduleUntil' => B::daysFromNow(60)]);
        $this->assertTrue($granted->reschedule(new RescheduleInput(B::daysFromNow(90), 180, B::now()), $this->rules)->isErr());

        $notGranted = B::aBooking(['status' => BookingStatus::Confirmed]);
        $this->assertTrue($notGranted->reschedule(new RescheduleInput(B::daysFromNow(40), 180, B::now()), $this->rules)->isErr());
    }

    #[Test]
    public function reprogramar_exige_la_anticipacion_minima_de_la_nueva_fecha(): void
    {
        $granted = B::aBooking(['status' => BookingStatus::Confirmed, 'rescheduleUntil' => B::daysFromNow(60)]);

        $result = $granted->reschedule(new RescheduleInput(B::hoursFromNow(10), 180, B::now()), $this->rules);

        $this->assertTrue($result->isErr());
        $this->assertSame(ErrorCode::LeadTimeTooShort, $result->error()->errorCode);
    }

    #[Test]
    public function no_se_puede_cancelar_una_reserva_ya_concluida(): void
    {
        $completed = B::aBooking(['status' => BookingStatus::Completed]);

        $result = $completed->cancel($this->cancelInput(CancelledBy::Diner, CancellationReason::Standard, Money::zero()), $this->rules);

        $this->assertTrue($result->isErr());
        $this->assertSame(ErrorCode::InvalidTransition, $result->error()->errorCode);
    }

    #[Test]
    public function el_reembolso_ejecutado_cierra_una_cancelacion_con_reembolso_pendiente(): void
    {
        $confirmed = B::aBooking(['status' => BookingStatus::Confirmed]);
        $cancelled = $confirmed->cancel($this->cancelInput(CancelledBy::Ally, CancellationReason::Standard, Money::pesos(100)), $this->rules)->unwrap()->booking;

        $this->assertSame(BookingStatus::Refunded, $cancelled->markRefunded(B::hoursFromNow(1))->unwrap()->status());
    }

    #[Test]
    public function no_hay_reembolso_que_ejecutar_si_se_cancelo_sin_pago(): void
    {
        $accepted = B::aBooking(['status' => BookingStatus::Accepted, 'paidAt' => null]);
        $cancelled = $accepted->cancel($this->cancelInput(CancelledBy::Diner, CancellationReason::Standard, Money::zero()), $this->rules)->unwrap()->booking;

        $result = $cancelled->markRefunded(B::now());

        $this->assertTrue($result->isErr());
        $this->assertSame(ErrorCode::RefundNotApplicable, $result->error()->errorCode);
    }

    // ---- conclusión y liquidación ----

    #[Test]
    public function concluye_solo_despues_de_la_hora_de_termino(): void
    {
        $confirmed = B::aBooking(['status' => BookingStatus::Confirmed, 'startsAt' => B::daysFromNow(1)]);

        $this->assertTrue($confirmed->complete(B::now())->isErr());
        $done = $confirmed->complete(MexicoTime::addMilliseconds($confirmed->props->endsAt, 1))->unwrap();
        $this->assertSame(BookingStatus::Completed, $done->status());
        $this->assertNotNull($done->props->completedAt);
    }

    #[Test]
    public function se_liquida_unicamente_una_reserva_concluida(): void
    {
        $this->assertTrue(B::aBooking(['status' => BookingStatus::Confirmed])->markSettled(B::now())->isErr());
        $settled = B::aBooking(['status' => BookingStatus::Completed])->markSettled(B::now())->unwrap();

        $this->assertSame(BookingStatus::Settled, $settled->status());
        $this->assertInstant(B::now(), $settled->props->settledAt);
    }

    #[Test]
    public function marcar_el_recordatorio_enviado_no_cambia_el_estado(): void
    {
        $confirmed = B::aBooking(['status' => BookingStatus::Confirmed]);
        $reminded = $confirmed->markReminderSent(B::now());

        $this->assertSame(BookingStatus::Confirmed, $reminded->status());
        $this->assertInstant(B::now(), $reminded->props->reminderSentAt);
        $this->assertNull($confirmed->props->reminderSentAt);
    }

    #[Test]
    public function las_horas_para_el_servicio_son_negativas_si_ya_empezo(): void
    {
        $booking = B::aBooking(['startsAt' => B::hoursFromNow(10)]);

        $this->assertSame(10.0, $booking->hoursUntilService(B::now()));
        $this->assertSame(-2.0, $booking->hoursUntilService(B::hoursFromNow(12)));
    }

    // ---- máquina de estados ----

    #[Test]
    public function define_transiciones_para_todos_los_estados(): void
    {
        foreach (BookingStatus::cases() as $status) {
            $this->assertIsArray($status->transitions());
        }
    }

    #[Test]
    public function los_estados_finales_no_admiten_salida(): void
    {
        foreach ([BookingStatus::Settled, BookingStatus::Rejected, BookingStatus::Expired, BookingStatus::Refunded] as $status) {
            $this->assertCount(0, $status->transitions());
        }
    }

    #[Test]
    public function solo_las_transiciones_declaradas_son_validas(): void
    {
        $table = [
            'requested' => ['accepted', 'rejected', 'expired', 'cancelled'],
            'accepted' => ['confirmed', 'expired', 'cancelled'],
            'confirmed' => ['completed', 'cancelled'],
            'completed' => ['settled'],
            'cancelled' => ['refunded'],
            'settled' => [],
            'rejected' => [],
            'expired' => [],
            'refunded' => [],
        ];

        foreach (BookingStatus::cases() as $from) {
            $this->assertEqualsCanonicalizing(
                $table[$from->value],
                array_map(static fn (BookingStatus $s): string => $s->value, $from->transitions()),
                "transiciones desde {$from->value}",
            );
            foreach (BookingStatus::cases() as $to) {
                $booking = B::aBooking(['status' => $from]);
                $this->assertSame(
                    in_array($to->value, $table[$from->value], true),
                    $booking->canTransitionTo($to),
                    "{$from->value} → {$to->value}",
                );
            }
        }
    }

    #[Test]
    public function los_estados_que_apartan_la_fecha_son_aceptada_confirmada_concluida_y_liquidada(): void
    {
        $holding = array_filter(BookingStatus::cases(), static fn (BookingStatus $s): bool => $s->holdsSlot());

        $this->assertEqualsCanonicalizing(
            ['accepted', 'confirmed', 'completed', 'settled'],
            array_map(static fn (BookingStatus $s): string => $s->value, $holding),
        );
    }

    #[Test]
    public function el_estado_de_una_instancia_no_cambia_al_transicionar_inmutabilidad(): void
    {
        $accepted = B::aBooking(['status' => BookingStatus::Accepted, 'paidAt' => null]);
        $confirmed = $accepted->confirmPayment(B::now())->unwrap();

        $this->assertSame(BookingStatus::Accepted, $accepted->status());
        $this->assertSame(BookingStatus::Confirmed, $confirmed->status());
        $this->assertNull($accepted->props->paidAt);
    }

    // ---- rehidratación ----

    #[Test]
    public function se_rehidrata_desde_las_propiedades_persistidas_y_se_leen_todas(): void
    {
        $booking = B::aBooking(['status' => BookingStatus::Confirmed]);

        $array = $booking->props->toArray();
        // 40 de F1 + 7 de la operación del evento (F5: alergias y check-in).
        $this->assertCount(47, $array);
        $this->assertSame(BookingStatus::Confirmed, $array['status']);

        $rehydrated = Booking::rehydrate(new BookingProps(...$array));
        $this->assertEquals($booking, $rehydrated);
    }

    #[Test]
    public function with_aplica_un_parche_incluso_con_null_y_no_modifica_el_original(): void
    {
        $props = B::aBooking(['checkoutUrl' => 'https://pay/x'])->props;

        $patched = $props->with(['checkoutUrl' => null, 'notes' => 'nota']);

        $this->assertNull($patched->checkoutUrl);
        $this->assertSame('nota', $patched->notes);
        $this->assertSame('https://pay/x', $props->checkoutUrl);
        $this->assertNull($props->notes);
    }
}
