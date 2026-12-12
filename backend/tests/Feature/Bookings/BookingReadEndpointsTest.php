<?php

declare(strict_types=1);

namespace Tests\Feature\Bookings;

use App\Application\UseCases\Bookings\CancelBooking;
use App\Application\UseCases\Bookings\CancelBookingInput;
use App\Domain\Booking\CancellationReason;
use App\Domain\Booking\InvoiceData;

/** Lectura de reservas: `GET /bookings`, `GET /bookings/{folio}` y `GET /admin/bookings`; forma exacta del JSON. */
final class BookingReadEndpointsTest extends BookingApiTestCase
{
    /** Las fechas de `BookingDto` (todas ISO‑8601 UTC con `Z`, o `null`). */
    private const DATE_KEYS = [
        'startsAt', 'endsAt', 'sensitiveDataConsentAt', 'termsAcceptedAt', 'acceptanceDeadline', 'paymentDeadline', 'cancelledAt',
        'rescheduleUntil', 'reminderSentAt', 'acceptedAt', 'paidAt', 'completedAt', 'settledAt', 'createdAt', 'updatedAt',
    ];

    public function test_la_reserva_viaja_con_la_forma_exacta_de_booking_view(): void
    {
        // Pagada y luego cancelada por el comensal con más de 20 días: reembolso total menos la comisión de la pasarela.
        $created = $this->submitAcceptAndPay();
        $this->make(CancelBooking::class)->execute(
            new CancelBookingInput($created->bookingId, $this->world->actors['diner'], CancellationReason::Standard),
        );
        $this->signIn('diner');

        $response = $this->getJson("/api/v1/bookings/{$created->folio}");

        $response->assertOk();
        $this->assertSame(['view', 'hasReview'], array_keys($response->json('data')));
        $this->assertFalse($response->json('data.hasReview'));
        $view = $response->json('data.view');
        $this->assertSame(['booking', 'diner', 'ally', 'package', 'zone'], array_keys($view));

        // BookingDto: TODAS las propiedades de BookingProps, en su orden.
        $booking = $view['booking'];
        $this->assertSame(array_keys($this->booking($created->bookingId)->props->toArray()), array_keys($booking));
        foreach (self::DATE_KEYS as $key) {
            $this->assertTrue($booking[$key] === null || preg_match(self::ISO_INSTANT, $booking[$key]) === 1, "{$key}: ".var_export($booking[$key], true));
        }
        $this->assertSame($created->bookingId, $booking['id']);
        $this->assertSame($created->folio, $booking['folio']);
        $this->assertSame($this->world->dinerId, $booking['dinerId']);
        $this->assertSame('2027-02-10T01:00:00.000Z', $booking['startsAt']); // 19:00 en México
        $this->assertSame('2027-02-10T04:00:00.000Z', $booking['endsAt']);
        $this->assertSame('2027-01-10T18:00:00.000Z', $booking['termsAcceptedAt']);
        $this->assertSame('2027-01-11T18:00:00.000Z', $booking['acceptanceDeadline']);
        $this->assertSame('2027-01-11T18:00:00.000Z', $booking['paymentDeadline']);
        $this->assertSame(6, $booking['guests']);
        $this->assertSame(130_000, $booking['pricePerPerson']);
        $this->assertSame(780_000, $booking['total']);
        $this->assertSame(140_400, $booking['commission']);
        $this->assertSame(639_600, $booking['allyPayout']);
        $this->assertSame('cancelled', $booking['status']);
        $this->assertSame('diner', $booking['cancelledBy']);
        $this->assertSame('terms-test', $booking['termsVersion']);
        $this->assertNull($booking['invoice']);
        $this->assertNull($booking['checkoutUrl']);
        $this->assertNull($booking['rescheduleUntil']);
        $this->assertFalse($booking['nonRefundable']);
        $this->assertSame(4, $booking['version']); // insertar, aceptar, confirmar, cancelar
        $this->assertSame([
            ['courseId' => $this->world->mainCourseId, 'dishId' => $this->world->mainDishIds[0]],
            ['courseId' => $this->world->dessertCourseId, 'dishId' => $this->world->dessertDishIds[1]],
        ], $booking['selections']);
        $this->assertSame([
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
        ], $booking['cancellation']);

        $this->assertSame([
            'id' => $this->world->dinerId,
            'fullName' => 'Valeria Moreno',
            'email' => 'valeria.moreno@example.test',
            'phone' => '+52 322 000 0000',
            'locale' => 'es',
        ], $view['diner']);
        $this->assertSame([
            'id' => $this->world->allyId,
            'userId' => $this->world->allyUserId,
            'displayName' => 'Mariana Ortega',
            'slug' => 'mariana-ortega',
            'type' => 'chef',
            'email' => 'mariana.ortega@example.test',
            'locale' => 'es',
        ], $view['ally']);
        $this->assertSame(['id' => $this->world->packageId, 'name' => ['es' => 'Paquete VIP', 'en' => 'VIP Package']], $view['package']);
        $this->assertSame(['id', 'slug', 'name'], array_keys($view['zone']));
        $this->assertSame($this->world->zoneId, $view['zone']['id']);
        $this->assertSame('sayulita', $view['zone']['slug']);
    }

