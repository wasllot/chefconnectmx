<?php

declare(strict_types=1);

namespace Tests\Integration\Bookings;

use App\Application\Ports\ReminderLog;
use App\Application\UseCases\Bookings\CancelBooking;
use App\Application\UseCases\Bookings\CancelBookingInput;
use App\Application\UseCases\Bookings\RescheduleBooking;
use App\Application\UseCases\Bookings\RescheduleBookingInput;
use App\Application\UseCases\Bookings\SendEventReminders;
use App\Domain\Booking\CancellationReason;
use App\Domain\Booking\CancelledBy;
use App\Domain\Rules\BusinessRules;
use App\Domain\Shared\MexicoTime;
use Illuminate\Support\Facades\DB;

/** A-04: recordatorios por tramo (7 días, 48, 24 y 3 horas), una sola vez por tramo y fecha de inicio, con reloj controlado. */
final class EventRemindersTest extends BookingTestCase
{
    /** @return array{sent: int} */
    private function remind(): array
    {
        return $this->make(SendEventReminders::class)->execute();
    }

    /** @return list<int> */
    private function tranchesSent(): array
    {
        return array_map(static fn (array $r): int => $r['hours'], $this->fakes->notifier->reminders);
    }

    private function hoursBefore(string $bookingId, float $hours): void
    {
        $this->clock->set(MexicoTime::addHours($this->booking($bookingId)->props->startsAt, -$hours));
    }

    public function test_manda_cada_tramo_una_sola_vez_al_comensal_y_al_aliado(): void
    {
        $id = $this->submitAcceptAndPay()->bookingId; // el evento es en 30 días

        $this->assertSame(['sent' => 0], $this->remind());

        foreach ([[167.9, 168], [47, 48], [23.5, 24], [2.5, 3]] as [$hours, $tranche]) {
            $this->hoursBefore($id, $hours);
            $this->assertSame(['sent' => 1], $this->remind(), "tramo {$tranche}");
            $this->assertSame(['sent' => 0], $this->remind(), "tramo {$tranche} repetido");
            $this->clock->advanceHours(0.25);
            $this->assertSame(['sent' => 0], $this->remind(), "tramo {$tranche} más tarde");
        }

        $this->assertSame([168, 48, 24, 3], $this->tranchesSent());
        $this->assertSame([24], array_values(array_unique(array_column($this->fakes->notifier->reminders, 'attendance'))));
        $this->assertSame(4, DB::table('booking_reminders')->where('booking_id', $id)->count());
        $this->assertNotNull($this->booking($id)->props->reminderSentAt);

        // Ya empezó: nada más.
        $this->hoursBefore($id, -0.5);
        $this->assertSame(['sent' => 0], $this->remind());
    }

    public function test_si_se_paga_tarde_no_manda_los_tramos_que_ya_pasaron(): void
    {
        $id = $this->submitAcceptAndPay()->bookingId;

        $this->hoursBefore($id, 30);
        $this->assertSame(['sent' => 1], $this->remind());
        $this->assertSame([48], $this->tranchesSent());
        $this->assertSame([48], $this->make(ReminderLog::class)->sentTranches($id, $this->booking($id)->props->startsAt));
    }

    public function test_dos_procesos_a_la_vez_no_duplican_el_tramo(): void
    {
        $id = $this->submitAcceptAndPay()->bookingId;
        $startsAt = $this->booking($id)->props->startsAt;
        $log = $this->make(ReminderLog::class);

        $this->assertTrue($log->claim($id, 24, $startsAt, $this->clock->now()));
        $this->assertFalse($log->claim($id, 24, $startsAt, $this->clock->now()));

        $this->hoursBefore($id, 20);
        $this->assertSame(['sent' => 0], $this->remind());
    }

    public function test_al_reprogramar_los_tramos_vuelven_a_correr_para_la_nueva_fecha(): void
    {
        $id = $this->submitAcceptAndPay()->bookingId;
        $this->hoursBefore($id, 20);
        $this->remind();
        $this->assertSame([24], $this->tranchesSent());

        // Fuerza mayor y reprogramación a 10 días después de la fecha original.
        $cancel = $this->make(CancelBooking::class)->execute(new CancelBookingInput(
            bookingId: $id,
            actor: $this->world->actors['admin'],
            reason: CancellationReason::ForceMajeure,
            onBehalfOf: CancelledBy::Diner,
        ));
        $this->assertSame('ok', self::code($cancel));
        $newStartsAt = $this->localAt(10, '19:00', $this->booking($id)->props->startsAt);
        $moved = $this->make(RescheduleBooking::class)->execute(new RescheduleBookingInput($id, $this->world->actors['diner'], $newStartsAt));
        $this->assertSame('ok', self::code($moved));

        $this->hoursBefore($id, 20);
        $this->assertSame(['sent' => 1], $this->remind());
        $this->assertSame([24, 24], $this->tranchesSent());
    }

    public function test_los_tramos_son_configurables(): void
    {
        $this->app->instance(BusinessRules::class, BusinessRules::create(operations: ['reminderHours' => [72, 6], 'attendanceReminderHours' => 6]));
        $id = $this->submitAcceptAndPay()->bookingId;

        $this->hoursBefore($id, 100);
        $this->assertSame(['sent' => 0], $this->remind());
        $this->hoursBefore($id, 70);
        $this->assertSame(['sent' => 1], $this->remind());
        $this->hoursBefore($id, 5);
        $this->assertSame(['sent' => 1], $this->remind());

        $this->assertSame([72, 6], $this->tranchesSent());
        $this->assertSame(6, $this->fakes->notifier->reminders[1]['attendance']);
    }

    public function test_un_correo_caido_no_impide_marcar_el_tramo_ni_los_demas_recordatorios(): void
    {
        $first = $this->submitAcceptAndPay()->bookingId;
        $this->submitAcceptAndPay(['startsAt' => $this->localAt(30, '13:00'), 'dinerId' => $this->world->otherDinerId]);
        $this->fakes->notifier->fail = true;

        $this->hoursBefore($first, 30);
        $this->assertSame(['sent' => 2], $this->remind());
        $this->assertTrue($this->logger->has('error', 'reminder'));
        $this->assertSame(['sent' => 0], $this->remind());
    }
}
