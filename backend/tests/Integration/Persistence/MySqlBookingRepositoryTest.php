<?php

declare(strict_types=1);

namespace Tests\Integration\Persistence;

use App\Application\Errors\ConcurrencyError;
use App\Application\Errors\SlotTakenError;
use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingSelection;
use App\Domain\Booking\BookingStatus;
use App\Domain\Booking\CancelledBy;
use App\Domain\Booking\InvoiceData;
use App\Domain\Booking\RefundOutcome;
use App\Domain\Booking\RefundTier;
use App\Domain\Catalog\HeldEvent;
use App\Domain\Shared\GatewayFeeBearer;
use App\Domain\Shared\MexicoTime;
use App\Domain\Shared\Money;
use App\Infrastructure\Persistence\MySqlBookingRepository;
use Illuminate\Support\Facades\DB;
use Tests\IntegrationTestCase;
use Tests\Support\Time;
use Tests\Support\World;

/**
 * `MySqlBookingRepository` contra MySQL/MariaDB real: ida y vuelta del agregado, control optimista, consultas de los trabajos
 * programados y la garantía de no empalme (antes restricción de exclusión de PostgreSQL; ver el bloque "reservas" de
 * `tests/integration/schema.test.ts`). La concurrencia con dos conexiones está en `SlotConcurrencyTest`.
 */
final class MySqlBookingRepositoryTest extends IntegrationTestCase
{
    use BookingFixtures;

    private World $world;

