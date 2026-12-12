<?php

declare(strict_types=1);

namespace Tests\Feature\Bookings;

use App\Domain\Booking\BookingStatus;
use App\Domain\Shared\MexicoTime;
use App\Http\Presenters\Json;

/**
 * HTTP de la operación de reservas (F5, docs/API-F5-OPERACION.md): alergias al pedir y al aceptar, check-in, plantillas de
 * mensaje, bandeja del aliado y disponibilidad pública.
 */
final class OperationsEndpointsTest extends BookingApiTestCase
{
    /** @return array<string, mixed> */
    private function allergicBody(): array
    {
        return $this->bookingBody([
            'allergens' => ['sesame', 'peanut'],
            'allergySeverity' => 'severe',
            'dietaryRestrictions' => 'Anafilaxia',
            'hasHealthRestrictions' => true,
            'healthConsent' => true,
        ]);
    }

    // ---- P-05: alergias -------------------------------------------------------------------------

    public function test_una_solicitud_con_alergia_grave_se_acepta_solo_con_la_confirmacion_expresa(): void
    {
        $this->signIn('diner');
        $folio = (string) $this->postJson('/api/v1/bookings', $this->allergicBody())->assertCreated()->json('data.folio');

        $this->getJson("/api/v1/bookings/{$folio}")
            ->assertOk()
            ->assertJsonPath('data.view.booking.allergens', ['peanut', 'sesame'])
            ->assertJsonPath('data.view.booking.allergySeverity', 'severe')
            ->assertJsonPath('data.view.booking.allergiesConfirmedAt', null)
            ->assertJsonPath('data.view.booking.onTheWayAt', null);

        $this->signIn('ally');
        $this->postJson("/api/v1/bookings/{$folio}/accept", [])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'allergies_not_confirmed')
            ->assertJsonPath('error.details.allergens', ['peanut', 'sesame'])
            ->assertJsonPath('error.details.allergySeverity', 'severe');
        $this->postJson("/api/v1/bookings/{$folio}/accept", ['allergiesConfirmed' => false])->assertStatus(422);

