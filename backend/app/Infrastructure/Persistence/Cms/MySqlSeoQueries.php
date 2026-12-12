<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Cms;

use App\Application\Ports\Cms\NotFoundListFilter;
use App\Application\Ports\Cms\Paginated;
use App\Application\Ports\Cms\RedirectListFilter;
use App\Application\Ports\Cms\SeoQueries;
use App\Domain\Seo\Redirects\RedirectRule;
use App\Domain\Seo\SeoEntityType;
use App\Domain\Seo\SeoMeta;
use App\Domain\Seo\SeoSettings;
use App\Domain\Shared\Locale;

/** Lado de lectura del módulo SEO para el panel (delegado en los repositorios de cada tabla). */
final class MySqlSeoQueries implements SeoQueries
{
    public function __construct(
        private readonly MySqlSeoMetaRepository $metas,
        private readonly MySqlSeoTemplateRepository $templates,
        private readonly MySqlSeoSettingsRepository $settings,
        private readonly MySqlRedirectRepository $redirects,
        private readonly MySqlNotFoundLog $notFound,
    ) {}

    public function meta(SeoEntityType $type, string $entityId, Locale $locale): ?SeoMeta
    {
        return $this->metas->find($type, $entityId, $locale);
    }

    public function templates(): array
    {
        return $this->templates->all();
    }

    public function settings(): SeoSettings
    {
        return $this->settings->load();
    }

    public function redirect(string $id): ?RedirectRule
    {
        return $this->redirects->find($id);
    }

    public function redirects(RedirectListFilter $filter): Paginated
    {
        return $this->redirects->list($filter);
    }

    public function allRedirects(): array
    {
        return $this->redirects->all();
    }

    public function notFound(NotFoundListFilter $filter): Paginated
    {
        return $this->notFound->list($filter);
    }
}
