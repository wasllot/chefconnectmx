<?php

declare(strict_types=1);

namespace Tests\Feature\Bookings;

use App\Application\UseCases\Bookings\CancelBooking;
use App\Application\UseCases\Bookings\CancelBookingInput;
use App\Domain\Booking\BookingStatus;
use App\Domain\Booking\CancellationReason;
use App\Domain\Booking\CancelledBy;
use App\Http\Presenters\Json;

/**
 * Acciones sobre una reserva: aceptar, rechazar, cancelar, reprogramar y ejecutar reembolsos. Cada error de negocio llega con
 * su código y su estado HTTP (`ErrorStatus`).
 */
final class BookingActionEndpointsTest extends BookingApiTestCase
{
    // ---- aceptar / rechazar ----------------------------------------------------------------------

    public function test_el_aliado_acepta_la_solicitud_y_responde_null(): void
    {
        $created = $this->submit();
        $this->signIn('ally');

        $this->postJson("/api/v1/bookings/{$created->folio}/accept", [])->assertOk()->assertExactJson(['data' => null]);

        $this->assertSame(BookingStatus::Accepted, $this->booking($created->bookingId)->status());
        $this->assertSame($created->folio, $this->fakes->gateway->checkouts[0]->folio);
    }

    public function test_aceptar_por_uuid_tambien_funciona(): void
    {
        $created = $this->submit();
        $this->signIn('admin');

        $this->postJson("/api/v1/bookings/{$created->bookingId}/accept")->assertOk();

        $this->assertSame(BookingStatus::Accepted, $this->booking($created->bookingId)->status());
    }

