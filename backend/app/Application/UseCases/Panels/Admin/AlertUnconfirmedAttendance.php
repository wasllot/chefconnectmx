<?php

declare(strict_types=1);

namespace App\Application\UseCases\Panels\Admin;

use App\Application\Ports\Clock;
use App\Application\ReadModels\Panels\AdminPanelReader;
use App\Application\UseCases\Support\BestEffort;
use App\Domain\Rules\BusinessRules;
use App\Domain\Shared\MexicoTime;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Correo al equipo, una sola vez por reserva y fecha de inicio, cuando una asistencia sin confirmar entra a la cola de trabajo (las
 * mismas reservas que `GetWorkQueue` muestra como `attendance_unconfirmed`). Pensado para el planificador
 * (`bookings:alert-unconfirmed-attendance`, cada 5 minutos).
 *
 * Idempotente con `AttendanceAlertLog::claim` (llave primaria): se aparta primero y luego se envía, así que si el correo falla se
 * pierde ese aviso (la cola sigue mostrando el pendiente), pero nunca se duplica. Reprogramar cambia la fecha de inicio y el aviso
 * vuelve a correr.
 */
final readonly class AlertUnconfirmedAttendance
{
    public function __construct(
        private AdminPanelReader $panel,
        private AttendanceAlertLog $log,
        private OperationsNotifier $notifier,
        private Clock $clock,
        private BusinessRules $rules,
        private LoggerInterface $logger,
    ) {}

    /** @return array{alerted: int} */
    public function execute(): array
    {
        $now = $this->clock->now();
        $hours = $this->rules->operations->attendanceAlertHours;
        $alerted = 0;

        foreach ($this->panel->unconfirmedAttendance(MexicoTime::addHours($now, $hours), $now) as $booking) {
            try {
                if (! $this->log->claim($booking->bookingId, $booking->startsAt, $now)) {
                    continue;
                }
            } catch (Throwable $error) {
                $this->logger->error('No se pudo registrar el aviso de asistencia sin confirmar', [
                    'bookingId' => $booking->bookingId,
                    'error' => $error->getMessage(),
                ]);

                continue;
            }
            $alerted++;
            BestEffort::run($this->logger, 'asistencia sin confirmar', fn () => $this->notifier->attendanceUnconfirmed($booking, $hours));
        }

        return ['alerted' => $alerted];
    }
}
