<?php

declare(strict_types=1);

namespace App\Domain\Ally;

/** Datos de la solicitud de alta que se validan antes de aceptarla (RF-16). */
final readonly class AllyApplicationDraft
{
    /**
     * @param  list<AllyDocumentType>  $documents  Documentos entregados.
     */
    public function __construct(
        public int|float $yearsOfExperience,
        public array $documents,
    ) {}
}
