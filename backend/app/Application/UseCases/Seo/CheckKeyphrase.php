<?php

declare(strict_types=1);

namespace App\Application\UseCases\Seo;

use App\Application\Ports\Cms\SeoEntityDirectory;
use App\Application\Ports\Cms\SeoEntityRef;
use App\Application\Ports\Cms\SeoMetaRepository;
use App\Domain\Seo\Keyphrase;

/**
 * Comprobación 11 del análisis (§3.5.3): ¿otra página o entidad del mismo idioma ya usa esta frase clave? Se compara sin
 * mayúsculas, acentos ni puntuación. Las páginas archivadas no cuentan.
 */
final class CheckKeyphrase
{
    public function __construct(
        private readonly SeoMetaRepository $metas,
        private readonly SeoEntityDirectory $directory,
    ) {}

    /** @return list<SeoEntityRef> */
    public function execute(CheckKeyphraseInput $input): array
    {
        $normalized = Keyphrase::normalize($input->keyphrase);
        if ($normalized === '') {
            return [];
        }
        $users = [];
        foreach ($this->metas->keyphraseUsers($input->locale, $normalized, $input->excludeEntityType, $input->excludeEntityId) as $user) {
            $label = $this->directory->label($user['entityType'], $user['entityId'], $input->locale);
            if ($label !== null) {
                $users[] = new SeoEntityRef($user['entityType'], $user['entityId'], $label);
            }
        }

        return $users;
    }
}
