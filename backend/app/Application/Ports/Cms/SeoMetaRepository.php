<?php

declare(strict_types=1);

namespace App\Application\Ports\Cms;

use App\Domain\Seo\SeoEntityType;
use App\Domain\Seo\SeoMeta;
use App\Domain\Shared\Locale;

/** Metadatos SEO por entidad e idioma. */
interface SeoMetaRepository
{
    public function find(SeoEntityType $type, string $entityId, Locale $locale): ?SeoMeta;

    /**
     * Todos los metadatos guardados de esos tipos (todas las entidades e idiomas), para el índice del sitemap.
     *
     * @param  list<SeoEntityType>  $types
     * @return list<SeoMeta>
     */
    public function allOfTypes(array $types): array;

    /** Inserta o reemplaza. */
    public function save(SeoMeta $meta): void;

    /**
     * Entidades de ese idioma con la misma frase clave normalizada (menos la excluida).
     *
     * @return list<array{entityType: SeoEntityType, entityId: string}>
     */
    public function keyphraseUsers(Locale $locale, string $normalizedKeyphrase, ?SeoEntityType $excludeType, ?string $excludeId): array;
}
