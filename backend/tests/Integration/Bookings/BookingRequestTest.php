<?php

declare(strict_types=1);

namespace Tests\Integration\Bookings;

use App\Application\Ports\PaymentGateway;
use App\Application\ReadModels\BookingQueries;
use App\Application\UseCases\Bookings\AcceptBookingRequest;
use App\Application\UseCases\Bookings\AcceptBookingRequestInput;
use App\Application\UseCases\Bookings\RejectBookingRequest;
use App\Application\UseCases\Bookings\RejectBookingRequestInput;
use App\Application\UseCases\Bookings\SubmitBookingRequest;
use App\Domain\Booking\BookingStatus;
use App\Domain\Shared\Result;
use Closure;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Time;

/** Solicitud, aceptación y rechazo de reservas (porta `tests/integration/booking-request.test.ts`). */
final class BookingRequestTest extends BookingTestCase
{
    /** @return Result<mixed> */
    private function submitResult(array $overrides = []): Result
    {
        return $this->make(SubmitBookingRequest::class)->execute($this->validRequest($overrides));
    }

    /** @return Result<null> */
    private function accept(string $bookingId, string $actor = 'ally'): Result
    {
        return $this->make(AcceptBookingRequest::class)->execute(new AcceptBookingRequestInput($bookingId, $this->world->actors[$actor]));
    }

    // ---- solicitud de reserva --------------------------------------------------------------------

    public function test_crea_la_solicitud_con_los_montos_calculados_en_el_servidor(): void
    {
        $created = $this->submit();

        $view = $this->bookingView($created->bookingId);
        $props = $view->booking->props;
        $this->assertSame($created->folio, $props->folio);
        $this->assertSame(BookingStatus::Requested, $props->status);
        $this->assertSame(6, $props->guests);
        $this->assertSame(130_000, $props->pricePerPerson->cents); // escalón de 5 a 10 invitados
        $this->assertSame(780_000, $props->total->cents);
        $this->assertSame(140_400, $props->commission->cents);
        $this->assertSame(639_600, $props->allyPayout->cents);
        $this->assertEquals(Time::hoursFromNow(24), $props->acceptanceDeadline);
        $this->assertSame('terms-test', $props->termsVersion);
        $this->assertEquals(Time::now(), $props->termsAcceptedAt);
        $this->assertCount(2, $props->selections);
        $this->assertSame('Mariana Ortega', $view->ally->displayName);
        $this->assertSame(['requestReceived'], $this->fakes->notifier->types());
    }

    public function test_el_escalon_de_precio_cambia_con_el_numero_de_invitados(): void
    {
        $created = $this->submit(['guests' => 3]);

        $props = $this->bookingView($created->bookingId)->booking->props;
        $this->assertSame(150_000, $props->pricePerPerson->cents);
        $this->assertSame(450_000, $props->total->cents);
    }

    public function test_guarda_el_consentimiento_cuando_hay_restricciones_por_salud(): void
    {
        $created = $this->submit([
            'dietaryRestrictions' => 'Alergia a los mariscos',
            'hasHealthRestrictions' => true,
            'healthConsent' => true,
        ]);

        $props = $this->bookingView($created->bookingId)->booking->props;
        $this->assertEquals(Time::now(), $props->sensitiveDataConsentAt);
        $this->assertSame('Alergia a los mariscos', $props->dietaryRestrictions);
    }

    // ---- validaciones ----------------------------------------------------------------------------

    /** @return array<string, array{Closure(self): array<string, mixed>, string}> */
    public static function invalidRequests(): array
    {
        return [
            'no acepta los términos' => [static fn (self $t): array => ['acceptedTerms' => false], 'terms_not_accepted'],
            'tiene menos de 48 horas de anticipación' => [static fn (self $t): array => ['startsAt' => Time::hoursFromNow(40)], 'lead_time_too_short'],
            'pide menos comensales del mínimo' => [static fn (self $t): array => ['guests' => 1], 'guests_out_of_range'],
            'pide más comensales del máximo' => [static fn (self $t): array => ['guests' => 11], 'guests_out_of_range'],
            'no elige los platillos del paquete' => [static fn (self $t): array => ['selections' => []], 'selection_invalid'],
            'reporta alergias sin consentimiento expreso' => [
                static fn (self $t): array => ['hasHealthRestrictions' => true, 'healthConsent' => false],
                'health_consent_required',
            ],
            'pide un horario fuera del trabajo del aliado' => [static fn (self $t): array => ['startsAt' => $t->localAt(30, '03:00')], 'ally_unavailable'],
        ];
    }

    /** @param  Closure(self): array<string, mixed>  $overrides */
    #[DataProvider('invalidRequests')]
    public function test_rechaza_si_el_comensal(Closure $overrides, string $code): void
    {
        $result = $this->submitResult($overrides($this));

        $this->assertSame($code, self::code($result));
        $this->assertSame([], $this->fakes->notifier->sent);
    }

