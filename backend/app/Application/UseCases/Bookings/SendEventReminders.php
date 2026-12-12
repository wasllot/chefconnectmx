<?php

declare(strict_types=1);

namespace App\Application\UseCases\Bookings;

use App\Application\Ports\BookingNotifier;
use App\Application\Ports\BookingRepository;
use App\Application\Ports\Clock;
use App\Application\Ports\ReminderLog;
use App\Application\ReadModels\BookingQueries;
use App\Application\UseCases\Support\BestEffort;
use App\Domain\Booking\ReminderSchedule;
use App\Domain\Rules\BusinessRules;
use App\Domain\Shared\MexicoTime;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Recordatorios por tramos antes del servicio (RF-18, A-04): por omisión 7 días, 48 h, 24 h y 3 h (`OperationsRules`), al
 * comensal y al aliado. Pensado para el planificador (`bookings:send-reminders`, cada 5 minutos).
 *
 * Para cada reserva confirmada que empieza dentro del tramo más largo, el tramo vigente es el menor que ya alcanzó
 * (`ReminderSchedule::currentTranche`); los más largos que ya pasaron no se mandan atrasados. Idempotente por reserva, tramo y
 * fecha de inicio (`ReminderLog::claim`, con llave primaria): se aparta primero y luego se envía, así que si el correo falla se
 * pierde ese aviso, pero nunca se duplica. Reprogramar cambia la fecha de inicio y los tramos vuelven a correr.
 */
final readonly class SendEventReminders
{
    private const PAGE_SIZE = 200;

    /** Tope de reservas revisadas por corrida (evita una corrida eterna si algo sale mal). */
    private const MAX_BOOKINGS = 5_000;

    public function __construct(
        private BookingRepository $bookings,
        private BookingQueries $queries,
        private ReminderLog $log,
        private Clock $clock,
        private LoggerInterface $logger,
        private BookingNotifier $notifier,
        private BusinessRules $rules,
    ) {}

    /** @return array{sent: int} */
    public function execute(): array
    {
        $now = $this->clock->now();
        $tranches = $this->rules->operations->reminderHours;
        $attendance = $this->rules->operations->attendanceReminderHours;
        $horizon = MexicoTime::addHours($now, ReminderSchedule::longest($tranches));
        $sent = 0;

        for ($offset = 0; $offset < self::MAX_BOOKINGS; $offset += self::PAGE_SIZE) {
            $page = $this->bookings->findConfirmedStartingBetween($now, $horizon, self::PAGE_SIZE, $offset);
            foreach ($page as $booking) {
                $startsAt = $booking->props->startsAt;
                $tranche = ReminderSchedule::currentTranche($tranches, $startsAt, $now);
                if ($tranche === null) {
                    continue;
                }
                try {
                    if (! $this->log->claim($booking->id(), $tranche, $startsAt, $now)) {
                        continue;
                    }
                    $sent++;
                    BestEffort::run($this->logger, 'reminder', function () use ($booking, $tranche, $attendance): void {
                        $view = $this->queries->getViewById($booking->id());
                        if ($view !== null) {
                            $this->notifier->reminder($view, $tranche, $attendance);
                        }
                    });
                } catch (Throwable $error) {
                    $this->logger->error('Fallo al enviar un recordatorio', [
                        'bookingId' => $booking->id(),
                        'hoursBefore' => $tranche,
                        'error' => $error->getMessage(),
                    ]);
                }
            }
            if (count($page) < self::PAGE_SIZE) {
                break;
            }
        }

        return ['sent' => $sent];
    }
}
