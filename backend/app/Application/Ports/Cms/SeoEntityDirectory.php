<?php

declare(strict_types=1);

namespace App\Application\Ports\Cms;

use App\Domain\Seo\SeoEntityType;
use App\Domain\Shared\Locale;

/** Entidades del catálogo (y páginas) vistas desde el SEO: búsqueda por slug, etiqueta por id y búsqueda por texto. */
interface SeoEntityDirectory
{
    /**
     * Aliado publicado (por slug; `$allyType` acota la búsqueda), zona, ocasión o listado (`allies`). Las páginas no: se
     * resuelven con `GET /cms/pages/resolve`.
     */
    public function find(SeoEntityType $type, string $slug, Locale $locale, ?string $allyType = null): ?SeoEntity;

    /** Nombre legible de la entidad por su id (`seo_meta.entity_id`), o null si no existe (o la página está archivada). */
    public function label(SeoEntityType $type, string $id, Locale $locale): ?string;

    /**
     * Aliados publicados, zonas y ocasiones cuyo nombre contiene `$q` (sugerencias de enlaces internos).
     *
     * @return list<SeoEntity>
     */
    public function search(string $q, Locale $locale, int $limit): array;

    /**
     * Todas las entidades públicas con SEO propio, en orden estable: aliados aprobados y publicados, zonas, ocasiones y el
     * listado (`allies`). Es la base del índice del sitemap.
     *
     * @return list<IndexedSeoEntity>
     */
    public function all(): array;
}
