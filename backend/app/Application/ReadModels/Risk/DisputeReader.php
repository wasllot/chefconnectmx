<?php

declare(strict_types=1);

namespace App\Application\ReadModels\Risk;

use App\Application\ReadModels\Panels\Page;
use App\Application\ReadModels\Panels\PageRequest;
use DateTimeImmutable;

/** Lectura de contracargos para la administración (M-04). */
interface DisputeReader
{
    /**
     * Por plazo ascendente (lo más urgente primero); `q` busca en folio, aliado, comensal e ids de la pasarela.
     *
     * @return Page<DisputeRow>
     */
    public function page(DisputeFilters $filters, PageRequest $page, DateTimeImmutable $now): Page;

    public function summary(DateTimeImmutable $now): DisputeSummary;

    public function find(string $id): ?DisputeRow;

    /** Paquete de evidencia; `null` si el contracargo no existe. */
    public function evidence(string $id): ?DisputeEvidence;
}
