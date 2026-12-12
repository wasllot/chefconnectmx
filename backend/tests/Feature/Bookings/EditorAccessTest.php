<?php

declare(strict_types=1);

namespace Tests\Feature\Bookings;

use App\Application\Ports\CheckoutRequest;
use App\Application\UseCases\Bookings\CancelBooking;
use App\Application\UseCases\Bookings\CancelBookingInput;
use App\Domain\Booking\BookingStatus;
use App\Domain\Booking\CancellationReason;
use App\Http\Presenters\Json;

/**
 * El editor (`UserRole::Editor`: contenido, medios y SEO) no tiene acceso a reservas ni a dinero: no ve reservas ajenas (`404`),
 * su listado está vacío y cualquier acción o lectura de administración le responde `403`. Ninguna reserva cambia.
 */
final class EditorAccessTest extends BookingApiTestCase
{
    public function test_el_editor_no_ve_reservas(): void
    {
        $created = $this->submit();
        $this->signInAsEditor();

        $this->getJson('/api/v1/bookings')->assertOk()->assertExactJson(['data' => []]);
        $this->getJson("/api/v1/bookings/{$created->folio}")->assertNotFound()->assertJsonPath('error.code', 'not_found');
        $this->getJson("/api/v1/bookings/{$created->bookingId}")->assertNotFound();
        $this->getJson('/api/v1/admin/bookings')->assertForbidden()->assertJsonPath('error.code', 'forbidden');
    }

    public function test_el_editor_no_puede_actuar_sobre_una_reserva_ni_mover_dinero(): void
    {
        $requested = $this->submit();
        $paid = $this->submitAcceptAndPay(['dinerId' => $this->world->otherDinerId, 'startsAt' => $this->localAt(40)]);
        $this->make(CancelBooking::class)->execute(
            new CancelBookingInput($paid->bookingId, $this->world->actors['otherDiner'], CancellationReason::Standard),
        )->unwrap();
        $refund = $this->pendingRefunds()[0];
        $checkoutsBefore = count($this->fakes->gateway->checkouts);
        $this->signInAsEditor();

        $this->postJson("/api/v1/bookings/{$requested->folio}/accept")->assertForbidden()->assertJsonPath('error.code', 'forbidden');
        $this->postJson("/api/v1/bookings/{$requested->folio}/reject", ['reason' => null])->assertForbidden();
        $this->postJson("/api/v1/bookings/{$requested->folio}/cancel", ['reason' => 'standard'])->assertForbidden();
        $this->postJson("/api/v1/bookings/{$requested->folio}/cancel", ['reason' => 'force_majeure', 'onBehalfOf' => 'diner'])->assertForbidden();
        $this->postJson("/api/v1/bookings/{$requested->folio}/reschedule", ['newStartsAt' => Json::date($this->localAt(60))])->assertForbidden();
        $this->postJson("/api/v1/admin/refunds/{$refund->id}/execute")->assertForbidden()->assertJsonPath('error.code', 'forbidden');

        $this->assertSame(BookingStatus::Requested, $this->booking($requested->bookingId)->status());
        $this->assertSame(BookingStatus::Cancelled, $this->booking($paid->bookingId)->status());
        $this->assertCount($checkoutsBefore, $this->fakes->gateway->checkouts, 'No debe crearse ningún enlace de pago');
        $this->assertNotContains($requested->folio, array_map(static fn (CheckoutRequest $c): string => $c->folio, $this->fakes->gateway->checkouts));
        $this->assertSame([], $this->fakes->gateway->refunds);
    }
}
