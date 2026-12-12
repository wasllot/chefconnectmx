<?php

declare(strict_types=1);

namespace App\Http\Presenters\Cms;

use App\Application\Ports\Cms\CmsPageRow;
use App\Application\Ports\Cms\PageTranslationRef;
use App\Application\Ports\Cms\PageVersionSummary;
use App\Application\Ports\Cms\Paginated;
use App\Application\Ports\Cms\SitemapEntry;
use App\Application\UseCases\Cms\Breadcrumb;
use App\Application\UseCases\Cms\PageResolution;
use App\Application\UseCases\Cms\PreviewLink;
use App\Application\UseCases\Cms\PublishOutcome;
use App\Application\UseCases\Cms\ResolvedPage;
use App\Domain\Cms\CmsBlock;
use App\Domain\Cms\CmsTemplate;
use App\Domain\Cms\GlobalKey;
use App\Domain\Cms\Page;
use App\Domain\Cms\PageVersion;
use App\Domain\Cms\SiteGlobal;
use App\Domain\Shared\Locale;
use App\Http\Presenters\Json;
use stdClass;

/** JSON del contenido: páginas, versiones, página resuelta, globales, bloques, plantillas e índice del sitemap. */
final class CmsPresenter
{
    /**
     * `{ items, total }` de un listado paginado.
     *
     * @template T
     *
     * @param  Paginated<T>  $page
     * @param  callable(T): mixed  $present
     * @return array{items: list<mixed>, total: int}
     */
    public static function paginated(Paginated $page, callable $present): array
    {
        return ['items' => array_map($present, $page->items), 'total' => $page->total];
    }

    /** @return array<string, mixed> */
    public static function page(Page $page): array
    {
        return [
            'id' => $page->id,
            'translationGroupId' => $page->translationGroupId,
            'locale' => $page->locale->value,
            'path' => $page->path->value,
            'publicPath' => $page->path->localized($page->locale),
            'template' => $page->template->value,
            'title' => $page->title,
            'status' => $page->status->value,
            'isSystem' => $page->isSystem,
            'parentId' => $page->parentId,
            'publishedVersionId' => $page->publishedVersionId,
            'draftVersionId' => $page->draftVersionId,
            'scheduledVersionId' => $page->scheduledVersionId,
            'publishAt' => Json::date($page->publishAt),
            'unpublishAt' => Json::date($page->unpublishAt),
            'publishedAt' => Json::date($page->publishedAt),
            'createdBy' => $page->createdBy,
            'updatedBy' => $page->updatedBy,
            'createdAt' => Json::date($page->createdAt),
            'updatedAt' => Json::date($page->updatedAt),
        ];
    }

    /** @return array<string, mixed> */
    public static function row(CmsPageRow $row): array
    {
        return self::page($row->page) + [
            'latestVersionNo' => $row->latestVersionNo,
            'hasUnpublishedChanges' => $row->hasUnpublishedChanges,
            'seo' => ['scoreSeo' => $row->scoreSeo, 'scoreReadability' => $row->scoreReadability],
            'translations' => array_map(self::translation(...), $row->translations),
        ];
    }

    /** @return array{pageId: string, locale: string, path: string, status: string, title: string} */
    public static function translation(PageTranslationRef $ref): array
    {
        return ['pageId' => $ref->pageId, 'locale' => $ref->locale->value, 'path' => $ref->path, 'status' => $ref->status->value, 'title' => $ref->title];
    }

    /** @return array<string, mixed> */
    public static function versionSummary(PageVersionSummary $version): array
    {
        return [
            'id' => $version->id,
            'versionNo' => $version->versionNo,
            'kind' => $version->kind->value,
            'contentSha1' => $version->contentSha1,
            'wordCount' => $version->wordCount,
            'note' => $version->note,
            'createdBy' => $version->createdBy,
            'createdAt' => Json::date($version->createdAt),
        ];
    }

    /** @return array<string, mixed> */
    public static function version(PageVersion $version): array
    {
        return [
            'id' => $version->id,
            'versionNo' => $version->versionNo,
            'kind' => $version->kind->value,
            'content' => $version->content->forJson(),
            'contentSchema' => $version->content->schema(),
            'contentSha1' => $version->contentSha1,
            'wordCount' => $version->wordCount,
            'note' => $version->note,
            'createdBy' => $version->createdBy,
            'createdAt' => Json::date($version->createdAt),
        ];
    }

    /** @return array<string, mixed> */
    public static function resolution(PageResolution $resolution): array
    {
        if ($resolution->page === null) {
            return ['redirect' => ['to' => $resolution->redirectTo, 'status' => $resolution->redirectStatus]];
        }

        return ['page' => self::resolvedPage($resolution->page)];
    }

