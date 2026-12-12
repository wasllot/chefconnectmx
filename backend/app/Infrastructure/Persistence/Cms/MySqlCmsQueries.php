<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Cms;

use App\Application\Ports\Cms\CmsPageRow;
use App\Application\Ports\Cms\CmsQueries;
use App\Application\Ports\Cms\PageListFilter;
use App\Application\Ports\Cms\PageTranslationRef;
use App\Application\Ports\Cms\PageVersionSummary;
use App\Application\Ports\Cms\Paginated;
use App\Application\Ports\Cms\SeoTemplateRepository;
use App\Application\Ports\Cms\SitemapEntry;
use App\Domain\Cms\CmsBlock;
use App\Domain\Cms\CmsTemplate;
use App\Domain\Cms\GlobalKey;
use App\Domain\Cms\Page;
use App\Domain\Cms\PageStatus;
use App\Domain\Cms\PageVersion;
use App\Domain\Cms\SiteGlobal;
use App\Domain\Cms\VersionKind;
use App\Domain\Seo\SeoEntityType;
use App\Domain\Seo\SeoTemplateSet;
use App\Domain\Shared\Locale;
use App\Infrastructure\Persistence\Support\Sql;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use stdClass;

/** Lado de lectura del CMS en MySQL: listados paginados del panel, páginas publicadas, sitemap, globales, bloques y plantillas. */
final class MySqlCmsQueries implements CmsQueries
{
    private const SORTS = [
        'updatedAt' => 'p.updated_at',
        'title' => 'p.title',
        'path' => 'p.path',
        'publishedAt' => 'p.published_at',
    ];

    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly MySqlPageRepository $pages,
        private readonly SeoTemplateRepository $seoTemplates,
    ) {}

    public function listPages(PageListFilter $filter): Paginated
    {
        $query = $this->db->table('pages as p');
        $filter->status === null
            ? $query->where('p.status', '<>', PageStatus::Archived->value)
            : $query->where('p.status', $filter->status->value);
        if ($filter->locale !== null) {
            $query->where('p.locale', $filter->locale->value);
        }
        if ($filter->template !== null) {
            $query->where('p.template', $filter->template->value);
        }
        if ($filter->q !== null && trim($filter->q) !== '') {
            $like = '%'.self::escapeLike(trim($filter->q)).'%';
            $query->where(static fn (Builder $q) => $q->where('p.title', 'like', $like)->orWhere('p.path', 'like', $like));
        }
        $total = (clone $query)->count();

        $descending = str_starts_with($filter->sort, '-');
        $column = self::SORTS[ltrim($filter->sort, '-')] ?? 'p.updated_at';
        $rows = $this->withRowColumns($query)
            ->orderBy($column, $descending ? 'desc' : 'asc')
            ->orderBy('p.id')
            ->offset(($filter->page - 1) * $filter->perPage)
            ->limit($filter->perPage)
            ->get()
            ->all();

        return new Paginated($this->rows($rows), $total);
    }

    public function pageRow(string $id): ?CmsPageRow
    {
        $row = $this->withRowColumns($this->db->table('pages as p')->where('p.id', $id))->first();

        return $row === null ? null : ($this->rows([$row])[0] ?? null);
    }

    public function findPage(string $id): ?Page
    {
        return $this->pages->find($id);
    }

    public function findPublished(Locale $locale, string $path): ?Page
    {
        $row = $this->db->table('pages')
            ->where('locale', $locale->value)
            ->where('live_path', $path)
            ->where('status', PageStatus::Published->value)
            ->first();

        return $row === null ? null : CmsRows::page($row);
    }

    public function translations(string $translationGroupId): array
    {
        return $this->translationsOf([$translationGroupId])[$translationGroupId] ?? [];
    }

    public function versions(string $pageId, ?VersionKind $kind, int $limit): array
    {
        $versions = [];
        foreach ($this->db->table('page_versions')
            ->select(['id', 'version_no', 'kind', 'content_sha1', 'word_count', 'note', 'created_by', 'created_at'])
            ->where('page_id', $pageId)
            ->when($kind !== null, static fn (Builder $q) => $q->where('kind', $kind?->value))
            ->orderByDesc('version_no')
            ->limit($limit)
            ->get() as $row) {
            $versions[] = new PageVersionSummary(
                id: (string) $row->id,
                versionNo: (int) $row->version_no,
                kind: VersionKind::from((string) $row->kind),
                contentSha1: (string) $row->content_sha1,
                wordCount: (int) $row->word_count,
                note: CmsRows::text($row->note),
                createdBy: CmsRows::text($row->created_by),
                createdAt: Sql::requireDate($row->created_at),
            );
        }

        return $versions;
    }

    public function version(string $pageId, int $versionNo): ?PageVersion
    {
        return $this->pages->version($pageId, $versionNo);
    }

    public function versionById(string $versionId): ?PageVersion
    {
        return $this->pages->versionById($versionId);
    }

    public function latestVersion(string $pageId): ?PageVersion
    {
        return $this->pages->latestVersion($pageId);
    }

    public function sitemap(?Locale $locale): array
    {
        $rows = $this->db->table('pages as p')
            ->leftJoin('seo_meta as m', static function (JoinClause $join): void {
                $join->on('m.entity_id', '=', 'p.id')->on('m.locale', '=', 'p.locale')->where('m.entity_type', '=', SeoEntityType::Page->value);
            })
            ->where('p.status', PageStatus::Published->value)
            ->when($locale !== null, static fn (Builder $q) => $q->where('p.locale', $locale?->value))
            ->orderBy('p.locale')
            ->orderBy('p.path')
            ->get(['p.*', 'm.robots_index as meta_index', 'm.sitemap_include as meta_sitemap'])
            ->all();

        $indexable = [];
        foreach ($rows as $row) {
            $index = $row->meta_index === null
                ? $this->templateFor(Locale::from((string) $row->locale))->robotsIndex
                : (bool) $row->meta_index && (bool) $row->meta_sitemap;
            if ($index) {
                $indexable[] = $row;
            }
        }
        $groups = $this->translationsOf(array_values(array_unique(array_map(static fn (stdClass $r): string => (string) $r->translation_group_id, $indexable))));

        $entries = [];
        foreach ($indexable as $row) {
            $page = CmsRows::page($row);
            $entries[] = new SitemapEntry(
                pageId: $page->id,
                locale: $page->locale,
                path: $page->path->value,
                updatedAt: $page->publishedAt ?? $page->updatedAt,
                alternates: array_values(array_filter(
                    $groups[$page->translationGroupId] ?? [],
                    static fn (PageTranslationRef $t): bool => $t->status === PageStatus::Published,
                )),
            );
        }

        return $entries;
    }

    public function publishedPages(): array
    {
        $pages = [];
        foreach ($this->db->table('pages')->where('status', PageStatus::Published->value)->orderBy('locale')->orderBy('path')->get() as $row) {
            $pages[] = CmsRows::page($row);
        }

        return $pages;
    }

    public function searchPublished(string $q, Locale $locale, int $limit): array
    {
        $like = '%'.self::escapeLike(trim($q)).'%';
        $pages = [];
        foreach ($this->db->table('pages')
            ->where('status', PageStatus::Published->value)
            ->where('locale', $locale->value)
            ->where(static fn (Builder $query) => $query->where('title', 'like', $like)->orWhere('path', 'like', $like))
            ->orderBy('title')
            ->limit($limit)
            ->get() as $row) {
            $pages[] = CmsRows::page($row);
        }

        return $pages;
    }

    public function global(GlobalKey $key, Locale $locale): ?SiteGlobal
    {
        $row = $this->db->table('site_globals')->where('global_key', $key->value)->where('locale', $locale->value)->first();

        return $row === null ? null : CmsRows::global($row);
    }

    public function globals(Locale $locale): array
    {
        $globals = [];
        foreach ($this->db->table('site_globals')->where('locale', $locale->value)->get() as $row) {
            $global = CmsRows::global($row);
            $globals[$global->key->value] = $global;
        }

        return $globals;
    }

    public function blocks(): array
    {
        return array_map(static fn (stdClass $row): CmsBlock => CmsRows::block($row), $this->db->table('cms_blocks')->orderBy('name')->get()->all());
    }

    public function block(string $id): ?CmsBlock
    {
        $row = $this->db->table('cms_blocks')->where('id', $id)->first();

        return $row === null ? null : CmsRows::block($row);
    }

    public function templates(?Locale $locale): array
    {
        $rows = $this->db->table('page_templates')
            ->when($locale !== null, static fn (Builder $q) => $q->where(static fn (Builder $w) => $w->whereNull('locale')->orWhere('locale', $locale?->value)))
            ->orderByDesc('is_builtin')
            ->orderBy('name')
            ->get()
            ->all();

        return array_map(static fn (stdClass $row): CmsTemplate => CmsRows::template($row), $rows);
    }

    public function template(string $id): ?CmsTemplate
    {
        $row = $this->db->table('page_templates')->where('id', $id)->first();

        return $row === null ? null : CmsRows::template($row);
    }

    public function inboundLinkCounts(): array
    {
        $counts = [];
        foreach ($this->db->table('page_links')
            ->where('is_internal', true)
            ->whereNotNull('to_path')
            ->groupBy('locale', 'to_path')
            ->get(['locale', 'to_path', $this->db->raw('count(*) as total')]) as $row) {
            $counts["{$row->locale}:{$row->to_path}"] = (int) $row->total;
        }

        return $counts;
    }

    /** Columnas de una fila del listado: la página, su última versión y los puntajes SEO. */
    private function withRowColumns(Builder $query): Builder
    {
        return $query
            ->leftJoin('seo_meta as m', static function (JoinClause $join): void {
                $join->on('m.entity_id', '=', 'p.id')->on('m.locale', '=', 'p.locale')->where('m.entity_type', '=', SeoEntityType::Page->value);
            })
            ->select(['p.*', 'm.score_seo', 'm.score_readability'])
            ->selectSub(static fn (Builder $sub) => $sub->from('page_versions as v')->selectRaw('max(v.version_no)')->whereColumn('v.page_id', 'p.id'), 'latest_version_no');
    }

    /**
     * @param  list<stdClass>  $rows
     * @return list<CmsPageRow>
     */
    private function rows(array $rows): array
    {
        $groups = $this->translationsOf(array_values(array_unique(array_map(static fn (stdClass $r): string => (string) $r->translation_group_id, $rows))));
        $result = [];
        foreach ($rows as $row) {
            $page = CmsRows::page($row);
            $result[] = new CmsPageRow(
                page: $page,
                latestVersionNo: (int) ($row->latest_version_no ?? 0),
                hasUnpublishedChanges: $page->draftVersionId !== null && $page->draftVersionId !== $page->publishedVersionId,
                scoreSeo: $row->score_seo === null ? null : (int) $row->score_seo,
                scoreReadability: $row->score_readability === null ? null : (int) $row->score_readability,
                translations: array_values(array_filter($groups[$page->translationGroupId] ?? [], static fn (PageTranslationRef $t): bool => $t->pageId !== $page->id)),
            );
        }

        return $result;
    }

    /**
     * @param  list<string>  $groupIds
     * @return array<string, list<PageTranslationRef>>
     */
    private function translationsOf(array $groupIds): array
    {
        if ($groupIds === []) {
            return [];
        }
        $groups = [];
        foreach ($this->db->table('pages')
            ->select(['id', 'translation_group_id', 'locale', 'path', 'status', 'title'])
            ->whereIn('translation_group_id', $groupIds)
            ->where('status', '<>', PageStatus::Archived->value)
            ->orderBy('locale')
            ->get() as $row) {
            $groups[(string) $row->translation_group_id][] = new PageTranslationRef(
                pageId: (string) $row->id,
                locale: Locale::from((string) $row->locale),
                path: (string) $row->path,
                status: PageStatus::from((string) $row->status),
                title: (string) $row->title,
            );
        }

        return $groups;
    }

    private function templateFor(Locale $locale): SeoTemplateSet
    {
        return $this->seoTemplates->find(SeoEntityType::Page, $locale) ?? SeoTemplateSet::fallback(SeoEntityType::Page, $locale);
    }

    private static function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
