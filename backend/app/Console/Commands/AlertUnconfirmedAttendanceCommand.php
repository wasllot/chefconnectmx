<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Application\UseCases\Panels\Admin\AlertUnconfirmedAttendance;
use Illuminate\Console\Command;

/**
 * `php artisan bookings:alert-unconfirmed-attendance` — avisa al equipo, una sola vez por reserva y fecha, de cada aliado que no ha
 * confirmado su asistencia a `attendanceAlertHours` (12 h por omisión) del evento. Lo corre el planificador cada 5 minutos
 * (`routes/console.php`); es idempotente. La cola de trabajo muestra el pendiente con o sin este correo.
 */
final class AlertUnconfirmedAttendanceCommand extends Command
{
    protected $signature = 'bookings:alert-unconfirmed-attendance';

    protected $description = 'Avisa al equipo de las reservas próximas cuyo aliado no ha confirmado su asistencia';

    public function handle(AlertUnconfirmedAttendance $alerts): int
    {
        $result = $alerts->execute();
        $this->components->info("Avisos de asistencia sin confirmar: {$result['alerted']}");

        return self::SUCCESS;
    }
}