    private MySqlBookingRepository $repo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->world = $this->seedWorld();
        $this->repo = $this->app->make(MySqlBookingRepository::class);
    }

    // ---- Ida y vuelta --------------------------------------------------------------------------

    public function test_guarda_y_lee_una_reserva_con_todas_sus_propiedades(): void
    {
        $w = $this->world;
        $booking = $this->aBooking($w, 1, [
            'selections' => [
                new BookingSelection($w->mainCourseId, $w->mainDishIds[1]),
                new BookingSelection($w->dessertCourseId, $w->dessertDishIds[0]),
            ],
            'address' => 'Av. Revolución 5, Sayulita — casa "Ñandú"',
            'dietaryRestrictions' => 'Sin gluten',
            'hasHealthRestrictions' => true,
            'sensitiveDataConsentAt' => MexicoTime::addMilliseconds(Time::hoursFromNow(-2), 123),
            'notes' => 'Llegar por la puerta lateral 🍤',
            'invoice' => new InvoiceData('XAXX010101000', 'Comensal SA de CV', '63732', '601', 'G03'),
            'termsVersion' => 'terms-2027-01',
            'termsAcceptedAt' => Time::hoursFromNow(-2),
            'status' => BookingStatus::Cancelled,
            'acceptanceDeadline' => Time::hoursFromNow(-1),
            'paymentDeadline' => Time::hoursFromNow(20),
            'nonRefundable' => true,
            'checkoutUrl' => 'https://pago.example/checkout?pref=123&x=y',
            'rejectionReason' => 'Sin motivo',
            'cancelledAt' => MexicoTime::addMilliseconds(Time::hoursFromNow(5), 7),
            'cancelledBy' => CancelledBy::Ally,
            'cancellation' => new RefundOutcome(
                party: CancelledBy::Ally,
                tier: RefundTier::AllyFault,
                refund: Money::fromCents(600_000),
                retained: Money::zero(),
                commission: Money::zero(),
                allyPayout: Money::zero(),
                allyCharge: Money::fromCents(21_000),
                gatewayFeeBearer: GatewayFeeBearer::Ally,
                offerAlternativeAlly: true,
            ),
            'rescheduleUntil' => Time::daysFromNow(60),
            'reminderSentAt' => Time::hoursFromNow(4),
            'acceptedAt' => Time::hoursFromNow(1),
            'paidAt' => Time::hoursFromNow(2),
            'completedAt' => Time::hoursFromNow(6),
            'settledAt' => Time::hoursFromNow(7),
            'createdAt' => Time::hoursFromNow(-3),
            'updatedAt' => Time::hoursFromNow(5),
        ]);

        $saved = $this->repo->insert($booking);

        $this->assertSame(1, $saved->props->version);
        $expected = $booking->props->with(['version' => 1]);
        $this->assertEquals($expected, $this->repo->findById($booking->id())?->props);
        $this->assertEquals($expected, $this->repo->findByFolio($booking->props->folio)?->props);
        $this->assertSameInstant($booking->props->cancelledAt ?? Time::now(), $this->repo->findById($booking->id())?->props->cancelledAt);

        // El JSON guardado usa las mismas claves que el mapeador TS (compatibilidad con los datos existentes).
        $row = DB::table('bookings')->where('id', $booking->id())->first();
        $this->assertNotNull($row);
        $this->assertJsonObject(
            ['rfc' => 'XAXX010101000', 'legalName' => 'Comensal SA de CV', 'postalCode' => '63732', 'taxRegime' => '601', 'cfdiUse' => 'G03'],
            $row->invoice,
        );
        $this->assertJsonObject(
            ['party' => 'ally', 'tier' => 'ally_fault', 'refundCents' => 600_000, 'retainedCents' => 0, 'commissionCents' => 0,
                'allyPayoutCents' => 0, 'allyChargeCents' => 21_000, 'gatewayFeeBearer' => 'ally', 'offerAlternativeAlly' => true],
            $row->cancellation,
        );
        $this->assertSame(2, DB::table('booking_selections')->where('booking_id', $booking->id())->count());
    }

    public function test_guarda_y_lee_una_solicitud_con_los_campos_opcionales_vacios(): void
    {
        $booking = $this->aBooking($this->world, 2);

        $this->repo->insert($booking);

        $loaded = $this->repo->findById($booking->id());
        $this->assertEquals($booking->props->with(['version' => 1]), $loaded?->props);
        $this->assertSame([], $loaded->props->selections);
        $this->assertNull($loaded->props->invoice);
        $this->assertNull($loaded->props->cancellation);
    }

    public function test_devuelve_null_si_la_reserva_no_existe(): void
    {
        $this->assertNull($this->repo->findById(self::bookingId(99)));
        $this->assertNull($this->repo->findByFolio('CCMX-NOEXISTE'));
        $this->assertNull($this->repo->lockById(self::bookingId(99)));
        $this->assertNull($this->repo->lockByFolio('CCMX-NOEXISTE'));
    }

    public function test_lock_by_id_y_lock_by_folio_leen_la_reserva_dentro_de_la_transaccion(): void
    {
        $booking = $this->repo->insert($this->aBooking($this->world, 3));

        $this->assertEquals($booking->props, $this->repo->lockById($booking->id())?->props);
        $this->assertEquals($booking->props, $this->repo->lockByFolio($booking->props->folio)?->props);
    }

    // ---- Concurrencia optimista ------------------------------------------------------------

    public function test_update_persiste_los_cambios_e_incrementa_la_version(): void
    {
        $saved = $this->repo->insert($this->aBooking($this->world, 4));
        $this->clock->advanceHours(1);
        $accepted = Booking::rehydrate($saved->props->with([
            'status' => BookingStatus::Accepted,
            'acceptedAt' => $this->clock->now(),
            'paymentDeadline' => Time::hoursFromNow(25),
            'checkoutUrl' => 'https://pago.example/1',
            'updatedAt' => $this->clock->now(),
        ]));

        $updated = $this->repo->update($accepted);

        $this->assertSame(2, $updated->props->version);
        $this->assertEquals($accepted->props->with(['version' => 2]), $this->repo->findById($saved->id())?->props);
    }

    public function test_update_con_una_version_vieja_lanza_concurrency_error_y_no_escribe(): void
    {
        $v1 = $this->repo->insert($this->aBooking($this->world, 5));
        $this->repo->update(Booking::rehydrate($v1->props->with(['notes' => 'primera edición'])));

        try {
            $this->repo->update(Booking::rehydrate($v1->props->with(['notes' => 'edición con versión vieja'])));
            $this->fail('Debió lanzar ConcurrencyError');
        } catch (ConcurrencyError) {
            $this->addToAssertionCount(1);
        }

        $current = $this->repo->findById($v1->id());
        $this->assertSame(2, $current?->props->version);
        $this->assertSame('primera edición', $current->props->notes);
    }

    // ---- Agenda del aliado -----------------------------------------------------------------

    public function test_held_events_devuelve_solo_lo_que_aparta_la_fecha_en_el_rango_y_excluye_la_indicada(): void
    {
        $w = $this->world;
        $this->repo->insert($this->aHeldBooking($w, 1, '2027-03-01T02:00:00Z', '2027-03-01T05:00:00Z', BookingStatus::Accepted));
        $this->repo->insert($this->aHeldBooking($w, 2, '2027-03-01T10:00:00Z', '2027-03-01T13:00:00Z'));
        $this->repo->insert($this->aHeldBooking($w, 3, '2027-03-01T03:00:00Z', '2027-03-01T06:00:00Z', BookingStatus::Requested));
        $this->repo->insert($this->aHeldBooking($w, 4, '2027-03-01T14:00:00Z', '2027-03-01T17:00:00Z', BookingStatus::Cancelled));
        $this->repo->insert($this->aHeldBooking($w, 5, '2027-03-05T02:00:00Z', '2027-03-05T05:00:00Z', BookingStatus::Accepted));
        // Termina justo cuando empieza el rango: no se traslapa (intervalo semiabierto).
        $this->repo->insert($this->aHeldBooking($w, 6, '2027-02-28T21:00:00Z', '2027-03-01T00:00:00Z'));
        $this->repo->insert($this->aHeldBooking($w, 7, '2027-03-01T02:00:00Z', '2027-03-01T05:00:00Z', overrides: ['allyId' => $w->otherAllyId]));
        $this->repo->insert($this->aHeldBooking($w, 8, '2027-03-01T20:00:00Z', '2027-03-01T23:00:00Z', BookingStatus::Completed));

        $from = self::at('2027-03-01T00:00:00Z');
        $to = self::at('2027-03-02T00:00:00Z');

        $this->assertEquals([
            new HeldEvent(self::at('2027-03-01T02:00:00Z'), self::at('2027-03-01T05:00:00Z')),
            new HeldEvent(self::at('2027-03-01T10:00:00Z'), self::at('2027-03-01T13:00:00Z')),
            new HeldEvent(self::at('2027-03-01T20:00:00Z'), self::at('2027-03-01T23:00:00Z')),
        ], $this->repo->heldEvents($w->allyId, $from, $to));

        $this->assertEquals([
            new HeldEvent(self::at('2027-03-01T02:00:00Z'), self::at('2027-03-01T05:00:00Z')),
            new HeldEvent(self::at('2027-03-01T20:00:00Z'), self::at('2027-03-01T23:00:00Z')),
        ], $this->repo->heldEvents($w->allyId, $from, $to, self::bookingId(2)));

        $this->assertSame([], $this->repo->heldEvents($w->otherAllyId, self::at('2027-03-02T00:00:00Z'), self::at('2027-03-03T00:00:00Z')));
    }

    // ---- Consultas de los trabajos programados ---------------------------------------------

    public function test_find_overdue_devuelve_solicitudes_y_aceptaciones_con_plazo_vencido_por_antiguedad(): void
    {
        $w = $this->world;
        $now = Time::now();
        $past = Time::hoursFromNow(-1);
        $future = Time::hoursFromNow(1);
        $this->repo->insert($this->aBooking($w, 1, ['acceptanceDeadline' => $past, 'createdAt' => Time::hoursFromNow(-10)]));
        $this->repo->insert($this->aBooking($w, 2, ['acceptanceDeadline' => $future, 'createdAt' => Time::hoursFromNow(-11)]));
        $this->repo->insert($this->aBooking($w, 3, [
            'status' => BookingStatus::Accepted, 'startsAt' => Time::daysFromNow(31), 'acceptanceDeadline' => $past,
            'paymentDeadline' => $past, 'createdAt' => Time::hoursFromNow(-12),
        ]));
        $this->repo->insert($this->aBooking($w, 4, [
            'status' => BookingStatus::Accepted, 'startsAt' => Time::daysFromNow(32), 'acceptanceDeadline' => $past,
            'paymentDeadline' => $future, 'createdAt' => Time::hoursFromNow(-13),
        ]));
        $this->repo->insert($this->aBooking($w, 5, [
            'status' => BookingStatus::Confirmed, 'startsAt' => Time::daysFromNow(33), 'acceptanceDeadline' => $past,
            'paymentDeadline' => $past, 'createdAt' => Time::hoursFromNow(-14),
        ]));
        // El plazo vence exactamente ahora: todavía no está vencido.
        $this->repo->insert($this->aBooking($w, 6, ['acceptanceDeadline' => $now, 'createdAt' => Time::hoursFromNow(-15)]));

        $this->assertSame([self::folio(3), self::folio(1)], self::folios($this->repo->findOverdue($now, 10)));
        $this->assertSame([self::folio(3)], self::folios($this->repo->findOverdue($now, 1)));
    }

    public function test_find_finished_devuelve_confirmadas_cuyo_servicio_ya_termino_por_hora_de_termino(): void
    {
        $w = $this->world;
        $now = Time::now();
        $this->repo->insert($this->aBooking($w, 1, ['status' => BookingStatus::Confirmed, 'startsAt' => Time::hoursFromNow(-10)]));
        // Termina justo ahora: ya terminó.
        $this->repo->insert($this->aBooking($w, 2, ['status' => BookingStatus::Confirmed, 'startsAt' => Time::hoursFromNow(-3)]));
        $this->repo->insert($this->aBooking($w, 3, ['status' => BookingStatus::Confirmed, 'startsAt' => Time::hoursFromNow(1)]));
        $this->repo->insert($this->aBooking($w, 4, ['status' => BookingStatus::Completed, 'startsAt' => Time::hoursFromNow(-20)]));

        $this->assertSame([self::folio(1), self::folio(2)], self::folios($this->repo->findFinished($now, 10)));
        $this->assertSame([self::folio(1)], self::folios($this->repo->findFinished($now, 1)));
    }

    public function test_find_confirmed_starting_between_devuelve_confirmadas_proximas_por_fecha_del_servicio(): void
    {
        $w = $this->world;
        $now = Time::now();
        $confirmed = fn (int $n, int $hours, array $extra = []): Booking => $this->aBooking($w, $n, [
            'status' => BookingStatus::Confirmed, 'startsAt' => Time::hoursFromNow($hours), ...$extra,
        ]);
        $this->repo->insert($confirmed(1, 24));
        $this->repo->insert($confirmed(2, 10));
        $this->repo->insert($confirmed(3, 30, ['reminderSentAt' => Time::hoursFromNow(-1)]));
        $this->repo->insert($confirmed(4, 72));
        $this->repo->insert($confirmed(5, 0));
        $this->repo->insert($confirmed(6, 40, ['status' => BookingStatus::Accepted]));
        $this->repo->insert($confirmed(7, 48));

        // Los tramos de recordatorio ya enviados los lleva `booking_reminders` (no se filtra por `reminder_sent_at`).
        $before = Time::hoursFromNow(48);
        $this->assertSame(
            [self::folio(2), self::folio(1), self::folio(3), self::folio(7)],
            self::folios($this->repo->findConfirmedStartingBetween($now, $before, 10)),
        );
        $this->assertSame([self::folio(2), self::folio(1)], self::folios($this->repo->findConfirmedStartingBetween($now, $before, 2)));
        $this->assertSame([self::folio(3), self::folio(7)], self::folios($this->repo->findConfirmedStartingBetween($now, $before, 2, 2)));
    }

    // ---- Garantía de no empalme (bloque "reservas" de schema.test.ts) ---------------------

    public function test_impide_dos_eventos_empalmados_que_aparten_la_agenda_del_aliado(): void
    {
        $this->repo->insert($this->aHeldBooking($this->world, 1, '2027-03-01T02:00:00Z', '2027-03-01T05:00:00Z'));

        $this->assertSlotTaken(fn () => $this->repo->insert(
            $this->aHeldBooking($this->world, 2, '2027-03-01T04:00:00Z', '2027-03-01T07:00:00Z', BookingStatus::Accepted),
        ));
        $this->assertSame(1, DB::table('bookings')->count());
    }

    public function test_las_solicitudes_sin_aceptar_no_bloquean_la_agenda(): void
    {
        $this->repo->insert($this->aHeldBooking($this->world, 1, '2027-03-01T02:00:00Z', '2027-03-01T05:00:00Z'));
        $this->repo->insert($this->aHeldBooking($this->world, 2, '2027-03-01T03:00:00Z', '2027-03-01T06:00:00Z', BookingStatus::Requested));

        $this->assertSame(2, DB::table('bookings')->count());
    }

    public function test_al_vencer_o_cancelarse_una_reserva_el_horario_queda_libre(): void
    {
        $first = $this->repo->insert($this->aHeldBooking($this->world, 1, '2027-03-01T02:00:00Z', '2027-03-01T05:00:00Z', BookingStatus::Accepted));
        $this->repo->update(Booking::rehydrate($first->props->with(['status' => BookingStatus::Expired])));

        $second = $this->repo->insert($this->aHeldBooking($this->world, 2, '2027-03-01T02:00:00Z', '2027-03-01T05:00:00Z', BookingStatus::Accepted));
        $this->repo->update(Booking::rehydrate($second->props->with(['status' => BookingStatus::Cancelled])));

        $this->repo->insert($this->aHeldBooking($this->world, 3, '2027-03-01T02:00:00Z', '2027-03-01T05:00:00Z'));
        $this->assertSame(3, DB::table('bookings')->count());
    }

    public function test_los_eventos_pegados_no_se_empalman(): void
    {
        $this->repo->insert($this->aHeldBooking($this->world, 1, '2027-03-01T02:00:00Z', '2027-03-01T05:00:00Z'));
        $this->repo->insert($this->aHeldBooking($this->world, 2, '2027-03-01T05:00:00Z', '2027-03-01T08:00:00Z'));
        $this->repo->insert($this->aHeldBooking($this->world, 3, '2027-02-28T23:00:00Z', '2027-03-01T02:00:00Z'));

        $this->assertSame(3, DB::table('bookings')->count());
    }

    public function test_el_empalme_es_por_aliado(): void
    {
        $this->repo->insert($this->aHeldBooking($this->world, 1, '2027-03-01T02:00:00Z', '2027-03-01T05:00:00Z'));
        $this->repo->insert($this->aHeldBooking($this->world, 2, '2027-03-01T02:00:00Z', '2027-03-01T05:00:00Z', overrides: ['allyId' => $this->world->otherAllyId]));

        $this->assertSame(2, DB::table('bookings')->count());
    }

    public function test_aceptar_una_solicitud_empalmada_lanza_slot_taken_error_sin_escribir(): void
    {
        $this->repo->insert($this->aHeldBooking($this->world, 1, '2027-03-01T02:00:00Z', '2027-03-01T05:00:00Z'));
        $request = $this->repo->insert($this->aHeldBooking($this->world, 2, '2027-03-01T03:00:00Z', '2027-03-01T06:00:00Z', BookingStatus::Requested));

        $this->assertSlotTaken(fn () => $this->repo->update(Booking::rehydrate($request->props->with(['status' => BookingStatus::Accepted]))));

        $stored = $this->repo->findById($request->id());
        $this->assertSame(BookingStatus::Requested, $stored?->status());
        $this->assertSame(1, $stored->props->version);
    }

    public function test_actualizar_o_reprogramar_una_reserva_no_choca_consigo_misma(): void
    {
        $confirmed = $this->repo->insert($this->aHeldBooking($this->world, 1, '2027-03-01T02:00:00Z', '2027-03-01T05:00:00Z'));

        $moved = $this->repo->update(Booking::rehydrate($confirmed->props->with([
            'startsAt' => self::at('2027-03-01T03:00:00Z'),
            'endsAt' => self::at('2027-03-01T06:00:00Z'),
        ])));
        $completed = $this->repo->update(Booking::rehydrate($moved->props->with(['status' => BookingStatus::Completed])));

        $this->assertSame(3, $completed->props->version);
        $this->assertSameInstant(self::at('2027-03-01T03:00:00Z'), $this->repo->findById($confirmed->id())?->props->startsAt);
    }

    public function test_reprogramar_sobre_otro_evento_lanza_slot_taken_error(): void
    {
        $this->repo->insert($this->aHeldBooking($this->world, 1, '2027-03-01T02:00:00Z', '2027-03-01T05:00:00Z'));
        $other = $this->repo->insert($this->aHeldBooking($this->world, 2, '2027-03-02T02:00:00Z', '2027-03-02T05:00:00Z'));

        $this->assertSlotTaken(fn () => $this->repo->update(Booking::rehydrate($other->props->with([
            'startsAt' => self::at('2027-03-01T04:59:00Z'),
            'endsAt' => self::at('2027-03-01T07:59:00Z'),
        ]))));
        $this->assertSameInstant(self::at('2027-03-02T02:00:00Z'), $this->repo->findById($other->id())?->props->startsAt);
    }

    public function test_con_version_vieja_gana_concurrency_error_aunque_tambien_haya_empalme(): void
    {
        $this->repo->insert($this->aHeldBooking($this->world, 1, '2027-03-01T02:00:00Z', '2027-03-01T05:00:00Z'));
        $v1 = $this->repo->insert($this->aHeldBooking($this->world, 2, '2027-03-01T03:00:00Z', '2027-03-01T06:00:00Z', BookingStatus::Requested));
        $this->repo->update(Booking::rehydrate($v1->props->with(['notes' => 'otra edición'])));

        $this->expectException(ConcurrencyError::class);
        $this->repo->update(Booking::rehydrate($v1->props->with(['status' => BookingStatus::Accepted])));
    }

    private function assertSlotTaken(callable $operation): void
    {
        try {
            $operation();
        } catch (SlotTakenError) {
            $this->addToAssertionCount(1);

            return;
        }
        $this->fail('Debió lanzar SlotTakenError');
    }
}
