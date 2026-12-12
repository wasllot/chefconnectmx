<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Domain\Ally\AllyType;

/**
 * Solicitud de alta de un aliado. `curp` y `rfc` llegan en claro (ya validados): el repositorio de persistencia es el único
 * que los cifra al guardarlos.
 */
final readonly class NewAllyApplication
{
    /**
     * @param  list<string>  $languages
     * @param  list<NewAllyDocument>  $documents
     */
    public function __construct(
        public string $allyId,
        public string $userId,
        public AllyType $type,
        public string $slug,
        public string $displayName,
        public int $experienceYears,
        public array $languages,
        public ?string $transport,
        public ?string $certifications,
        public string $curp,
        public string $rfc,
        public array $documents,
    ) {}
}
