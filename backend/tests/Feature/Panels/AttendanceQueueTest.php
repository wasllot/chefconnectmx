<?php

declare(strict_types=1);

namespace Tests\Feature\Panels;

use App\Application\UseCases\Bookings\CheckInBooking;
use App\Application\UseCases\Bookings\CheckInBookingInput;
use App\Domain\Booking\CheckInStep;
use App\Domain\Rules\BusinessRules;
use App\Domain\Shared\MexicoTime;
use App\Http\Presenters\Json;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Cola de trabajo · «Asistencia sin confirmar» (A-04): una reserva pagada cuyo aliado no confirma su asistencia entra a la cola a
 * `attendanceAlertHours` (12 h) del evento, vence al empezar y sale al confirmarse (o al marcar «Voy en camino») o al terminar el
 * evento. Reloj controlado; las reservas se arman con los casos de uso reales.
 */
final class AttendanceQueueTest extends PanelsApiTestCase
{
    /** @var array{bookingId: string, folio: string, endsAt: DateTimeImmutable} */
    private array $booking;

    private DateTimeImmutable $startsAt;

    protected function setUp(): void
    {
        parent::setUp();

        $this->startsAt = self::localAt(30);
        $this->booking = $this->paidBooking($this->startsAt);
    }

    /** @return list<array<string, mixed>> Pendientes de asistencia de la cola, tal como los entrega la API. */
    private function attendanceItems(): array
    {
        $response = $this->actingAsWorld('admin')->getJson(self::API.'/panel/admin/queue')->assertOk();
        /** @var list<array<string, mixed>> $items */
        $items = $response->json('data.items');
        $attendance = array_values(array_filter($items, static fn (array $item): bool => $item['kind'] === 'attendance_unconfirmed'));
        $this->assertSame(count($attendance), $response->json('data.counts.attendance_unconfirmed'));

        return $attendance;
    }

    private function at(float $hoursFromStart): void
    {
        $this->clock->set(MexicoTime::addHours($this->startsAt, $hoursFromStart));
    }

    private function checkIn(CheckInStep $step): void
    {
        $this->service(CheckInBooking::class)
            ->execute(new CheckInBookingInput($this->booking['bookingId'], $this->world->actors['ally'], $step))
            ->unwrap();
    }

    public function test_entra_a_la_cola_a_12_horas_del_evento_con_la_reserva_el_aliado_y_la_hora_y_sale_al_confirmarse(): void
    {
        $this->at(-12 - 1 / 60);
        $this->assertSame([], $this->attendanceItems(), 'un minuto antes de las 12 h todavía no es pendiente');

        $this->at(-12);
        $since = MexicoTime::addHours($this->startsAt, -12);
        $this->assertSame([[
            'kind' => 'attendance_unconfirmed',
            'id' => $this->booking['bookingId'],
            'reference' => $this->booking['folio'],
            'title' => 'Mariana Ortega',
            'detail' => 'mariana.ortega@example.test · +52 322 000 0000',
            'amount' => null,
            'since' => Json::date($since),
            'ageHours' => 0,
            'slaHours' => 12,
            'overdue' => false,
            'startsAt' => Json::date($this->startsAt),
        ]], $this->attendanceItems());

        $this->at(-2);
        [$item] = $this->attendanceItems();
        $this->assertEquals(10.0, $item['ageHours']);
        $this->assertFalse($item['overdue']);

        $this->checkIn(CheckInStep::Attendance);
        $this->assertSame([], $this->attendanceItems(), 'confirmada, sale de la cola');
    }

    public function test_vence_al_empezar_el_evento_y_sale_de_la_cola_cuando_termina(): void
    {
        $this->at(0.5);
        [$item] = $this->attendanceItems();
        $this->assertTrue($item['overdue'], 'el evento ya empezó sin confirmación');
        $this->assertEquals(12.5, $item['ageHours']);

        $this->clock->set(MexicoTime::addMinutes($this->booking['endsAt'], -1));
        $this->assertCount(1, $this->attendanceItems());

        $this->clock->set($this->booking['endsAt']);
        $this->assertSame([], $this->attendanceItems(), 'al terminar el evento sale de la cola');

        $this->completeFinishedBookings();
        $this->assertSame([], $this->attendanceItems());
    }

    public function test_marcar_voy_en_camino_tambien_confirma_la_asistencia(): void
    {
        $this->at(-1);
        $this->assertCount(1, $this->attendanceItems());

        $this->checkIn(CheckInStep::OnTheWay);

        $this->assertSame([], $this->attendanceItems());
        $this->assertNotNull(DB::table('bookings')->where('id', $this->booking['bookingId'])->value('attendance_confirmed_at'));
    }

    public function test_solo_cuentan_las_reservas_pagadas_y_vigentes(): void
    {
        // Otra reserva el mismo día a mediodía (19:00 − 7 h), cancelada por la comensal.
        $cancelled = $this->paidBooking(self::localAt(30, '12:00'));
        $this->cancelBooking($cancelled['bookingId'], $this->world->actors['diner']);

        // A las 11:00 locales ambas estarían dentro de las 12 h.
        $this->at(-8);
        $items = $this->attendanceItems();

        $this->assertSame([$this->booking['folio']], array_column($items, 'reference'), 'la cancelada no es pendiente');
    }

    public function test_la_anticipacion_del_aviso_es_configurable(): void
    {
        $this->app->instance(BusinessRules::class, BusinessRules::create(operations: ['attendanceAlertHours' => 6]));

        $this->at(-7);
        $this->assertSame([], $this->attendanceItems());

        $this->at(-6);
        [$item] = $this->attendanceItems();
        $this->assertSame(6, $item['slaHours']);
        $this->assertSame(Json::date(MexicoTime::addHours($this->startsAt, -6)), $item['since']);
    }

    public function test_la_cola_sigue_siendo_solo_del_administrador(): void
    {
        $this->at(-1);

        $this->assertApiError($this->actingAsWorld('ally')->getJson(self::API.'/panel/admin/queue'), 403, 'forbidden');
        $this->assertApiError($this->actingAsWorld('diner')->getJson(self::API.'/panel/admin/queue'), 403, 'forbidden');
    }
}
