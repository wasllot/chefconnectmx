<?php

declare(strict_types=1);

namespace App\Application\UseCases\Studio;

use App\Domain\Ally\PublishIssue;

/** Lista de verificación para publicar el perfil del aliado (`StudioReadiness` de `ally-studio.ts`). */
final readonly class StudioReadiness
{
    /**
     * @param  list<PublishIssue>  $issues  Pendientes del perfil, en el orden de `PublishReadiness::evaluate`.
     * @param  list<string>  $invalidPackages  Ids de los paquetes activos mal armados (tiempos sin platillos, escalones con huecos…).
     */
    public function __construct(
        public array $issues,
        public array $invalidPackages,
        public bool $ready,
    ) {}

    /**
     * Los pendientes como cadenas (`'bio_too_short'`…), tal como viajan en el JSON y en los `details` de `publish_blocked`.
     *
     * @return list<string>
     */
    public function issueCodes(): array
    {
        return array_map(static fn (PublishIssue $issue): string => $issue->value, $this->issues);
    }
}