        $this->postJson("/api/v1/bookings/{$folio}/accept", ['allergiesConfirmed' => true])->assertOk()->assertExactJson(['data' => null]);
        $this->getJson("/api/v1/bookings/{$folio}")
            ->assertJsonPath('data.view.booking.status', 'accepted')
            ->assertJsonPath('data.view.booking.allergiesConfirmedAt', Json::date($this->clock->now()));
    }

    public function test_valida_la_forma_de_las_alergias(): void
    {
        $this->signIn('diner');

        $this->postJson('/api/v1/bookings', $this->bookingBody(['allergens' => ['kiwi'], 'allergySeverity' => 'mild', 'healthConsent' => true]))
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_failed');
        $this->postJson('/api/v1/bookings', $this->bookingBody(['allergens' => ['egg'], 'allergySeverity' => 'extreme', 'healthConsent' => true]))
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_failed');
        $this->postJson('/api/v1/bookings', $this->bookingBody(['allergens' => ['egg'], 'healthConsent' => true]))
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'allergy_details_invalid');
        $this->postJson('/api/v1/bookings', $this->bookingBody(['allergens' => ['egg'], 'allergySeverity' => 'mild']))
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'health_consent_required');
    }

    // ---- A-04: check-in -------------------------------------------------------------------------

    public function test_check_in_del_aliado_en_orden(): void
    {
        $paid = $this->submitAcceptAndPay();
        $startsAt = $this->booking($paid->bookingId)->props->startsAt;
        $this->signIn('ally');

        $this->postJson("/api/v1/bookings/{$paid->folio}/check-in", ['step' => 'on_the_way'])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'check_in_window_closed');
        $this->postJson("/api/v1/bookings/{$paid->folio}/check-in", ['step' => 'teleport'])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_failed');

        $this->clock->set(MexicoTime::addMinutes($startsAt, -40));
        $this->postJson("/api/v1/bookings/{$paid->bookingId}/check-in", ['step' => 'started'])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'check_in_out_of_order');
        $this->postJson("/api/v1/bookings/{$paid->bookingId}/check-in", ['step' => 'on_the_way'])
            ->assertOk()
            ->assertExactJson(['data' => [
                'step' => 'on_the_way',
                'at' => Json::date($this->clock->now()),
                'checkIn' => [
                    'attendanceConfirmedAt' => Json::date($this->clock->now()),
                    'onTheWayAt' => Json::date($this->clock->now()),
                    'startedAt' => null,
                    'finishedAt' => null,
                ],
            ]]);
        $this->assertContains('allyOnTheWay', $this->fakes->notifier->types());

        $this->signIn('admin');
        $this->postJson("/api/v1/bookings/{$paid->folio}/check-in", ['step' => 'started'])->assertForbidden();
        $this->signIn('diner');
        $this->postJson("/api/v1/bookings/{$paid->folio}/check-in", ['step' => 'started'])->assertForbidden();
        $this->postJson('/api/v1/bookings/CCMX-NOEXISTE/check-in', ['step' => 'started'])->assertNotFound();
    }

    // ---- A-02: bandeja y plantillas ---------------------------------------------------------------

    public function test_la_bandeja_trae_el_detalle_completo_y_agrupa_por_pestana(): void
    {
        $this->signIn('diner');
        $requested = (string) $this->postJson('/api/v1/bookings', [...$this->allergicBody(), 'notes' => 'Cumpleaños sorpresa'])->json('data.folio');
        $rejected = $this->submit(['startsAt' => $this->localAt(40), 'dinerId' => $this->world->otherDinerId]);
        $this->signIn('ally');
        $this->postJson("/api/v1/bookings/{$rejected->folio}/reject", ['reason' => 'unavailable: Tengo boda'])->assertOk();

        $inbox = $this->getJson('/api/v1/panel/ally/requests')->assertOk();

        $this->assertSame([$requested], array_column((array) $inbox->json('data.pending'), 'folio'));
        $this->assertSame([$rejected->folio], array_column((array) $inbox->json('data.history'), 'folio'));
        $this->assertSame([], $inbox->json('data.awaitingPayment'));
        $this->assertSame([], $inbox->json('data.upcoming'));
        $inbox->assertJsonPath('data.pending.0.allergens', ['peanut', 'sesame'])
            ->assertJsonPath('data.pending.0.allergySeverity', 'severe')
            ->assertJsonPath('data.pending.0.dietaryRestrictions', 'Anafilaxia')
            ->assertJsonPath('data.pending.0.notes', 'Cumpleaños sorpresa')
            ->assertJsonPath('data.pending.0.dinerLocale', 'es')
            ->assertJsonPath('data.pending.0.dishes.0.dishName.es', 'Pescado zarandeado')
            ->assertJsonPath('data.history.0.rejectionReason', 'unavailable: Tengo boda')
            ->assertJsonPath('data.history.0.status', BookingStatus::Rejected->value);

        $this->signIn('diner');
        $this->getJson('/api/v1/panel/ally/requests')->assertForbidden();
        $this->signIn('admin');
        $this->getJson('/api/v1/panel/ally/requests?allyId='.$this->world->allyId)->assertOk();
    }

    public function test_plantillas_de_mensaje_del_aliado(): void
    {
        $this->signIn('ally');
        $body = ['name' => 'Agenda llena', 'reasonCode' => 'unavailable', 'body' => ['es' => 'Ese día ya tengo evento.', 'en' => '']];

        $id = (string) $this->postJson('/api/v1/ally/message-templates', $body)->assertCreated()->json('data.id');
        $this->putJson("/api/v1/ally/message-templates/{$id}", [...$body, 'body' => ['es' => 'Tengo boda.', 'en' => 'I have a wedding.']])
            ->assertOk()
            ->assertExactJson(['data' => ['id' => $id]]);

        $list = $this->getJson('/api/v1/ally/message-templates')->assertOk();
        $this->assertSame(['id', 'purpose', 'name', 'reasonCode', 'body', 'createdAt', 'updatedAt'], array_keys((array) $list->json('data.0')));
        $list->assertJsonPath('data.0.body', ['es' => 'Tengo boda.', 'en' => 'I have a wedding.'])
            ->assertJsonPath('data.0.purpose', 'rejection')
            ->assertJsonPath('data.0.reasonCode', 'unavailable');

        $this->postJson('/api/v1/ally/message-templates', [...$body, 'reasonCode' => 'aburrido'])->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');
        $this->postJson('/api/v1/ally/message-templates', [...$body, 'body' => ['es' => '', 'en' => '']])->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');

        $this->signIn('otherAlly');
        $this->deleteJson("/api/v1/ally/message-templates/{$id}")->assertNotFound();
        $this->signIn('diner');
        $this->getJson('/api/v1/ally/message-templates')->assertForbidden();

        $this->signIn('ally');
        $this->deleteJson("/api/v1/ally/message-templates/{$id}")->assertOk()->assertExactJson(['data' => null]);
        $this->assertSame([], $this->getJson('/api/v1/ally/message-templates')->json('data'));
    }

    // ---- Disponibilidad pública -----------------------------------------------------------------

    public function test_la_disponibilidad_es_publica_y_no_expone_datos_personales(): void
    {
        $held = $this->submitAndAccept(['startsAt' => $this->localAt(5, '14:00')]);
        $startsAt = $this->booking($held->bookingId)->props->startsAt;

        $response = $this->getJson("/api/v1/allies/{$this->world->allyId}/availability?from=2027-01-10&to=2027-01-31")->assertOk();

        $this->assertSame(
            ['allyId', 'timezone', 'from', 'to', 'earliestStartsAt', 'maxEventsPerWeek', 'windows', 'blockedDates', 'busy', 'fullWeeks'],
            array_keys((array) $response->json('data')),
        );
        $response->assertJsonPath('data.timezone', 'America/Mexico_City')
            ->assertJsonPath('data.windows.0', ['isoWeekday' => 1, 'start' => '10:00', 'end' => '24:00'])
            ->assertJsonPath('data.busy', [['startsAt' => Json::date($startsAt), 'endsAt' => Json::date(MexicoTime::addMinutes($startsAt, 180))]])
            ->assertJsonPath('data.earliestStartsAt', '2027-01-12T18:00:00.000Z');

        $this->getJson("/api/v1/allies/{$this->world->allyId}/availability?from=2027-01-31&to=2027-01-10")->assertStatus(422);
        $this->getJson("/api/v1/allies/{$this->world->allyId}/availability?from=10-01-2027")->assertStatus(422);
        $this->getJson('/api/v1/allies/00000000-0000-4000-9000-999999999999/availability')->assertNotFound();
    }
}
