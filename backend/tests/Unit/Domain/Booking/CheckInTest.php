<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Booking;

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingStatus;
use App\Domain\Booking\CheckInStep;
use App\Domain\Booking\RescheduleInput;
use App\Domain\Rules\BusinessRules;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\MexicoTime;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Unit\Domain\Support\DomainBuilders as B;

/** Check-in del aliado (A-04): estado, idempotencia, orden y ventana alrededor de la hora del evento. */
final class CheckInTest extends TestCase
{
    private BusinessRules $rules;

    private DateTimeImmutable $startsAt;

    protected function setUp(): void
    {
        $this->rules = BusinessRules::defaults(); // ventana: 240 min antes del inicio, 360 min después del fin
        $this->startsAt = B::daysFromNow(3);
    }

    /** @param  array<string, mixed>  $overrides */
    private function booking(array $overrides = []): Booking
    {
        return B::aBooking(['startsAt' => $this->startsAt, 'endsAt' => MexicoTime::addHours($this->startsAt, 3), ...$overrides]);
    }

    private function at(int $minutesFromStart): DateTimeImmutable
    {
        return MexicoTime::addMinutes($this->startsAt, $minutesFromStart);
    }

    #[Test]
    public function marca_en_orden_voy_en_camino_inicie_y_termine_con_su_hora(): void
    {
        $onTheWay = $this->booking()->checkIn(CheckInStep::OnTheWay, $this->at(-60), $this->rules)->unwrap();
        $started = $onTheWay->checkIn(CheckInStep::Started, $this->at(5), $this->rules)->unwrap();
        $finished = $started->checkIn(CheckInStep::Finished, $this->at(190), $this->rules)->unwrap();

        $this->assertEquals($this->at(-60), $finished->props->onTheWayAt);
        $this->assertEquals($this->at(5), $finished->props->startedAt);
        $this->assertEquals($this->at(190), $finished->props->finishedAt);
        // «Voy en camino» confirma también la asistencia si faltaba.
        $this->assertEquals($this->at(-60), $finished->props->attendanceConfirmedAt);
    }

    #[Test]
    public function no_se_salta_pasos(): void
    {
        $started = $this->booking()->checkIn(CheckInStep::Started, $this->at(0), $this->rules);
        $this->assertSame(ErrorCode::CheckInOutOfOrder, $started->error()->errorCode);
        $this->assertSame(['step' => 'started', 'requires' => 'on_the_way'], $started->error()->details);

        $finished = $this->booking(['onTheWayAt' => $this->at(-30)])->checkIn(CheckInStep::Finished, $this->at(100), $this->rules);
        $this->assertSame(ErrorCode::CheckInOutOfOrder, $finished->error()->errorCode);
    }

    #[Test]
    public function un_paso_ya_marcado_conserva_su_hora_original(): void
    {
        $marked = $this->booking(['onTheWayAt' => $this->at(-90)]);

        $again = $marked->checkIn(CheckInStep::OnTheWay, $this->at(-10), $this->rules)->unwrap();

        $this->assertEquals($this->at(-90), $again->props->onTheWayAt);
    }

    #[Test]
    public function solo_cerca_de_la_hora_del_evento(): void
    {
        // Abre 240 minutos antes del inicio…
        $early = $this->booking()->checkIn(CheckInStep::OnTheWay, $this->at(-241), $this->rules);
        $this->assertSame(ErrorCode::CheckInWindowClosed, $early->error()->errorCode);
        $this->assertTrue($this->booking()->checkIn(CheckInStep::OnTheWay, $this->at(-240), $this->rules)->isOk());

        // …y cierra 360 minutos después del fin (el evento dura 180).
        $started = $this->booking(['onTheWayAt' => $this->at(-30), 'startedAt' => $this->at(0)]);
        $this->assertTrue($started->checkIn(CheckInStep::Finished, $this->at(180 + 360), $this->rules)->isOk());
        $late = $started->checkIn(CheckInStep::Finished, $this->at(180 + 361), $this->rules);
        $this->assertSame(ErrorCode::CheckInWindowClosed, $late->error()->errorCode);
    }

    #[Test]
    public function la_ventana_es_configurable(): void
    {
        $rules = BusinessRules::fromOverrides(['operations' => ['checkInOpensMinutesBefore' => 30]]);

        $this->assertSame(ErrorCode::CheckInWindowClosed, $this->booking()->checkIn(CheckInStep::OnTheWay, $this->at(-31), $rules)->error()->errorCode);
        $this->assertTrue($this->booking()->checkIn(CheckInStep::OnTheWay, $this->at(-30), $rules)->isOk());
    }

    #[Test]
    public function la_asistencia_se_confirma_cuando_sea_antes_del_fin_del_servicio(): void
    {
        $confirmed = $this->booking()->checkIn(CheckInStep::Attendance, B::now(), $this->rules)->unwrap();
        $this->assertEquals(B::now(), $confirmed->props->attendanceConfirmedAt);

        $late = $this->booking()->checkIn(CheckInStep::Attendance, $this->at(180), $this->rules);
        $this->assertSame(ErrorCode::CheckInWindowClosed, $late->error()->errorCode);
    }

    #[Test]
    public function solo_reservas_pagadas_y_vigentes(): void
    {
        foreach ([BookingStatus::Requested, BookingStatus::Accepted, BookingStatus::Cancelled, BookingStatus::Settled] as $status) {
            $result = $this->booking(['status' => $status])->checkIn(CheckInStep::OnTheWay, $this->at(-30), $this->rules);
            $this->assertSame(ErrorCode::InvalidTransition, $result->error()->errorCode, $status->value);
        }

        // El planificador la pasa a `completed` al llegar el fin: el aliado aún puede marcar «Terminé» dentro de la ventana.
        $completed = $this->booking(['status' => BookingStatus::Completed, 'onTheWayAt' => $this->at(-30), 'startedAt' => $this->at(0)]);
        $this->assertTrue($completed->checkIn(CheckInStep::Finished, $this->at(200), $this->rules)->isOk());
        // …pero ya no confirmar asistencia.
        $this->assertSame(ErrorCode::InvalidTransition, $completed->checkIn(CheckInStep::Attendance, $this->at(200), $this->rules)->error()->errorCode);
    }

    #[Test]
    public function reprogramar_pide_volver_a_confirmar_la_asistencia(): void
    {
        $booking = $this->booking(['attendanceConfirmedAt' => B::now(), 'rescheduleUntil' => B::daysFromNow(90)]);

        $moved = $booking->reschedule(new RescheduleInput(
            newStartsAt: B::daysFromNow(20),
            durationMinutes: 180,
            now: B::now(),
        ), $this->rules)->unwrap();

        $this->assertNull($moved->props->attendanceConfirmedAt);
    }
}