    public function test_una_solicitud_recien_creada_conserva_los_null_explicitos(): void
    {
        $created = $this->submit([
            'invoice' => new InvoiceData('MOPV900101AB1', 'Valeria Moreno', '63732', '612', 'G03'),
        ]);
        $this->signIn('diner');

        $booking = $this->getJson("/api/v1/bookings/{$created->folio}")->assertOk()->json('data.view.booking');

        $this->assertSame('requested', $booking['status']);
        foreach (['paymentDeadline', 'checkoutUrl', 'cancellation', 'cancelledBy', 'acceptedAt', 'paidAt', 'rescheduleUntil', 'notes'] as $key) {
            $this->assertArrayHasKey($key, $booking);
            $this->assertNull($booking[$key], $key);
        }
        $this->assertSame(
            ['rfc' => 'MOPV900101AB1', 'legalName' => 'Valeria Moreno', 'postalCode' => '63732', 'taxRegime' => '612', 'cfdiUse' => 'G03'],
            $booking['invoice'],
        );
    }

    public function test_el_folio_de_la_ruta_tambien_puede_ser_el_uuid_de_la_reserva(): void
    {
        $created = $this->submit();
        $this->signIn('ally');

        $this->getJson("/api/v1/bookings/{$created->bookingId}")
            ->assertOk()
            ->assertJsonPath('data.view.booking.folio', $created->folio);
        $this->getJson('/api/v1/bookings/'.strtoupper($created->bookingId))
            ->assertOk()
            ->assertJsonPath('data.view.booking.id', $created->bookingId);
    }

    public function test_solo_la_ven_su_comensal_su_aliado_y_el_administrador_a_los_demas_404(): void
    {
        $created = $this->submit();

        foreach (['diner', 'ally', 'admin'] as $who) {
            $this->signIn($who);
            $this->getJson("/api/v1/bookings/{$created->folio}")->assertOk();
        }
        foreach (['otherDiner', 'otherAlly'] as $who) {
            $this->signIn($who);
            $this->getJson("/api/v1/bookings/{$created->folio}")
                ->assertNotFound()
                ->assertJsonPath('error.code', 'not_found');
            $this->getJson("/api/v1/bookings/{$created->bookingId}")->assertNotFound();
        }
        $this->getJson('/api/v1/bookings/CCMX-NOEXISTE')->assertNotFound()->assertJsonPath('error.code', 'not_found');
    }

    public function test_get_bookings_responde_segun_el_rol(): void
    {
        $created = $this->submit();

        $this->signIn('diner');
        $this->getJson('/api/v1/bookings')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.booking.folio', $created->folio);
        $this->signIn('otherDiner');
        $this->getJson('/api/v1/bookings')->assertOk()->assertExactJson(['data' => []]);
        $this->signIn('ally');
        $this->getJson('/api/v1/bookings')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.diner.id', $this->world->dinerId);
        $this->signIn('otherAlly');
        $this->getJson('/api/v1/bookings')->assertOk()->assertExactJson(['data' => []]);
        $this->signIn('admin');
        $this->getJson('/api/v1/bookings')->assertOk()->assertExactJson(['data' => []]);
    }

    public function test_get_admin_bookings_lista_las_recientes_con_limite_y_estado_solo_para_el_administrador(): void
    {
        $first = $this->submit();
        $this->clock->advanceHours(1);
        $second = $this->submitAndAccept(['dinerId' => $this->world->otherDinerId, 'startsAt' => $this->localAt(40)]);

        $this->signIn('admin');
        $all = $this->getJson('/api/v1/admin/bookings')->assertOk()->json('data');
        $this->assertSame([$second->folio, $first->folio], array_column(array_column($all, 'booking'), 'folio'));
        $this->getJson('/api/v1/admin/bookings?limit=1')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.booking.folio', $second->folio);
        $this->getJson('/api/v1/admin/bookings?status=requested')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.booking.folio', $first->folio);
        $this->getJson('/api/v1/admin/bookings?status=')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/admin/bookings?status=pagada')->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');
        $this->getJson('/api/v1/admin/bookings?limit=501')->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');

        foreach (['diner', 'ally'] as $who) {
            $this->signIn($who);
            $this->getJson('/api/v1/admin/bookings')->assertForbidden()->assertJsonPath('error.code', 'forbidden');
        }
    }

    public function test_sin_sesion_responde_401(): void
    {
        $created = $this->submit();

        $this->getJson('/api/v1/bookings')->assertUnauthorized()->assertJsonPath('error.code', 'unauthenticated');
        $this->getJson("/api/v1/bookings/{$created->folio}")->assertUnauthorized();
        $this->getJson('/api/v1/admin/bookings')->assertUnauthorized();
    }
}
