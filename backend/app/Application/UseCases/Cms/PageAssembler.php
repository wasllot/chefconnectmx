<?php

declare(strict_types=1);

namespace App\Application\UseCases\Cms;

use App\Application\Ports\Cms\CmsQueries;
use App\Application\Ports\Cms\MediaRepository;
use App\Application\Ports\Cms\PageTranslationRef;
use App\Application\Ports\Cms\SeoMetaRepository;
use App\Application\UseCases\Seo\SeoResolver;
use App\Domain\Cms\Page;
use App\Domain\Cms\PageStatus;
use App\Domain\Cms\PageVersion;
use App\Domain\Seo\SeoEntityType;
use App\Domain\Shared\Locale;

/** Arma la respuesta de una página pública o de su vista previa (SEO, alternativas, migas de pan y medios). */
final class PageAssembler
{
    private const MAX_ANCESTORS = 10;

    public function __construct(
        private readonly CmsQueries $queries,
        private readonly SeoResolver $seo,
        private readonly MediaRepository $media,
        private readonly SeoMetaRepository $metas,
    ) {}

    public function assemble(Page $page, PageVersion $version): ResolvedPage
    {
        $translations = $this->queries->translations($page->translationGroupId);
        $alternates = array_values(array_filter(
            $translations,
            static fn (PageTranslationRef $t): bool => $t->pageId === $page->id || $t->status === PageStatus::Published,
        ));

        return new ResolvedPage(
            page: $page,
            version: $version,
            seo: $this->seo->forPage($page, $version->content, $translations),
            alternates: $alternates,
            breadcrumbs: $this->breadcrumbs($page),
            media: $this->media->findMany($version->content->mediaIds()),
        );
    }

    /**
     * Inicio › páginas madre publicadas › la página. El nombre es el `breadcrumbTitle` SEO o el título.
     *
     * @return list<Breadcrumb>
     */
    private function breadcrumbs(Page $page): array
    {
        $home = new Breadcrumb($page->locale === Locale::Es ? 'Inicio' : 'Home', '/');
        if ($page->path->isRoot()) {
            return [$home];
        }
        $chain = [$this->crumb($page)];
        $current = $page;
        for ($depth = 0; $current->parentId !== null && $depth < self::MAX_ANCESTORS; $depth++) {
            $parent = $this->queries->findPage($current->parentId);
            if ($parent === null || ! $parent->isPublished() || $parent->path->isRoot()) {
                break;
            }
            array_unshift($chain, $this->crumb($parent));
            $current = $parent;
        }

        return [$home, ...$chain];
    }

    private function crumb(Page $page): Breadcrumb
    {
        $meta = $this->metas->find(SeoEntityType::Page, $page->id, $page->locale);
        $name = $meta?->breadcrumbTitle;

        return new Breadcrumb($name === null || trim($name) === '' ? $page->title : $name, $page->path->value);
    }
}
