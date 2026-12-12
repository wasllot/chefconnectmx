<?php

declare(strict_types=1);

namespace Tests\Feature\Panels;

use App\Application\Ports\EmailMessage;
use App\Application\UseCases\Bookings\CheckInBooking;
use App\Application\UseCases\Bookings\CheckInBookingInput;
use App\Application\UseCases\Panels\Admin\AlertUnconfirmedAttendance;
use App\Domain\Booking\CheckInStep;
use App\Domain\Shared\MexicoTime;
use App\Infrastructure\Persistence\Support\Sql;
use DateTimeImmutable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;

/**
 * Correo al equipo por asistencia sin confirmar (A-04): una sola vez por reserva y fecha de inicio, por la bandeja de salida de
 * siempre (`Mailer`), cuando la reserva entra a la cola de trabajo. Reloj controlado.
 */
final class AttendanceAlertsTest extends PanelsApiTestCase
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

    /** @return array{alerted: int} */
    private function alert(): array
    {
        return $this->service(AlertUnconfirmedAttendance::class)->execute();
    }

    /** @return list<EmailMessage> */
    private function teamMail(): array
    {
        return $this->fakes->mailer->to((string) config('chefconnect.support_email'));
    }

    private function at(float $hoursFromStart): void
    {
        $this->clock->set(MexicoTime::addHours($this->startsAt, $hoursFromStart));
    }

    public function test_avisa_al_equipo_una_sola_vez_cuando_la_reserva_entra_a_la_cola(): void
    {
        $this->at(-13);
        $this->assertSame(['alerted' => 0], $this->alert());

        $this->at(-11.9);
        $this->assertSame(['alerted' => 1], $this->alert());
        $this->assertSame(['alerted' => 0], $this->alert(), 'la misma corrida repetida no vuelve a avisar');
        $this->at(-2);
        $this->assertSame(['alerted' => 0], $this->alert(), 'ni más tarde');

        [$mail] = $this->teamMail();
        $this->assertCount(1, $this->teamMail());
        $this->assertSame("Asistencia sin confirmar: {$this->booking['folio']}", $mail->subject);
        $this->assertStringContainsString('Mariana Ortega no ha confirmado su asistencia', $mail->text);
        $this->assertStringContainsString('mariana.ortega@example.test · +52 322 000 0000', $mail->text);
        $this->assertStringContainsString('Valeria Moreno', $mail->text);
        $this->assertStringContainsString("/es/admin/bookings/{$this->booking['folio']}", $mail->text);
        $this->assertSame(1, DB::table('attendance_alerts')->where('booking_id', $this->booking['bookingId'])->count());
    }

    public function test_no_avisa_si_el_aliado_ya_confirmo(): void
    {
        $this->at(-20); // después del recordatorio de 24 h que pide la confirmación
        $this->service(CheckInBooking::class)
            ->execute(new CheckInBookingInput($this->booking['bookingId'], $this->world->actors['ally'], CheckInStep::Attendance))
            ->unwrap();

        $this->at(-11);
        $this->assertSame(['alerted' => 0], $this->alert());
        $this->assertSame([], $this->teamMail());
    }

    public function test_al_reprogramar_vuelve_a_avisar_para_la_nueva_fecha(): void
    {
        $this->at(-11);
        $this->alert();

        // La reprogramación (por fuerza mayor) solo cambia `starts_at`/`ends_at` de la reserva.
        $newStartsAt = MexicoTime::addDays($this->startsAt, 2);
        DB::table('bookings')->where('id', $this->booking['bookingId'])->update([
            'starts_at' => Sql::dateTime($newStartsAt),
            'ends_at' => Sql::dateTime(MexicoTime::addHours($newStartsAt, 3)),
        ]);
        $this->clock->set(MexicoTime::addHours($newStartsAt, -11));

        $this->assertSame(['alerted' => 1], $this->alert());
        $this->assertCount(2, $this->teamMail());
    }

    public function test_un_correo_caido_no_rompe_la_corrida_ni_se_repite(): void
    {
        $this->fakes->mailer->fail = true;
        $this->at(-11);

        $this->assertSame(['alerted' => 1], $this->alert());
        $this->assertTrue($this->logger->has('error', 'No se pudo enviar el aviso "asistencia sin confirmar"'));

        $this->fakes->mailer->fail = false;
        $this->assertSame(['alerted' => 0], $this->alert(), 'el aviso se apartó: se pierde ese correo, pero nunca se duplica');
        // La cola de trabajo lo sigue mostrando.
        $this->actingAsWorld('admin')->getJson(self::API.'/panel/admin/queue')
            ->assertOk()->assertJsonPath('data.counts.attendance_unconfirmed', 1);
    }

    public function test_el_comando_avisa_y_el_planificador_lo_corre_cada_5_minutos_sin_encimarse(): void
    {
        $this->at(-11);
        $this->artisan('bookings:alert-unconfirmed-attendance')->expectsOutputToContain('Avisos de asistencia sin confirmar: 1')->assertSuccessful();
        $this->artisan('bookings:alert-unconfirmed-attendance')->expectsOutputToContain('Avisos de asistencia sin confirmar: 0')->assertSuccessful();

        $events = array_values(array_filter(
            $this->app->make(Schedule::class)->events(),
            static fn (Event $event): bool => str_contains((string) $event->command, 'bookings:alert-unconfirmed-attendance'),
        ));
        $this->assertCount(1, $events);
        $this->assertSame('*/5 * * * *', $events[0]->expression);
        $this->assertTrue($events[0]->withoutOverlapping);
    }
}
