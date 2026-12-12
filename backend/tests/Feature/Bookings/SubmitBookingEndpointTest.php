<?php

declare(strict_types=1);

namespace Tests\Feature\Bookings;

use App\Domain\Booking\BookingStatus;
use App\Http\Presenters\Json;

/** `POST /api/v1/bookings`: la solicitud de reserva (RF-07). */
final class SubmitBookingEndpointTest extends BookingApiTestCase
{
    public function test_crea_la_solicitud_y_responde_201_con_su_id_y_folio(): void
    {
        $this->signIn('diner');

        $response = $this->postJson('/api/v1/bookings', $this->bookingBody());

        $response->assertCreated();
        $this->assertSame(['bookingId', 'folio'], array_keys($response->json('data')));
        $booking = $this->booking((string) $response->json('data.bookingId'));
        $this->assertSame($response->json('data.folio'), $booking->props->folio);
        $this->assertSame(BookingStatus::Requested, $booking->status());
        $this->assertSame(780_000, $booking->props->total->cents);
        $this->assertSame($this->world->dinerId, $booking->props->dinerId);
        $this->assertSame(['requestReceived'], $this->fakes->notifier->types());
    }

    public function test_el_comensal_sale_del_token_nunca_del_cuerpo(): void
    {
        $this->signIn('diner');

        $response = $this->postJson('/api/v1/bookings', $this->bookingBody(['dinerId' => $this->world->otherDinerId]));

        $response->assertCreated();
        $this->assertSame($this->world->dinerId, $this->booking((string) $response->json('data.bookingId'))->props->dinerId);
    }

    public function test_acepta_datos_de_factura_y_restricciones_con_consentimiento(): void
    {
        $this->signIn('diner');

        $response = $this->postJson('/api/v1/bookings', $this->bookingBody([
            'dietaryRestrictions' => '  Alergia a los mariscos  ',
            'hasHealthRestrictions' => true,
            'healthConsent' => true,
            'invoice' => ['rfc' => 'mopv900101ab1', 'legalName' => 'Valeria Moreno', 'postalCode' => '63732', 'taxRegime' => '612', 'cfdiUse' => 'G03'],
        ]));

        $response->assertCreated();
        $props = $this->booking((string) $response->json('data.bookingId'))->props;
        $this->assertSame('Alergia a los mariscos', $props->dietaryRestrictions);
        $this->assertNotNull($props->sensitiveDataConsentAt);
        $this->assertSame('MOPV900101AB1', $props->invoice?->rfc);
        $this->assertSame('G03', $props->invoice->cfdiUse);
    }

    public function test_un_error_de_negocio_responde_422_con_su_codigo_y_mensaje(): void
    {
        $this->signIn('diner');

        $this->postJson('/api/v1/bookings', $this->bookingBody(['acceptedTerms' => false]))
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'terms_not_accepted')
            ->assertJsonPath('error.message', 'Debes aceptar los Términos y Condiciones');

        $this->postJson('/api/v1/bookings', $this->bookingBody(['guests' => 11]))
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'guests_out_of_range')
            ->assertJsonPath('error.details.max', 10);
    }

    public function test_una_fecha_ya_apartada_responde_409_slot_taken(): void
    {
        $this->submitAndAccept();
        $this->signIn('otherDiner');

        $this->postJson('/api/v1/bookings', $this->bookingBody())
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'slot_taken');
    }

    public function test_una_peticion_mal_formada_responde_422_validation_failed(): void
    {
        $this->signIn('diner');

        $response = $this->postJson('/api/v1/bookings', $this->bookingBody([
            'startsAt' => '2027-02-10 19:00', // sin zona: ambiguo
            'guests' => 'seis',
            'selections' => [['courseId' => 'no-es-uuid', 'dishId' => $this->world->mainDishIds[0]]],
        ]));

        $response->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');
        $fields = array_keys((array) $response->json('error.details.fields'));
        $this->assertEqualsCanonicalizing(['startsAt', 'guests', 'selections.0.courseId'], $fields);
    }

    public function test_acepta_el_instante_con_desfase_horario_y_lo_guarda_en_utc(): void
    {
        $this->signIn('diner');
        $startsAt = $this->localAt(30); // 19:00 en México = 01:00Z del día siguiente

        $response = $this->postJson('/api/v1/bookings', $this->bookingBody(['startsAt' => $startsAt->setTimezone(new \DateTimeZone('-06:00'))->format('Y-m-d\TH:i:sP')]));

        $response->assertCreated();
        $this->assertSame(Json::date($startsAt), Json::date($this->booking((string) $response->json('data.bookingId'))->props->startsAt));
    }

    public function test_sin_sesion_responde_401(): void
    {
        $this->postJson('/api/v1/bookings', $this->bookingBody())
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'unauthenticated');
    }
}