    public function test_aceptar_responde_con_el_codigo_y_estado_de_cada_error(): void
    {
        $created = $this->submit();

        $this->signIn('otherAlly');
        $this->postJson("/api/v1/bookings/{$created->folio}/accept")->assertForbidden()->assertJsonPath('error.code', 'forbidden');
        $this->signIn('diner');
        $this->postJson("/api/v1/bookings/{$created->folio}/accept")->assertForbidden();

        $this->signIn('ally');
        $this->postJson('/api/v1/bookings/CCMX-NOEXISTE/accept')->assertNotFound()->assertJsonPath('error.code', 'not_found');

        $this->fakes->gateway->failCheckout = true;
        $this->postJson("/api/v1/bookings/{$created->folio}/accept")
            ->assertStatus(502)
            ->assertJsonPath('error.code', 'payment_gateway_failure');
        $this->fakes->gateway->failCheckout = false;

        $this->postJson("/api/v1/bookings/{$created->folio}/accept")->assertOk();
        $this->postJson("/api/v1/bookings/{$created->folio}/accept")
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'invalid_transition');
    }

    public function test_aceptar_una_solicitud_que_se_empalma_responde_409_slot_taken(): void
    {
        $first = $this->submit();
        $second = $this->submit(['dinerId' => $this->world->otherDinerId]);
        $this->signIn('ally');

        $this->postJson("/api/v1/bookings/{$first->folio}/accept")->assertOk();
        $this->postJson("/api/v1/bookings/{$second->folio}/accept")->assertStatus(409)->assertJsonPath('error.code', 'slot_taken');
        $this->assertSame(BookingStatus::Requested, $this->booking($second->bookingId)->status());
    }

    public function test_aceptar_despues_del_plazo_responde_422_response_deadline_passed(): void
    {
        $created = $this->submit();
        $this->clock->advanceHours(25);
        $this->signIn('ally');

        $this->postJson("/api/v1/bookings/{$created->folio}/accept")
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'response_deadline_passed');
    }

    public function test_el_aliado_rechaza_con_o_sin_motivo(): void
    {
        $first = $this->submit();
        $second = $this->submit(['dinerId' => $this->world->otherDinerId]);
        $this->signIn('ally');

        $this->postJson("/api/v1/bookings/{$first->folio}/reject", ['reason' => 'Esa fecha ya no puedo'])->assertOk()->assertExactJson(['data' => null]);
        $this->postJson("/api/v1/bookings/{$second->folio}/reject", ['reason' => null])->assertOk();

        $this->assertSame('Esa fecha ya no puedo', $this->booking($first->bookingId)->props->rejectionReason);
        $this->assertSame(BookingStatus::Rejected, $this->booking($second->bookingId)->status());
        $this->assertNull($this->booking($second->bookingId)->props->rejectionReason);

        $this->postJson("/api/v1/bookings/{$first->folio}/reject", ['reason' => null])->assertStatus(422)->assertJsonPath('error.code', 'invalid_transition');
        $this->signIn('diner');
        $this->postJson("/api/v1/bookings/{$first->folio}/reject", ['reason' => null])->assertForbidden();
    }

    // ---- cancelar --------------------------------------------------------------------------------

    public function test_el_comensal_cancela_una_reserva_pagada_y_recibe_el_desglose_del_reembolso(): void
    {
        $created = $this->submitAcceptAndPay();
        $this->signIn('diner');

        $response = $this->postJson("/api/v1/bookings/{$created->folio}/cancel", ['reason' => 'standard']);

        $response->assertOk()->assertExactJson(['data' => [
            'outcome' => [
                'kind' => 'refund',
                'party' => 'diner',
                'tier' => 'full',
                'refund' => 750_000,
                'retained' => 0,
                'commission' => 0,
                'allyPayout' => 0,
                'allyCharge' => 0,
                'gatewayFeeBearer' => 'diner',
                'offerAlternativeAlly' => false,
            ],
            'status' => 'cancelled',
        ]]);
        $this->assertCount(1, $this->pendingRefunds());
    }

    public function test_el_aliado_cancela_y_el_desglose_le_carga_la_comision_de_la_pasarela(): void
    {
        $created = $this->submitAcceptAndPay(['startsAt' => $this->localAt(3)]);
        $this->signIn('ally');

        $this->postJson("/api/v1/bookings/{$created->folio}/cancel", ['reason' => 'standard'])
            ->assertOk()
            ->assertJsonPath('data.outcome.kind', 'refund')
            ->assertJsonPath('data.outcome.tier', 'ally_fault')
            ->assertJsonPath('data.outcome.refund', 780_000)
            ->assertJsonPath('data.outcome.allyCharge', 30_000)
            ->assertJsonPath('data.outcome.gatewayFeeBearer', 'ally')
            ->assertJsonPath('data.outcome.offerAlternativeAlly', true);
    }

    public function test_cancelar_antes_de_pagar_responde_no_charge(): void
    {
        $created = $this->submitAndAccept();
        $this->signIn('diner');

        $this->postJson("/api/v1/bookings/{$created->folio}/cancel", ['reason' => 'standard'])
            ->assertOk()
            ->assertExactJson(['data' => ['outcome' => ['kind' => 'no_charge'], 'status' => 'cancelled']]);
    }

    public function test_el_administrador_concede_reprogramar_por_fuerza_mayor(): void
    {
        $created = $this->submitAcceptAndPay();
        $this->signIn('admin');

        $this->postJson("/api/v1/bookings/{$created->folio}/cancel", ['reason' => 'force_majeure'])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'forbidden'); // debe indicar en nombre de quién

        $this->postJson("/api/v1/bookings/{$created->folio}/cancel", ['reason' => 'force_majeure', 'onBehalfOf' => 'diner'])
            ->assertOk()
            ->assertExactJson(['data' => [
                'outcome' => ['kind' => 'reschedule', 'rescheduleUntil' => '2027-07-10T18:00:00.000Z'],
                'status' => 'confirmed',
            ]]);
    }

    public function test_cancelar_responde_con_el_codigo_y_estado_de_cada_error(): void
    {
        $created = $this->submitAcceptAndPay();

        $this->signIn('otherDiner');
        $this->postJson("/api/v1/bookings/{$created->folio}/cancel", ['reason' => 'standard'])->assertForbidden();
        $this->signIn('diner');
        $this->postJson("/api/v1/bookings/{$created->folio}/cancel", ['reason' => 'force_majeure'])->assertForbidden();
        $this->postJson("/api/v1/bookings/{$created->folio}/cancel", ['reason' => 'porque si'])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_failed');
        $this->postJson("/api/v1/bookings/{$created->folio}/cancel", [])->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');
        $this->postJson('/api/v1/bookings/CCMX-NOEXISTE/cancel', ['reason' => 'standard'])->assertNotFound();

        $this->postJson("/api/v1/bookings/{$created->folio}/cancel", ['reason' => 'standard'])->assertOk();
        $this->postJson("/api/v1/bookings/{$created->folio}/cancel", ['reason' => 'standard'])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'invalid_transition');
    }

    // ---- reprogramar -----------------------------------------------------------------------------

    private function grantReschedule(string $bookingId): void
    {
        $this->make(CancelBooking::class)->execute(new CancelBookingInput(
            $bookingId,
            $this->world->actors['admin'],
            CancellationReason::ForceMajeure,
            CancelledBy::Diner,
        ))->unwrap();
    }

    public function test_el_comensal_reprograma_con_el_permiso_del_administrador(): void
    {
        $created = $this->submitAcceptAndPay();
        $this->grantReschedule($created->bookingId);
        $this->signIn('diner');
        $newStart = $this->localAt(90);

        $this->postJson("/api/v1/bookings/{$created->folio}/reschedule", ['newStartsAt' => Json::date($newStart)])
            ->assertOk()
            ->assertExactJson(['data' => null]);

        $this->assertEquals($newStart, $this->booking($created->bookingId)->props->startsAt);
        $this->assertContains('bookingRescheduled', $this->fakes->notifier->types());
    }

    public function test_reprogramar_responde_con_el_codigo_y_estado_de_cada_error(): void
    {
        $created = $this->submitAcceptAndPay();
        $this->signIn('diner');

        // Sin permiso del administrador.
        $this->postJson("/api/v1/bookings/{$created->folio}/reschedule", ['newStartsAt' => Json::date($this->localAt(60))])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'invalid_transition');

        $this->grantReschedule($created->bookingId);
        $this->postJson("/api/v1/bookings/{$created->folio}/reschedule", ['newStartsAt' => '2027-04-10 19:00'])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_failed');
        $this->postJson("/api/v1/bookings/{$created->folio}/reschedule", ['newStartsAt' => Json::date($this->localAt(60, '03:00'))])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'ally_unavailable');

        $this->signIn('ally');
        $this->postJson("/api/v1/bookings/{$created->folio}/reschedule", ['newStartsAt' => Json::date($this->localAt(60))])->assertForbidden();

        $this->submitAcceptAndPay(['dinerId' => $this->world->otherDinerId, 'startsAt' => $this->localAt(60)]);
        $this->signIn('diner');
        $this->postJson("/api/v1/bookings/{$created->folio}/reschedule", ['newStartsAt' => Json::date($this->localAt(60))])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'slot_taken');
    }

    // ---- reembolsos ------------------------------------------------------------------------------

    public function test_el_administrador_ejecuta_el_reembolso_y_la_reserva_queda_reembolsada(): void
    {
        $created = $this->submitAcceptAndPay();
        $this->signIn('diner');
        $this->postJson("/api/v1/bookings/{$created->folio}/cancel", ['reason' => 'standard'])->assertOk();
        $refund = $this->pendingRefunds()[0];

        $this->postJson("/api/v1/admin/refunds/{$refund->id}/execute")->assertForbidden()->assertJsonPath('error.code', 'forbidden');

        $this->signIn('admin');
        $this->fakes->gateway->failRefund = true;
        $this->postJson("/api/v1/admin/refunds/{$refund->id}/execute")->assertStatus(502)->assertJsonPath('error.code', 'payment_gateway_failure');
        $this->fakes->gateway->failRefund = false;

        $this->postJson("/api/v1/admin/refunds/{$refund->id}/execute")->assertOk()->assertExactJson(['data' => null]);
        $this->assertSame(BookingStatus::Refunded, $this->booking($created->bookingId)->status());

        $this->postJson("/api/v1/admin/refunds/{$refund->id}/execute")->assertStatus(422)->assertJsonPath('error.code', 'refund_not_applicable');
        $this->postJson('/api/v1/admin/refunds/00000000-0000-4000-8000-0000000000aa/execute')->assertNotFound();
    }

    public function test_las_acciones_exigen_sesion(): void
    {
        $created = $this->submit();

        foreach (['accept', 'reject', 'cancel', 'reschedule'] as $action) {
            $this->postJson("/api/v1/bookings/{$created->folio}/{$action}", [])->assertUnauthorized();
        }
        $this->postJson('/api/v1/admin/refunds/x/execute')->assertUnauthorized();
    }
}
