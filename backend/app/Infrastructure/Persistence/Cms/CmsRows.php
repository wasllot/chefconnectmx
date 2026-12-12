<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Cms;

use App\Domain\Cms\BlockKind;
use App\Domain\Cms\CmsBlock;
use App\Domain\Cms\CmsTemplate;
use App\Domain\Cms\GlobalKey;
use App\Domain\Cms\Page;
use App\Domain\Cms\PageContent;
use App\Domain\Cms\PagePath;
use App\Domain\Cms\PageStatus;
use App\Domain\Cms\PageTemplate;
use App\Domain\Cms\PageVersion;
use App\Domain\Cms\SiteGlobal;
use App\Domain\Cms\VersionKind;
use App\Domain\Shared\Locale;
use App\Infrastructure\Persistence\Support\Sql;
use stdClass;

/** Conversión entre filas de las tablas del CMS y las entidades del dominio (en ambos sentidos). */
final class CmsRows
{
    public static function page(stdClass $row): Page
    {
        return new Page(
            id: (string) $row->id,
            translationGroupId: (string) $row->translation_group_id,
            locale: Locale::from((string) $row->locale),
            path: PagePath::trusted((string) $row->path),
            template: PageTemplate::from((string) $row->template),
            title: (string) $row->title,
            status: PageStatus::from((string) $row->status),
            publishedVersionId: self::text($row->published_version_id),
            draftVersionId: self::text($row->draft_version_id),
            scheduledVersionId: self::text($row->scheduled_version_id),
            publishAt: Sql::toDate($row->publish_at),
            unpublishAt: Sql::toDate($row->unpublish_at),
            parentId: self::text($row->parent_id),
            isSystem: (bool) $row->is_system,
            createdBy: self::text($row->created_by),
            updatedBy: self::text($row->updated_by),
            createdAt: Sql::requireDate($row->created_at),
            updatedAt: Sql::requireDate($row->updated_at),
            publishedAt: Sql::toDate($row->published_at),
            deletedAt: Sql::toDate($row->deleted_at),
        );
    }

    /** @return array<string, mixed> */
    public static function pageColumns(Page $page): array
    {
        return [
            'id' => $page->id,
            'translation_group_id' => $page->translationGroupId,
            'locale' => $page->locale->value,
            'path' => $page->path->value,
            // Archivar libera la ruta: el índice único es (locale, live_path) y NULL no choca.
            'live_path' => $page->isArchived() ? null : $page->path->value,
            'template' => $page->template->value,
            'title' => $page->title,
            'status' => $page->status->value,
            'published_version_id' => $page->publishedVersionId,
            'draft_version_id' => $page->draftVersionId,
            'scheduled_version_id' => $page->scheduledVersionId,
            'publish_at' => Sql::dateTimeOrNull($page->publishAt),
            'unpublish_at' => Sql::dateTimeOrNull($page->unpublishAt),
            'parent_id' => $page->parentId,
            'is_system' => $page->isSystem,
            'created_by' => $page->createdBy,
            'updated_by' => $page->updatedBy,
            'created_at' => Sql::dateTime($page->createdAt),
            'updated_at' => Sql::dateTime($page->updatedAt),
            'published_at' => Sql::dateTimeOrNull($page->publishedAt),
            'deleted_at' => Sql::dateTimeOrNull($page->deletedAt),
        ];
    }

    public static function version(stdClass $row): PageVersion
    {
        return new PageVersion(
            id: (string) $row->id,
            pageId: (string) $row->page_id,
            versionNo: (int) $row->version_no,
            kind: VersionKind::from((string) $row->kind),
            content: PageContent::fromArray(Sql::map($row->content) ?? []),
            contentSha1: (string) $row->content_sha1,
            wordCount: (int) $row->word_count,
            note: self::text($row->note),
            createdBy: self::text($row->created_by),
            createdAt: Sql::requireDate($row->created_at),
        );
    }

    /** @return array<string, mixed> */
    public static function versionColumns(PageVersion $version): array
    {
        return [
            'id' => $version->id,
            'page_id' => $version->pageId,
            'version_no' => $version->versionNo,
            'kind' => $version->kind->value,
            'content' => $version->content->toJson(),
            'content_schema' => $version->content->schema(),
            'content_sha1' => $version->contentSha1,
            'word_count' => $version->wordCount,
            'note' => $version->note,
            'created_by' => $version->createdBy,
            'created_at' => Sql::dateTime($version->createdAt),
        ];
    }

    public static function global(stdClass $row): SiteGlobal
    {
        return new SiteGlobal(
            key: GlobalKey::from((string) $row->global_key),
            locale: Locale::from((string) $row->locale),
            draft: Sql::map($row->draft) ?? [],
            published: $row->published === null ? null : (Sql::map($row->published) ?? []),
            publishedAt: Sql::toDate($row->published_at),
            updatedBy: self::text($row->updated_by),
            updatedAt: Sql::requireDate($row->updated_at),
        );
    }

    public static function block(stdClass $row): CmsBlock
    {
        $content = Sql::map($row->content) ?? [];

        return new CmsBlock(
            id: (string) $row->id,
            name: (string) $row->name,
            kind: BlockKind::from((string) $row->kind),
            content: array_values(array_filter($content, 'is_array')),
            thumbnailMediaId: self::text($row->thumbnail_media_id),
            createdBy: self::text($row->created_by),
            updatedBy: self::text($row->updated_by),
            createdAt: Sql::requireDate($row->created_at),
            updatedAt: Sql::requireDate($row->updated_at),
        );
    }

    /** @return array<string, mixed> */
    public static function blockColumns(CmsBlock $block): array
    {
        return [
            'id' => $block->id,
            'name' => $block->name,
            'kind' => $block->kind->value,
            'content' => Sql::json($block->content),
            'thumbnail_media_id' => $block->thumbnailMediaId,
            'created_by' => $block->createdBy,
            'updated_by' => $block->updatedBy,
            'created_at' => Sql::dateTime($block->createdAt),
            'updated_at' => Sql::dateTime($block->updatedAt),
        ];
    }

    public static function template(stdClass $row): CmsTemplate
    {
        return new CmsTemplate(
            id: (string) $row->id,
            name: (string) $row->name,
            description: (string) $row->description,
            locale: $row->locale === null ? null : Locale::from((string) $row->locale),
            content: PageContent::fromArray(Sql::map($row->content) ?? []),
            thumbnailMediaId: self::text($row->thumbnail_media_id),
            isBuiltin: (bool) $row->is_builtin,
            createdBy: self::text($row->created_by),
            createdAt: Sql::requireDate($row->created_at),
            updatedAt: Sql::requireDate($row->updated_at),
        );
    }

    /** @return array<string, mixed> */
    public static function templateColumns(CmsTemplate $template): array
    {
        return [
            'id' => $template->id,
            'name' => $template->name,
            'description' => $template->description,
            'locale' => $template->locale?->value,
            'content' => $template->content->toJson(),
            'thumbnail_media_id' => $template->thumbnailMediaId,
            'is_builtin' => $template->isBuiltin,
            'created_by' => $template->createdBy,
            'created_at' => Sql::dateTime($template->createdAt),
            'updated_at' => Sql::dateTime($template->updatedAt),
        ];
    }

    public static function text(mixed $value): ?string
    {
        return $value === null ? null : (string) $value;
    }
}