    public function test_rechaza_una_direccion_fuera_de_las_zonas_del_aliado(): void
    {
        $vallarta = (string) DB::table('zones')->where('slug', 'puerto-vallarta')->value('id');

        $this->assertSame('address_outside_ally_zones', self::code($this->submitResult(['zoneId' => $vallarta])));
    }

    public function test_rechaza_un_paquete_inexistente_o_de_otro_aliado(): void
    {
        $result = $this->submitResult(['packageId' => '00000000-0000-4000-8000-0000000000ff']);

        $this->assertSame('package_not_bookable', self::code($result));
    }

    public function test_rechaza_un_aliado_que_no_esta_aprobado(): void
    {
        DB::table('ally_profiles')->where('id', $this->world->allyId)->update(['status' => 'hidden']);

        $this->assertSame('ally_not_bookable', self::code($this->submitResult()));
    }

    public function test_rechaza_el_maximo_de_eventos_por_semana_del_aliado(): void
    {
        DB::table('ally_profiles')->where('id', $this->world->allyId)->update(['max_events_per_week' => 1]);
        $this->submitAndAccept(['startsAt' => $this->localAt(30, '13:00')]);

        $this->assertSame('ally_unavailable', self::code($this->submitResult(['startsAt' => $this->localAt(30, '19:00')])));
    }

    public function test_rechaza_una_fecha_bloqueada_por_el_aliado(): void
    {
        DB::table('availability_blocks')->insert([
            'ally_id' => $this->world->allyId,
            'blocked_on' => '2027-02-09',
            'reason' => 'Vacaciones',
        ]);
        $iso = $this->localAt(30)->format('Y-m-d');
        $this->assertTrue(str_starts_with($iso, '2027-02-10') || str_starts_with($iso, '2027-02-09'));

        $this->assertSame('ally_unavailable', self::code($this->submitResult()));
    }

    public function test_una_fecha_apartada_por_otra_reserva_impide_nuevas_solicitudes_en_ese_horario(): void
    {
        $this->submitAndAccept();

        $this->assertSame('slot_taken', self::code($this->submitResult(['dinerId' => $this->world->otherDinerId])));
    }

    public function test_las_solicitudes_sin_aceptar_no_bloquean_el_horario_varias_personas_pueden_pedir_la_misma_fecha(): void
    {
        $this->submit();
        $this->submit(['dinerId' => $this->world->otherDinerId]);

        $this->assertCount(2, $this->make(BookingQueries::class)->listForAllyUser($this->world->allyUserId));
    }

    public function test_un_correo_caido_no_revierte_la_solicitud(): void
    {
        $this->fakes->notifier->fail = true;

        $result = $this->submitResult();

        $this->assertTrue($result->isOk());
        $this->assertTrue($this->logger->has('error', 'requestReceived'));
        $this->assertCount(1, $this->make(BookingQueries::class)->listForDiner($this->world->dinerId));
    }

    public function test_lista_las_reservas_del_comensal_y_las_solicitudes_del_aliado(): void
    {
        $this->submit();
        $queries = $this->make(BookingQueries::class);

        $this->assertCount(1, $queries->listForDiner($this->world->dinerId));
        $this->assertCount(0, $queries->listForDiner($this->world->otherDinerId));
        $this->assertCount(1, $queries->listForAllyUser($this->world->allyUserId));
        $this->assertCount(0, $queries->listForAllyUser($this->world->otherAllyUserId));
    }

    // ---- aceptación y rechazo por el aliado ------------------------------------------------------

    public function test_al_aceptar_crea_el_enlace_de_pago_y_aparta_la_fecha_24_horas(): void
    {
        $created = $this->submit();

        $this->assertTrue($this->accept($created->bookingId)->isOk());

        $checkout = $this->fakes->gateway->checkouts[0] ?? $this->fail('No se creó el enlace de pago');
        $this->assertSame($created->folio, $checkout->folio);
        $this->assertSame(780_000, $checkout->total->cents);
        $this->assertSame('valeria.moreno@example.test', $checkout->payerEmail);
        $this->assertEquals(Time::hoursFromNow(24), $checkout->expiresAt);
        $this->assertSame('http://localhost/api/v1/webhooks/mercadopago', $checkout->notificationUrl);
        $this->assertSame("http://localhost:3000/es/bookings/{$created->folio}?payment=success", $checkout->backUrls['success']);
        $this->assertSame('ChefConnectMX · Paquete VIP', $checkout->title);

        $booking = $this->booking($created->bookingId);
        $this->assertSame(BookingStatus::Accepted, $booking->status());
        $this->assertEquals(Time::hoursFromNow(24), $booking->props->paymentDeadline);
        $this->assertSame("https://pay.test/checkout/{$created->folio}", $booking->props->checkoutUrl);
        $this->assertSame(['requestReceived', 'requestAccepted'], $this->fakes->notifier->types());
    }

    public function test_en_eventos_a_menos_de_72_horas_el_plazo_de_pago_es_de_6_horas(): void
    {
        $created = $this->submit(['startsAt' => $this->localAt(2)]);

        $this->accept($created->bookingId);

        $this->assertEquals(Time::hoursFromNow(6), $this->booking($created->bookingId)->props->paymentDeadline);
        $this->assertEquals(Time::hoursFromNow(6), $this->fakes->gateway->checkouts[0]->expiresAt);
    }

