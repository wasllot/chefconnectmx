<?php

declare(strict_types=1);

namespace App\Application\ReadModels;

use App\Domain\Ally\AllyStatus;
use App\Domain\Catalog\AvailabilityProfile;

/** Horario de trabajo de un aliado y si hoy se le puede reservar (aprobado y publicado). */
final readonly class AllyAvailabilityProfile
{
    public function __construct(
        public string $allyId,
        public AllyStatus $status,
        public bool $published,
        public AvailabilityProfile $availability,
    ) {}

    public function isBookable(): bool
    {
        return $this->status->isBookable() && $this->published;
    }
}
