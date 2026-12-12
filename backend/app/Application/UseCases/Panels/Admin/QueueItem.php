<?php

declare(strict_types=1);

namespace App\Application\UseCases\Panels\Admin;

use App\Domain\Shared\Money;
use DateTimeImmutable;

/** Un pendiente de la cola de trabajo con su antigüedad. */
final readonly class QueueItem
{
    public function __construct(
        public QueueKind $kind,
        public string $id,
        public string $reference,
        public string $title,
        public ?string $detail,
        public ?Money $amount,
        public DateTimeImmutable $since,
        public float $ageHours,
        public int $slaHours,
        public bool $overdue,
        /** Inicio del evento (solo en `attendance_unconfirmed`; `null` en los demás tipos). */
        public ?DateTimeImmutable $startsAt = null,
    ) {}
}
