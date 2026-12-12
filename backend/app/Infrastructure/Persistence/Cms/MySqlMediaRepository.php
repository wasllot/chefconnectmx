<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Cms;

use App\Application\Ports\Cms\MediaFolderRow;
use App\Application\Ports\Cms\MediaListFilter;
use App\Application\Ports\Cms\MediaListItem;
use App\Application\Ports\Cms\MediaQueries;
use App\Application\Ports\Cms\MediaRepository;
use App\Application\Ports\Cms\MediaUsageRef;
use App\Application\Ports\Cms\Paginated;
use App\Domain\Cms\Media\MediaAsset;
use App\Domain\Cms\Media\MediaType;
use App\Infrastructure\Persistence\Support\Sql;
use DateTimeImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use stdClass;

/** Biblioteca de medios en MySQL (`media_assets`, `media_usages`, `media_folders`): escritura y lectura del panel. */
final class MySqlMediaRepository implements MediaQueries, MediaRepository
{
    private const SORTS = ['createdAt' => 'a.created_at', 'name' => 'a.original_name', 'size' => 'a.size_bytes'];

    private const GLOBAL_LABELS = ['header' => 'Encabezado', 'footer' => 'Pie de página', 'announcement' => 'Barra de aviso', 'contact' => 'Contacto'];

    public function __construct(private readonly ConnectionInterface $db) {}

    public function find(string $id): ?MediaAsset
    {
        $row = $this->db->table('media_assets')->where('id', $id)->whereNull('deleted_at')->first();

        return $row === null ? null : MediaRows::asset($row);
    }

    public function findBySha256(string $sha256): ?MediaAsset
    {
        $row = $this->db->table('media_assets')->where('sha256', $sha256)->whereNull('deleted_at')->orderBy('created_at')->first();

        return $row === null ? null : MediaRows::asset($row);
    }

    public function findMany(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $assets = [];
        foreach ($this->db->table('media_assets')->whereIn('id', array_values(array_unique($ids)))->whereNull('deleted_at')->get() as $row) {
            $asset = MediaRows::asset($row);
            $assets[$asset->id] = $asset;
        }

        return $assets;
    }

    public function insert(MediaAsset $asset): void
    {
        $this->db->table('media_assets')->insert(MediaRows::assetColumns($asset));
    }

    public function update(MediaAsset $asset): void
    {
        $columns = MediaRows::assetColumns($asset);
        $this->db->table('media_assets')->where('id', $asset->id)->update([
            'folder_id' => $columns['folder_id'],
            'alt' => $columns['alt'],
            'title' => $columns['title'],
            'caption' => $columns['caption'],
            'focal_x' => $columns['focal_x'],
            'focal_y' => $columns['focal_y'],
            'updated_at' => $columns['updated_at'],
        ]);
    }

    public function softDelete(string $id, DateTimeImmutable $now): void
    {
        $this->db->table('media_assets')->where('id', $id)->update(['deleted_at' => Sql::dateTime($now), 'updated_at' => Sql::dateTime($now)]);
    }

    public function replaceUsages(string $entityType, string $entityId, array $assetIds): void
    {
        $this->db->table('media_usages')->where('entity_type', $entityType)->where('entity_id', $entityId)->delete();
        if ($assetIds === []) {
            return;
        }
        $existing = $this->db->table('media_assets')->whereIn('id', array_values(array_unique($assetIds)))->whereNull('deleted_at')->pluck('id')->all();
        if ($existing === []) {
            return;
        }
        $this->db->table('media_usages')->insert(array_map(
            static fn (mixed $id): array => ['asset_id' => (string) $id, 'entity_type' => $entityType, 'entity_id' => $entityId],
            $existing,
        ));
    }

