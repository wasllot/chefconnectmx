<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Cms;

use App\Application\Ports\Cms\PageRepository;
use App\Domain\Cms\Page;
use App\Domain\Cms\PagePath;
use App\Domain\Cms\PageStatus;
use App\Domain\Cms\PageVersion;
use App\Domain\Cms\VersionKind;
use App\Domain\Shared\Locale;
use App\Infrastructure\Persistence\Support\Sql;
use DateTimeImmutable;
use Illuminate\Database\ConnectionInterface;

/** Páginas y versiones en MySQL (`pages`, `page_versions`). */
final class MySqlPageRepository implements PageRepository
{
    public function __construct(private readonly ConnectionInterface $db) {}

    public function find(string $id): ?Page
    {
        $row = $this->db->table('pages')->where('id', $id)->first();

        return $row === null ? null : CmsRows::page($row);
    }

    public function lock(string $id): ?Page
    {
        $row = $this->db->table('pages')->where('id', $id)->lockForUpdate()->first();

        return $row === null ? null : CmsRows::page($row);
    }

    public function findByPath(Locale $locale, PagePath $path): ?Page
    {
        $row = $this->db->table('pages')->where('locale', $locale->value)->where('live_path', $path->value)->first();

        return $row === null ? null : CmsRows::page($row);
    }

    public function insert(Page $page): void
    {
        $this->db->table('pages')->insert(CmsRows::pageColumns($page));
    }

    public function update(Page $page): void
    {
        $columns = CmsRows::pageColumns($page);
        unset($columns['id'], $columns['created_at'], $columns['created_by'], $columns['translation_group_id'], $columns['locale']);
        $this->db->table('pages')->where('id', $page->id)->update($columns);
    }

    public function inGroup(string $translationGroupId): array
    {
        $pages = [];
        foreach ($this->db->table('pages')->where('translation_group_id', $translationGroupId)
            ->where('status', '<>', PageStatus::Archived->value)->orderBy('locale')->get() as $row) {
            $pages[] = CmsRows::page($row);
        }

        return $pages;
    }

    public function latestVersion(string $pageId): ?PageVersion
    {
        $row = $this->db->table('page_versions')->where('page_id', $pageId)->orderByDesc('version_no')->first();

        return $row === null ? null : CmsRows::version($row);
    }

    public function version(string $pageId, int $versionNo): ?PageVersion
    {
        $row = $this->db->table('page_versions')->where('page_id', $pageId)->where('version_no', $versionNo)->first();

        return $row === null ? null : CmsRows::version($row);
    }

    public function versionById(string $versionId): ?PageVersion
    {
        $row = $this->db->table('page_versions')->where('id', $versionId)->first();

        return $row === null ? null : CmsRows::version($row);
    }

    public function insertVersion(PageVersion $version): void
    {
        $this->db->table('page_versions')->insert(CmsRows::versionColumns($version));
    }

    public function setVersionKind(string $versionId, VersionKind $kind): void
    {
        $this->db->table('page_versions')->where('id', $versionId)->update(['kind' => $kind->value]);
    }

    public function pruneAutosaves(string $pageId, int $keep, array $protectedIds): int
    {
        $stale = $this->db->table('page_versions')
            ->where('page_id', $pageId)
            ->where('kind', VersionKind::Autosave->value)
            ->when($protectedIds !== [], static fn ($query) => $query->whereNotIn('id', $protectedIds))
            ->orderByDesc('version_no')
            ->offset($keep)
            ->limit(1000)
            ->pluck('id')
            ->all();

        return $stale === [] ? 0 : $this->db->table('page_versions')->whereIn('id', $stale)->delete();
    }

    public function dueForPublish(DateTimeImmutable $now): array
    {
        return array_map('strval', $this->db->table('pages')
            ->whereIn('status', [PageStatus::Scheduled->value, PageStatus::Published->value])
            ->whereNotNull('scheduled_version_id')
            ->where('publish_at', '<=', Sql::dateTime($now))
            ->orderBy('publish_at')
            ->pluck('id')
            ->all());
    }

    public function dueForUnpublish(DateTimeImmutable $now): array
    {
        return array_map('strval', $this->db->table('pages')
            ->where('status', PageStatus::Published->value)
            ->whereNotNull('unpublish_at')
            ->where('unpublish_at', '<=', Sql::dateTime($now))
            ->orderBy('unpublish_at')
            ->pluck('id')
            ->all());
    }
}
