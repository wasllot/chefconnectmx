<?php

declare(strict_types=1);

namespace Tests\Feature\Bookings;

use App\Domain\Booking\BookingStatus;
use App\Domain\Shared\MexicoTime;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use PHPUnit\Framework\Attributes\DataProvider;

/** Trabajos programados de reservas como comandos de Artisan y su registro en el planificador (`routes/console.php`). */
final class ScheduledBookingCommandsTest extends BookingApiTestCase
{
    public function test_bookings_expire_overdue_vence_las_solicitudes_sin_respuesta_y_es_idempotente(): void
    {
        $created = $this->submit();
        $this->clock->advanceHours(25);

        $this->artisan('bookings:expire-overdue')->expectsOutputToContain('Reservas vencidas: 1')->assertSuccessful();
        $this->artisan('bookings:expire-overdue')->expectsOutputToContain('Reservas vencidas: 0')->assertSuccessful();

        $this->assertSame(BookingStatus::Expired, $this->booking($created->bookingId)->status());
    }

    public function test_bookings_complete_finished_concluye_los_servicios_terminados(): void
    {
        $created = $this->submitAcceptAndPay();
        $this->clock->set(MexicoTime::addHours($this->booking($created->bookingId)->props->endsAt, 1));

        $this->artisan('bookings:complete-finished')->expectsOutputToContain('Reservas concluidas: 1')->assertSuccessful();
        $this->artisan('bookings:complete-finished')->expectsOutputToContain('Reservas concluidas: 0')->assertSuccessful();

        $this->assertSame(BookingStatus::Completed, $this->booking($created->bookingId)->status());
    }

    public function test_bookings_send_reminders_avisa_una_sola_vez(): void
    {
        $created = $this->submitAcceptAndPay();
        $this->clock->set(MexicoTime::addHours($this->booking($created->bookingId)->props->startsAt, -20));

        $this->artisan('bookings:send-reminders')->expectsOutputToContain('Recordatorios enviados: 1')->assertSuccessful();
        $this->artisan('bookings:send-reminders')->expectsOutputToContain('Recordatorios enviados: 0')->assertSuccessful();

        $this->assertContains('reminder', $this->fakes->notifier->types());
    }

    /** @return array<string, array{string}> */
    public static function commands(): array
    {
        return [
            'vencimientos' => ['bookings:expire-overdue'],
            'servicios concluidos' => ['bookings:complete-finished'],
            'recordatorios' => ['bookings:send-reminders'],
        ];
    }

    #[DataProvider('commands')]
    public function test_el_planificador_lo_corre_cada_5_minutos_sin_encimarse(string $command): void
    {
        $events = array_values(array_filter(
            $this->app->make(Schedule::class)->events(),
            static fn (Event $event): bool => str_contains((string) $event->command, $command),
        ));

        $this->assertCount(1, $events, "{$command} debe estar en routes/console.php una sola vez");
        $this->assertSame('*/5 * * * *', $events[0]->expression);
        $this->assertTrue($events[0]->withoutOverlapping);
    }
}