    /** @return array<string, mixed> */
    public static function resolvedPage(ResolvedPage $resolved): array
    {
        $page = $resolved->page;
        $media = [];
        foreach ($resolved->media as $id => $asset) {
            $media[$id] = MediaPresenter::ref($asset);
        }

        return [
            'id' => $page->id,
            'locale' => $page->locale->value,
            'path' => $page->path->value,
            'template' => $page->template->value,
            'title' => $page->title,
            'status' => $page->status->value,
            'versionNo' => $resolved->version->versionNo,
            'content' => $resolved->version->content->forJson(),
            'seo' => SeoPresenter::resolved($resolved->seo),
            'alternates' => array_map(static fn (PageTranslationRef $t): array => ['locale' => $t->locale->value, 'path' => $t->path], $resolved->alternates),
            'breadcrumbs' => array_map(static fn (Breadcrumb $b): array => ['name' => $b->name, 'path' => $b->path], $resolved->breadcrumbs),
            'media' => $media === [] ? new stdClass : $media,
            'publishedAt' => Json::date($page->publishedAt),
            'updatedAt' => Json::date($page->updatedAt),
        ];
    }

    /** @return array<string, mixed> */
    public static function sitemapEntry(SitemapEntry $entry): array
    {
        return [
            'path' => $entry->path,
            'locale' => $entry->locale->value,
            'alternates' => array_map(static fn (PageTranslationRef $t): array => ['locale' => $t->locale->value, 'path' => $t->path], $entry->alternates),
            'updatedAt' => Json::date($entry->updatedAt),
        ];
    }

    /** @return array<string, mixed> */
    public static function global(SiteGlobal $global): array
    {
        return [
            'key' => $global->key->value,
            'locale' => $global->locale->value,
            'draft' => $global->draft === [] ? new stdClass : $global->draft,
            'published' => $global->published === null ? null : ($global->published === [] ? new stdClass : $global->published),
            'hasUnpublishedChanges' => $global->hasUnpublishedChanges(),
            'publishedAt' => Json::date($global->publishedAt),
            'updatedBy' => $global->updatedBy,
            'updatedAt' => Json::date($global->updatedAt),
        ];
    }

    /**
     * Global sin guardar todavía: borrador vacío, nunca publicado.
     *
     * @return array<string, mixed>
     */
    public static function emptyGlobal(GlobalKey $key, Locale $locale): array
    {
        return [
            'key' => $key->value,
            'locale' => $locale->value,
            'draft' => new stdClass,
            'published' => null,
            'hasUnpublishedChanges' => false,
            'publishedAt' => null,
            'updatedBy' => null,
            'updatedAt' => null,
        ];
    }

    /**
     * Globales publicados de un idioma: `{ header, footer, announcement, contact }` (null los nunca publicados).
     *
     * @param  array<string, SiteGlobal>  $globals
     * @return array<string, mixed>
     */
    public static function publishedGlobals(array $globals): array
    {
        $result = [];
        foreach (GlobalKey::cases() as $key) {
            $published = isset($globals[$key->value]) ? $globals[$key->value]->published : null;
            $result[$key->value] = $published === null ? null : ($published === [] ? new stdClass : $published);
        }

        return $result;
    }

    /** @return array<string, mixed> */
    public static function block(CmsBlock $block): array
    {
        return [
            'id' => $block->id,
            'name' => $block->name,
            'kind' => $block->kind->value,
            'content' => $block->content,
            'thumbnailMediaId' => $block->thumbnailMediaId,
            'createdBy' => $block->createdBy,
            'updatedBy' => $block->updatedBy,
            'createdAt' => Json::date($block->createdAt),
            'updatedAt' => Json::date($block->updatedAt),
        ];
    }

    /** @return array<string, mixed> */
    public static function template(CmsTemplate $template): array
    {
        return [
            'id' => $template->id,
            'name' => $template->name,
            'description' => $template->description,
            'locale' => $template->locale?->value,
            'content' => $template->content->forJson(),
            'thumbnailMediaId' => $template->thumbnailMediaId,
            'isBuiltin' => $template->isBuiltin,
            'createdBy' => $template->createdBy,
            'createdAt' => Json::date($template->createdAt),
            'updatedAt' => Json::date($template->updatedAt),
        ];
    }

    /** @return array<string, mixed> */
    public static function publishOutcome(PublishOutcome $outcome): array
    {
        return [
            'status' => $outcome->status->value,
            'versionNo' => $outcome->versionNo,
            'publishedAt' => Json::date($outcome->publishedAt),
            'publishAt' => Json::date($outcome->publishAt),
            'unpublishAt' => Json::date($outcome->unpublishAt),
        ];
    }

    /** @return array{url: string, token: string, path: string, expiresAt: ?string} */
    public static function previewLink(PreviewLink $link): array
    {
        return ['url' => $link->url, 'token' => $link->token, 'path' => $link->path, 'expiresAt' => Json::date($link->expiresAt)];
    }
}
