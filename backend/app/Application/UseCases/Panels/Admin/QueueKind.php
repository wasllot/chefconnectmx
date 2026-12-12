<?php

declare(strict_types=1);

namespace App\Application\UseCases\Panels\Admin;

use App\Domain\Rules\OperationsRules;

/** Tipos de pendiente de la cola de trabajo del administrador y su plazo de atención (SLA, en horas). */
enum QueueKind: string
{
    case AllyApplication = 'ally_application';
    case Claim = 'claim';
    case PaymentAnomaly = 'payment_anomaly';
    case Refund = 'refund';
    case Payout = 'payout';
    case AttendanceUnconfirmed = 'attendance_unconfirmed';

    /**
     * Horas para atender el pendiente desde que empieza a esperar. Son objetivos de operación del equipo (no reglas de negocio
     * que vea el cliente): una reclamación o un pago con anomalía en 24 h, un reembolso en 48 h, una solicitud de alta en 72 h y
     * una liquidación dentro de las 24 h siguientes a que procede.
     *
     * La asistencia sin confirmar no tiene un plazo fijo: entra a la cola `attendanceAlertHours` antes del evento y vence cuando
     * el evento empieza, así que su SLA es esa misma anticipación (configurable en `OperationsRules`).
     */
    public function slaHours(OperationsRules $operations): int
    {
        return match ($this) {
            self::AllyApplication => 72,
            self::Claim => 24,
            self::PaymentAnomaly => 24,
            self::Refund => 48,
            self::Payout => 24,
            self::AttendanceUnconfirmed => $operations->attendanceAlertHours,
        };
    }
}