    public function usages(string $assetId): array
    {
        $rows = $this->db->table('media_usages')->where('asset_id', $assetId)->orderBy('entity_type')->orderBy('entity_id')->get()->all();
        $pageIds = [];
        $blockIds = [];
        $templateIds = [];
        foreach ($rows as $row) {
            match ((string) $row->entity_type) {
                'page' => $pageIds[] = (string) $row->entity_id,
                'block' => $blockIds[] = (string) $row->entity_id,
                'template' => $templateIds[] = (string) $row->entity_id,
                default => null,
            };
        }
        $pages = $pageIds === [] ? [] : $this->db->table('pages')->whereIn('id', $pageIds)->get(['id', 'title', 'locale', 'path'])->keyBy('id')->all();
        $blocks = $blockIds === [] ? [] : $this->db->table('cms_blocks')->whereIn('id', $blockIds)->pluck('name', 'id')->all();
        $templates = $templateIds === [] ? [] : $this->db->table('page_templates')->whereIn('id', $templateIds)->pluck('name', 'id')->all();

        $usages = [];
        foreach ($rows as $row) {
            $type = (string) $row->entity_type;
            $id = (string) $row->entity_id;
            $label = match ($type) {
                'page' => isset($pages[$id]) ? "{$pages[$id]->title} (/{$pages[$id]->locale}".($pages[$id]->path === '/' ? '' : $pages[$id]->path).')' : $id,
                'block' => (string) ($blocks[$id] ?? $id),
                'template' => (string) ($templates[$id] ?? $id),
                'global' => self::globalLabel($id),
                'seo' => "SEO {$id}",
                default => 'Ajustes SEO del sitio',
            };
            $usages[] = new MediaUsageRef($type, $id, $label);
        }

        return $usages;
    }

    public function list(MediaListFilter $filter): Paginated
    {
        $query = $this->db->table('media_assets as a')->whereNull('a.deleted_at');
        if ($filter->folderId === 'root') {
            $query->whereNull('a.folder_id');
        } elseif ($filter->folderId !== null) {
            $query->where('a.folder_id', $filter->folderId);
        }
        if ($filter->type === 'pdf') {
            $query->where('a.mime', MediaType::Pdf->value);
        } elseif ($filter->type === 'image') {
            $query->where('a.mime', '<>', MediaType::Pdf->value);
        }
        if ($filter->q !== null && trim($filter->q) !== '') {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($filter->q)).'%';
            $query->where(static fn (Builder $q) => $q->where('a.original_name', 'like', $like)->orWhere('a.alt', 'like', $like)->orWhere('a.title', 'like', $like));
        }
        $total = (clone $query)->count();
        $column = self::SORTS[ltrim($filter->sort, '-')] ?? 'a.created_at';
        $rows = $this->withUsageCount($query)
            ->orderBy($column, str_starts_with($filter->sort, '-') ? 'desc' : 'asc')
            ->orderBy('a.id')
            ->offset(($filter->page - 1) * $filter->perPage)
            ->limit($filter->perPage)
            ->get()
            ->all();

        return new Paginated(array_map(static fn (stdClass $row): MediaListItem => new MediaListItem(MediaRows::asset($row), (int) $row->usage_count), $rows), $total);
    }

    public function item(string $id): ?MediaListItem
    {
        $row = $this->withUsageCount($this->db->table('media_assets as a')->where('a.id', $id)->whereNull('a.deleted_at'))->first();

        return $row === null ? null : new MediaListItem(MediaRows::asset($row), (int) $row->usage_count);
    }

    public function usagesOf(string $assetId): array
    {
        return $this->usages($assetId);
    }

    public function folders(): array
    {
        $rows = $this->db->table('media_folders as f')
            ->select('f.*')
            ->selectSub(static fn (Builder $q) => $q->from('media_assets as a')->selectRaw('count(*)')->whereColumn('a.folder_id', 'f.id')->whereNull('a.deleted_at'), 'asset_count')
            ->selectSub(static fn (Builder $q) => $q->from('media_folders as c')->selectRaw('count(*)')->whereColumn('c.parent_id', 'f.id'), 'child_count')
            ->orderBy('f.name')
            ->get()
            ->all();

        return array_map(static fn (stdClass $row): MediaFolderRow => new MediaFolderRow(MediaRows::folder($row), (int) $row->asset_count, (int) $row->child_count), $rows);
    }

    private function withUsageCount(Builder $query): Builder
    {
        return $query->select('a.*')->selectSub(
            static fn (Builder $q) => $q->from('media_usages as u')->selectRaw('count(*)')->whereColumn('u.asset_id', 'a.id'),
            'usage_count',
        );
    }

    private static function globalLabel(string $id): string
    {
        [$key, $locale] = array_pad(explode(':', $id, 2), 2, '');

        return (self::GLOBAL_LABELS[$key] ?? $key).($locale === '' ? '' : " ({$locale})");
    }
}
