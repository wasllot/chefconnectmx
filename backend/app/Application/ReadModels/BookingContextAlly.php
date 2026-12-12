<?php

declare(strict_types=1);

namespace App\Application\ReadModels;

use App\Domain\Ally\AllyStatus;
use App\Domain\Catalog\AvailabilityProfile;

/** El aliado dentro de `BookingContext`: lo necesario para validar una solicitud de reserva. */
final readonly class BookingContextAlly
{
    /**
     * @param  bool  $published  Visible en el catálogo: aprobado por el equipo y publicado por el aliado.
     * @param  list<string>  $zoneIds  Zonas donde el aliado da servicio.
     */
    public function __construct(
        public string $id,
        public string $userId,
        public AllyStatus $status,
        public bool $published,
        public string $displayName,
        public array $zoneIds,
        public AvailabilityProfile $availability,
    ) {}
}