    public function test_marca_como_no_reembolsable_una_reserva_a_7_dias_o_menos(): void
    {
        $created = $this->submitAndAccept(['startsAt' => $this->localAt(5)]);

        $this->assertTrue($this->booking($created->bookingId)->props->nonRefundable);
    }

    public function test_solo_el_aliado_de_la_reserva_o_un_administrador_puede_responder(): void
    {
        $created = $this->submit();
        $reject = $this->make(RejectBookingRequest::class);

        $this->assertSame('forbidden', self::code($this->accept($created->bookingId, 'otherAlly')));
        $this->assertSame('forbidden', self::code($this->accept($created->bookingId, 'diner')));
        $this->assertSame('forbidden', self::code($reject->execute(new RejectBookingRequestInput($created->bookingId, $this->world->actors['diner']))));
        $this->assertSame('ok', self::code($this->accept($created->bookingId, 'admin')));
    }

    public function test_no_permite_aceptar_despues_del_plazo_de_24_horas(): void
    {
        $created = $this->submit();
        $this->clock->advanceHours(25);

        $this->assertSame('response_deadline_passed', self::code($this->accept($created->bookingId)));
        $this->assertSame([], $this->fakes->gateway->checkouts);
    }

    public function test_si_la_pasarela_falla_no_se_acepta_nada(): void
    {
        $created = $this->submit();
        $this->fakes->gateway->failCheckout = true;

        $this->assertSame('payment_gateway_failure', self::code($this->accept($created->bookingId)));
        $this->assertSame(BookingStatus::Requested, $this->booking($created->bookingId)->status());
        $this->assertTrue($this->logger->has('error', 'No se pudo crear el enlace de pago'));
    }

    public function test_una_solicitud_ya_aceptada_no_se_acepta_dos_veces(): void
    {
        $created = $this->submitAndAccept();

        $this->assertSame('invalid_transition', self::code($this->accept($created->bookingId)));
    }

    public function test_el_aliado_no_puede_aceptar_dos_solicitudes_que_se_empalman(): void
    {
        $first = $this->submit();
        $second = $this->submit(['dinerId' => $this->world->otherDinerId]);

        $this->assertSame('ok', self::code($this->accept($first->bookingId)));
        $this->assertSame('slot_taken', self::code($this->accept($second->bookingId)));
        $this->assertSame(BookingStatus::Requested, $this->booking($second->bookingId)->status());
    }

    /**
     * En el TS, `Promise.all` entrelazaba dos aceptaciones. Aquí la primera corre completa justo cuando la segunda ya pasó la
     * revisión previa de empalmes y espera a la pasarela: la segunda solo se detiene en la última defensa (el repositorio, con
     * el candado del aliado), que lanza `SlotTakenError` y el caso de uso lo traduce a `slot_taken`.
     */
    public function test_aceptaciones_simultaneas_la_base_de_datos_garantiza_que_solo_una_gana(): void
    {
        $first = $this->submit();
        $second = $this->submit(['dinerId' => $this->world->otherDinerId]);
        $gateway = new InterleavingGateway($this->fakes->gateway);
        $this->app->instance(PaymentGateway::class, $gateway);

        $firstResult = null;
        $gateway->beforeNextCall(function () use (&$firstResult, $first): void {
            $firstResult = $this->accept($first->bookingId);
        });
        $secondResult = $this->accept($second->bookingId);

        $this->assertNotNull($firstResult);
        $outcomes = [self::code($firstResult), self::code($secondResult)];
        sort($outcomes);
        $this->assertSame(['ok', 'slot_taken'], $outcomes);
        // Las dos pasaron la revisión previa y pidieron su enlace de pago: a la segunda la detuvo el repositorio.
        $this->assertCount(2, $this->fakes->gateway->checkouts);
        $this->assertSame(1, DB::table('bookings')->where('status', 'accepted')->count());
        $this->assertSame(BookingStatus::Requested, $this->booking($second->bookingId)->status());
    }

    public function test_al_rechazar_cierra_la_solicitud_sin_cobro_y_avisa_al_comensal(): void
    {
        $created = $this->submit();

        $result = $this->make(RejectBookingRequest::class)->execute(
            new RejectBookingRequestInput($created->bookingId, $this->world->actors['ally'], 'Esa fecha ya no puedo'),
        );

        $this->assertTrue($result->isOk());
        $booking = $this->booking($created->bookingId);
        $this->assertSame(BookingStatus::Rejected, $booking->status());
        $this->assertSame('Esa fecha ya no puedo', $booking->props->rejectionReason);
        $this->assertSame([], $this->fakes->gateway->checkouts);
        $this->assertContains('requestRejected', $this->fakes->notifier->types());
    }

    public function test_no_existe_una_solicitud_inexistente(): void
    {
        $this->assertSame('not_found', self::code($this->accept('00000000-0000-4000-8000-0000000000ee')));
    }
}
