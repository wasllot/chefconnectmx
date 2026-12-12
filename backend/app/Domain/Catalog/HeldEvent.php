<?php

declare(strict_types=1);

namespace App\Domain\Catalog;

use DateTimeImmutable;

/** Evento que ya ocupa la agenda del aliado (aceptado o confirmado). */
final readonly class HeldEvent
{
    public function __construct(
        public DateTimeImmutable $startsAt,
        public DateTimeImmutable $endsAt,
    ) {}
}
