<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Cms;

use App\Application\Ports\Cms\CmsBlockRepository;
use App\Domain\Cms\CmsBlock;
use Illuminate\Database\ConnectionInterface;

/** Bloques reutilizables (`cms_blocks`) y sus usos por página (`cms_block_usages`). */
final class MySqlCmsBlockRepository implements CmsBlockRepository
{
    public function __construct(private readonly ConnectionInterface $db) {}

    public function find(string $id): ?CmsBlock
    {
        $row = $this->db->table('cms_blocks')->where('id', $id)->first();

        return $row === null ? null : CmsRows::block($row);
    }

    public function insert(CmsBlock $block): void
    {
        $this->db->table('cms_blocks')->insert(CmsRows::blockColumns($block));
    }

    public function update(CmsBlock $block): void
    {
        $columns = CmsRows::blockColumns($block);
        unset($columns['id'], $columns['created_at'], $columns['created_by']);
        $this->db->table('cms_blocks')->where('id', $block->id)->update($columns);
    }

    public function delete(string $id): void
    {
        $this->db->table('cms_blocks')->where('id', $id)->delete();
    }

    public function isInUse(string $id): bool
    {
        return $this->db->table('cms_block_usages')->where('block_id', $id)->exists();
    }

    public function replacePageUsages(string $pageId, array $blockIds): void
    {
        $this->db->table('cms_block_usages')->where('page_id', $pageId)->delete();
        if ($blockIds === []) {
            return;
        }
        $existing = $this->db->table('cms_blocks')->whereIn('id', $blockIds)->pluck('id')->all();
        $this->db->table('cms_block_usages')->insert(array_map(
            static fn (mixed $id): array => ['block_id' => (string) $id, 'page_id' => $pageId],
            $existing,
        ));
    }
}
