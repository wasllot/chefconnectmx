<?php

declare(strict_types=1);

namespace App\Application\UseCases\Cms;

use App\Application\Ports\Clock;
use App\Application\Ports\Cms\CmsBlockRepository;
use App\Application\Ports\Cms\MediaRepository;
use App\Application\Ports\Cms\PageLinkRecord;
use App\Application\Ports\Cms\PageLinkRepository;
use App\Application\Ports\Cms\PageRepository;
use App\Domain\Cms\ContentLink;
use App\Domain\Cms\Page;
use App\Domain\Cms\PageContent;
use App\Domain\Cms\PagePath;
use App\Domain\Cms\UrlRules;
use App\Domain\Shared\Locale;

/**
 * Datos derivados del contenido, que se recalculan dentro de la misma transacción que el cambio:
 *
 *  - Usos de medios y de bloques reutilizables: lo que usan la versión de trabajo, la publicada y la programada (así no se puede
 *    borrar un medio que un borrador todavía usa).
 *  - Enlaces salientes de lo publicado (`page_links`): para páginas huérfanas y la auditoría.
 */
final class PageSideEffects
{
    public function __construct(
        private readonly PageRepository $pages,
        private readonly MediaRepository $media,
        private readonly CmsBlockRepository $blocks,
        private readonly PageLinkRepository $links,
        private readonly CmsSettings $settings,
        private readonly Clock $clock,
    ) {}

    public function usagesChanged(Page $page): void
    {
        $contents = [];
        if (! $page->isArchived()) {
            $latest = $this->pages->latestVersion($page->id);
            if ($latest !== null) {
                $contents[] = $latest->content;
            }
            foreach ([$page->publishedVersionId, $page->scheduledVersionId] as $versionId) {
                $version = $versionId === null ? null : $this->pages->versionById($versionId);
                if ($version !== null) {
                    $contents[] = $version->content;
                }
            }
        }

        $mediaIds = [];
        $blockIds = [];
        foreach ($contents as $content) {
            array_push($mediaIds, ...$content->mediaIds());
            array_push($blockIds, ...$content->blockIds());
        }
        $this->media->replaceUsages('page', $page->id, array_values(array_unique($mediaIds)));
        $this->blocks->replacePageUsages($page->id, array_values(array_unique($blockIds)));
    }

    /** Enlaces de lo publicado de la página (ninguno si no está publicada). */
    public function linksChanged(Page $page, ?PageContent $published): void
    {
        $links = $published === null || ! $page->isPublished() ? [] : $published->links();
        $this->links->replace('page', $page->id, $this->records($links, $page->locale), $this->clock->now());
    }

    /**
     * Enlaces de un global publicado (encabezado, pie…): también cuentan como enlaces entrantes de las páginas.
     *
     * @param  array<string, mixed>|null  $published
     */
    public function globalLinksChanged(string $globalId, Locale $locale, ?array $published): void
    {
        $links = $published === null ? [] : PageContent::fromArray(['puck' => ['root' => ['props' => $published]]])->links();
        $this->links->replace('global', $globalId, $this->records($links, $locale), $this->clock->now());
    }

    /**
     * @param  list<ContentLink>  $links
     * @return list<PageLinkRecord>
     */
    private function records(array $links, Locale $locale): array
    {
        $records = [];
        foreach ($links as $link) {
            $internal = UrlRules::internalPath($link->href, $this->settings->siteHosts);
            $toPath = null;
            $targetLocale = $locale->value;
            if ($internal !== null) {
                $path = PagePath::normalize($internal);
                $first = explode('/', ltrim($path, '/'), 2);
                if (Locale::tryFrom($first[0]) !== null) {
                    $targetLocale = $first[0];
                    $path = '/'.($first[1] ?? '');
                }
                $toPath = mb_substr($path === '/' ? '/' : rtrim($path, '/'), 0, 190);
            }
            $records[] = new PageLinkRecord(
                toPath: $toPath,
                toUrl: mb_substr($link->href, 0, 500),
                anchorText: mb_substr($link->anchorText, 0, 200),
                rel: mb_substr($link->rel, 0, 60),
                isInternal: $toPath !== null,
                locale: $targetLocale,
            );
        }

        return $records;
    }
}
