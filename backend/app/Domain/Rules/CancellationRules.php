<?php

declare(strict_types=1);

namespace App\Domain\Rules;

/** Cifras de la política de cancelación (RF-11, T&C v2). */
final readonly class CancellationRules
{
    public function __construct(
        /** Cancelación del comensal con más de N días: reembolso total. */
        public int $fullRefundMoreThanDays = 20,
        /** Con más de N días (y menos del umbral anterior): reembolso parcial. */
        public int $partialRefundMoreThanDays = 7,
        public int $partialRefundBps = 5000,
        /** Reprogramación sin costo por fuerza mayor. */
        public int $rescheduleWindowMonths = 6,
    ) {}
}
