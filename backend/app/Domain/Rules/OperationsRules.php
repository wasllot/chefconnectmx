<?php

declare(strict_types=1);

namespace App\Domain\Rules;

use App\Domain\Shared\InvariantError;

/**
 * Operación del día del evento (F5, A-04): tramos de recordatorio, ventana del check-in del aliado y aviso al equipo si el
 * aliado no confirma su asistencia.
 *
 * Los tramos se normalizan de mayor a menor y sin repetir; deben ser horas positivas. La ventana del check-in va de
 * `checkInOpensMinutesBefore` antes del inicio hasta `checkInClosesMinutesAfter` después del fin del servicio.
 */
final readonly class OperationsRules
{
    /** @var list<int> */
    public array $reminderHours;

    /**
     * @param  list<int>  $reminderHours  Con cuántas horas de anticipación se recuerda el evento (comensal y aliado).
     */
    public function __construct(
        array $reminderHours = [168, 48, 24, 3],
        /** El recordatorio de este tramo le pide al aliado confirmar su asistencia. */
        public int $attendanceReminderHours = 24,
        /** Desde cuántos minutos antes del inicio se puede marcar «Voy en camino» / «Inicié». */
        public int $checkInOpensMinutesBefore = 240,
        /** Hasta cuántos minutos después del fin se puede marcar el check-in («Terminé»). */
        public int $checkInClosesMinutesAfter = 360,
        /**
         * Si a estas horas del inicio el aliado no ha confirmado su asistencia, la reserva entra a la cola de trabajo del equipo
         * («Asistencia sin confirmar») y se le avisa una vez. Debe ser menor o igual que `attendanceReminderHours`: el aviso no
         * puede llegar antes del recordatorio que pide la confirmación.
         */
        public int $attendanceAlertHours = 12,
    ) {
        if ($reminderHours === []) {
            throw new InvariantError('Debe haber al menos un tramo de recordatorio');
        }
        foreach ($reminderHours as $hours) {
            if ($hours < 1) {
                throw new InvariantError('Los tramos de recordatorio deben ser horas positivas', ['reminderHours' => $reminderHours]);
            }
        }
        if ($checkInOpensMinutesBefore < 0 || $checkInClosesMinutesAfter < 0) {
            throw new InvariantError('La ventana del check-in no puede ser negativa');
        }
        if ($attendanceAlertHours < 1 || $attendanceAlertHours > $attendanceReminderHours) {
            throw new InvariantError('El aviso de asistencia sin confirmar debe ir entre 1 hora y el recordatorio que la pide', [
                'attendanceAlertHours' => $attendanceAlertHours,
                'attendanceReminderHours' => $attendanceReminderHours,
            ]);
        }

        $unique = array_values(array_unique($reminderHours));
        rsort($unique);
        $this->reminderHours = $unique;
    }
}
