<?php

declare(strict_types=1);

namespace App\Application\Ports\Cms;

use App\Domain\Cms\CmsBlock;
use App\Domain\Cms\CmsTemplate;
use App\Domain\Cms\GlobalKey;
use App\Domain\Cms\Page;
use App\Domain\Cms\PageVersion;
use App\Domain\Cms\SiteGlobal;
use App\Domain\Cms\VersionKind;
use App\Domain\Shared\Locale;

/** Lado de lectura del contenido (panel y API pública). */
interface CmsQueries
{
    /** @return Paginated<CmsPageRow> */
    public function listPages(PageListFilter $filter): Paginated;

    public function pageRow(string $id): ?CmsPageRow;

    public function findPage(string $id): ?Page;

    /** Página publicada en esa ruta (normalizada, sin prefijo de idioma) e idioma. */
    public function findPublished(Locale $locale, string $path): ?Page;

    /**
     * Páginas no archivadas del grupo de traducción (incluida la propia).
     *
     * @return list<PageTranslationRef>
     */
    public function translations(string $translationGroupId): array;

    /** @return list<PageVersionSummary> */
    public function versions(string $pageId, ?VersionKind $kind, int $limit): array;

    public function version(string $pageId, int $versionNo): ?PageVersion;

    public function versionById(string $versionId): ?PageVersion;

    public function latestVersion(string $pageId): ?PageVersion;

    /**
     * Páginas publicadas e indexables (sin `noindex` ni `sitemapInclude = false`), para el sitemap.
     *
     * @return list<SitemapEntry>
     */
    public function sitemap(?Locale $locale): array;

    /**
     * Todas las páginas publicadas.
     *
     * @return list<Page>
     */
    public function publishedPages(): array;

    /**
     * Páginas publicadas de ese idioma cuyo título o ruta contiene `$q`.
     *
     * @return list<Page>
     */
    public function searchPublished(string $q, Locale $locale, int $limit): array;

    public function global(GlobalKey $key, Locale $locale): ?SiteGlobal;

    /** @return array<string, SiteGlobal> clave (`header`…) → global */
    public function globals(Locale $locale): array;

    /** @return list<CmsBlock> */
    public function blocks(): array;

    public function block(string $id): ?CmsBlock;

    /** @return list<CmsTemplate> las del idioma y las de ambos idiomas (`locale = null`); sin idioma, todas */
    public function templates(?Locale $locale): array;

    public function template(string $id): ?CmsTemplate;

    /**
     * Enlaces internos entrantes por destino (`"es:/nosotros"` → número), de páginas y globales publicados.
     *
     * @return array<string, int>
     */
    public function inboundLinkCounts(): array;
}
