<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Application\Ports\Clock;
use DateTimeImmutable;

/** Reloj controlable: las pruebas deciden cuándo es "ahora". */
final class FixedClock implements Clock
{
    private DateTimeImmutable $current;

    public function __construct(?DateTimeImmutable $current = null)
    {
        $this->current = $current ?? Time::now();
    }

    public function now(): DateTimeImmutable
    {
        return $this->current;
    }

    public function set(DateTimeImmutable $date): void
    {
        $this->current = $date;
    }

    public function advanceHours(int|float $hours): void
    {
        $this->current = Time::hoursFromNow($hours, $this->current);
    }
}
