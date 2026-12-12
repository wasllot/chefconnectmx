<?php

declare(strict_types=1);

namespace Tests\Integration\Bookings;

use App\Application\UseCases\Bookings\CheckInBooking;
use App\Application\UseCases\Bookings\CheckInBookingInput;
use App\Application\UseCases\Bookings\CheckInBookingOutput;
use App\Application\UseCases\Bookings\CompleteFinishedBookings;
use App\Domain\Booking\CheckInStep;
use App\Domain\Shared\MexicoTime;
use App\Domain\Shared\Result;
use Illuminate\Support\Facades\DB;

/** A-04: check-in del aliado sobre la base real (candado, orden, ventana, permisos y aviso «va en camino»). */
final class CheckInFlowTest extends BookingTestCase
{
    /** @return Result<CheckInBookingOutput> */
    private function checkIn(string $bookingId, CheckInStep $step, string $actor = 'ally'): Result
    {
        return $this->make(CheckInBooking::class)->execute(new CheckInBookingInput($bookingId, $this->world->actors[$actor], $step));
    }

    private function goTo(string $bookingId, int $minutesFromStart): void
    {
        $this->clock->set(MexicoTime::addMinutes($this->booking($bookingId)->props->startsAt, $minutesFromStart));
    }

    public function test_el_aliado_hace_su_check_in_en_orden_y_queda_la_hora_de_cada_paso(): void
    {
        $paid = $this->submitAcceptAndPay();
        $id = $paid->bookingId;

        $this->assertSame('ok', self::code($this->checkIn($id, CheckInStep::Attendance)));

        $this->goTo($id, -300);
        $this->assertSame('check_in_window_closed', self::code($this->checkIn($id, CheckInStep::OnTheWay)));

        $this->goTo($id, -45);
        $this->assertSame('check_in_out_of_order', self::code($this->checkIn($id, CheckInStep::Started)));
        $onTheWay = $this->checkIn($id, CheckInStep::OnTheWay)->unwrap();
        $this->assertSame(CheckInStep::OnTheWay, $onTheWay->step);
        $this->assertEquals($this->clock->now(), $onTheWay->at);

        $this->goTo($id, 2);
        $this->checkIn($id, CheckInStep::Started)->unwrap();
        $this->goTo($id, 175);
        $this->checkIn($id, CheckInStep::Finished)->unwrap();

        $row = DB::table('bookings')->where('id', $id)->first();
        $this->assertNotNull($row);
        $this->assertNotNull($row->attendance_confirmed_at);
        $startsAt = $this->booking($id)->props->startsAt;
        $this->assertSame(MexicoTime::addMinutes($startsAt, -45)->format('Y-m-d H:i:s.v'), $row->on_the_way_at);
        $this->assertSame(MexicoTime::addMinutes($startsAt, 2)->format('Y-m-d H:i:s.v'), $row->started_at);
        $this->assertSame(MexicoTime::addMinutes($startsAt, 175)->format('Y-m-d H:i:s.v'), $row->finished_at);
    }

    public function test_va_en_camino_avisa_al_comensal_una_sola_vez(): void
    {
        $id = $this->submitAcceptAndPay()->bookingId;
        $this->goTo($id, -30);

        $first = $this->checkIn($id, CheckInStep::OnTheWay)->unwrap();
        $this->clock->advanceHours(0.1);
        $again = $this->checkIn($id, CheckInStep::OnTheWay)->unwrap();

        $this->assertEquals($first->at, $again->at, 'un segundo toque conserva la hora original');
        $this->assertCount(1, array_filter($this->fakes->notifier->types(), static fn (string $t): bool => $t === 'allyOnTheWay'));
    }

    public function test_un_correo_caido_no_revierte_el_check_in(): void
    {
        $id = $this->submitAcceptAndPay()->bookingId;
        $this->goTo($id, -30);
        $this->fakes->notifier->fail = true;

        $this->assertSame('ok', self::code($this->checkIn($id, CheckInStep::OnTheWay)));
        $this->assertNotNull($this->booking($id)->props->onTheWayAt);
        $this->assertTrue($this->logger->has('error', 'allyOnTheWay'));
    }

    public function test_solo_el_aliado_de_la_reserva(): void
    {
        $id = $this->submitAcceptAndPay()->bookingId;
        $this->goTo($id, -30);

        foreach (['otherAlly', 'diner', 'admin'] as $actor) {
            $this->assertSame('forbidden', self::code($this->checkIn($id, CheckInStep::OnTheWay, $actor)), $actor);
        }
        $this->assertNull($this->booking($id)->props->onTheWayAt);
    }

    public function test_solo_reservas_pagadas(): void
    {
        $accepted = $this->submitAndAccept();
        $this->goTo($accepted->bookingId, -30);

        $this->assertSame('invalid_transition', self::code($this->checkIn($accepted->bookingId, CheckInStep::OnTheWay)));
    }

    public function test_despues_del_fin_el_planificador_la_concluye_y_aun_se_puede_marcar_termine(): void
    {
        $id = $this->submitAcceptAndPay()->bookingId;
        $this->goTo($id, -30);
        $this->checkIn($id, CheckInStep::OnTheWay)->unwrap();
        $this->goTo($id, 0);
        $this->checkIn($id, CheckInStep::Started)->unwrap();

        $this->goTo($id, 200); // el paquete dura 180 minutos
        $this->assertSame(['completed' => 1], $this->make(CompleteFinishedBookings::class)->execute());

        $this->assertSame('ok', self::code($this->checkIn($id, CheckInStep::Finished)));
        $this->assertNotNull($this->booking($id)->props->finishedAt);
    }
}
