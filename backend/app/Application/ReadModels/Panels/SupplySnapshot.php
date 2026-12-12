<?php

declare(strict_types=1);

namespace App\Application\ReadModels\Panels;

/** Oferta actual: aliados aprobados, cuántos de ellos están publicados y solicitudes por revisar. */
final readonly class SupplySnapshot
{
    public function __construct(
        public int $approvedAllies,
        public int $publishedAllies,
        public int $pendingApplications,
    ) {}
}
