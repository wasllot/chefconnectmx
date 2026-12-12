<?php

declare(strict_types=1);

namespace App\Application\Ports\Cms;

use App\Domain\Seo\NotFound\NotFoundEntry;
use App\Domain\Seo\Redirects\RedirectRule;
use App\Domain\Seo\SeoEntityType;
use App\Domain\Seo\SeoMeta;
use App\Domain\Seo\SeoSettings;
use App\Domain\Seo\SeoTemplateSet;
use App\Domain\Shared\Locale;

/** Lado de lectura del módulo SEO (panel). */
interface SeoQueries
{
    public function meta(SeoEntityType $type, string $entityId, Locale $locale): ?SeoMeta;

    /** @return list<SeoTemplateSet> todas (tipo × idioma), con las de fábrica donde falten */
    public function templates(): array;

    public function settings(): SeoSettings;

    public function redirect(string $id): ?RedirectRule;

    /** @return Paginated<RedirectRule> */
    public function redirects(RedirectListFilter $filter): Paginated;

    /** @return list<RedirectRule> todas, para exportar */
    public function allRedirects(): array;

    /** @return Paginated<NotFoundEntry> */
    public function notFound(NotFoundListFilter $filter): Paginated;
}
