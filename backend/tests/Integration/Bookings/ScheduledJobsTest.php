<?php

declare(strict_types=1);

namespace Tests\Integration\Bookings;

use App\Application\UseCases\Bookings\CompleteFinishedBookings;
use App\Application\UseCases\Bookings\ExpireOverdueBookings;
use App\Application\UseCases\Bookings\SendEventReminders;
use App\Domain\Booking\BookingStatus;
use App\Domain\Shared\MexicoTime;
use Tests\Support\Time;

/** Trabajos programados de reservas (porta `tests/integration/scheduled-jobs.test.ts`). */
final class ScheduledJobsTest extends BookingTestCase
{
    /** @return array{expired: int} */
    private function expire(): array
    {
        return $this->make(ExpireOverdueBookings::class)->execute();
    }

    /** @return array{completed: int} */
    private function complete(): array
    {
        return $this->make(CompleteFinishedBookings::class)->execute();
    }

    /** @return array{sent: int} */
    private function remind(): array
    {
        return $this->make(SendEventReminders::class)->execute();
    }

    /** @return list<string> */
    private function notificationsOf(string $type): array
    {
        return array_values(array_filter($this->fakes->notifier->types(), static fn (string $t): bool => $t === $type));
    }

    // ---- vencimiento de solicitudes --------------------------------------------------------------

    public function test_cierra_sin_cobro_la_solicitud_que_el_aliado_no_respondio_en_24_horas(): void
    {
        $created = $this->submit();

        $this->clock->advanceHours(23);
        $this->assertSame(['expired' => 0], $this->expire());

        $this->clock->advanceHours(2);
        $this->assertSame(['expired' => 1], $this->expire());

        $this->assertSame(BookingStatus::Expired, $this->booking($created->bookingId)->status());
        $this->assertContains('requestExpired', $this->fakes->notifier->types());
    }

    public function test_cierra_la_aceptacion_que_el_comensal_no_pago_a_tiempo_y_libera_la_fecha(): void
    {
        $created = $this->submitAndAccept();

        $this->clock->advanceHours(25);
        $this->assertSame(['expired' => 1], $this->expire());

        $this->assertSame(BookingStatus::Expired, $this->booking($created->bookingId)->status());
        // La fecha quedó libre: otra persona puede ahora pedir y obtener ese horario.
        $again = $this->submit(['dinerId' => $this->world->otherDinerId]);
        $this->assertNotSame($created->bookingId, $again->bookingId);
    }

    public function test_no_toca_reservas_pagadas_ni_solicitudes_que_aun_estan_en_plazo(): void
    {
        $paid = $this->submitAcceptAndPay();
        $this->clock->advanceHours(48);

        $this->assertSame(['expired' => 0], $this->expire());
        $this->assertSame(BookingStatus::Confirmed, $this->booking($paid->bookingId)->status());
    }

    public function test_es_seguro_ejecutarlo_dos_veces_seguidas(): void
    {
        $this->submit();
        $this->clock->advanceHours(30);

        $this->assertSame(['expired' => 1], $this->expire());
        $this->assertSame(['expired' => 0], $this->expire());
    }

    // ---- servicio concluido ----------------------------------------------------------------------

    public function test_concluye_la_reserva_cuando_el_servicio_termina_y_avisa_para_resenar_una_sola_vez(): void
    {
        $created = $this->submitAcceptAndPay();
        $endsAt = $this->booking($created->bookingId)->props->endsAt;

        $this->clock->set(MexicoTime::addMilliseconds($endsAt, -60_000));
        $this->assertSame(['completed' => 0], $this->complete());

        $this->clock->set(MexicoTime::addMilliseconds($endsAt, 60_000));
        $this->assertSame(['completed' => 1], $this->complete());
        $this->assertSame(['completed' => 0], $this->complete());

        $this->assertSame(BookingStatus::Completed, $this->booking($created->bookingId)->status());
        $this->assertCount(1, $this->notificationsOf('serviceCompleted'));
    }

    // ---- recordatorios ---------------------------------------------------------------------------

    public function test_avisa_24_horas_antes_del_servicio_y_solo_una_vez(): void
    {
        $created = $this->submitAcceptAndPay();
        $startsAt = $this->booking($created->bookingId)->props->startsAt;

        $this->assertSame(['sent' => 0], $this->remind()); // faltan 30 días

        $this->clock->set(MexicoTime::addHours($startsAt, -20));
        $this->assertSame(['sent' => 1], $this->remind());
        $this->assertSame(['sent' => 0], $this->remind());

        $this->assertCount(1, $this->notificationsOf('reminder'));
        $this->assertNotNull($this->booking($created->bookingId)->props->reminderSentAt);
    }

    public function test_no_avisa_de_reservas_que_no_estan_pagadas(): void
    {
        $created = $this->submitAndAccept();
        $startsAt = $this->booking($created->bookingId)->props->startsAt;

        $this->clock->set(MexicoTime::addHours($startsAt, -20));
        $this->assertSame(['sent' => 0], $this->remind());
    }

    public function test_las_pruebas_parten_de_un_reloj_fijo(): void
    {
        $this->assertSame('2027-01-10T18:00:00.000Z', Time::NOW);
        $this->assertSame('2027-01-10T18:00:00.000', Time::now()->format('Y-m-d\TH:i:s.v'));
    }
}
