<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Cms;

use App\Application\Ports\Cms\MediaFolderRepository;
use App\Domain\Cms\Media\MediaFolder;
use App\Infrastructure\Persistence\Support\Sql;
use Illuminate\Database\ConnectionInterface;

/** Carpetas de medios (`media_folders`). */
final class MySqlMediaFolderRepository implements MediaFolderRepository
{
    public function __construct(private readonly ConnectionInterface $db) {}

    public function find(string $id): ?MediaFolder
    {
        $row = $this->db->table('media_folders')->where('id', $id)->first();

        return $row === null ? null : MediaRows::folder($row);
    }

    public function insert(MediaFolder $folder): void
    {
        $this->db->table('media_folders')->insert([
            'id' => $folder->id,
            'parent_id' => $folder->parentId,
            'name' => $folder->name,
            'created_at' => Sql::dateTime($folder->createdAt),
            'updated_at' => Sql::dateTime($folder->updatedAt),
        ]);
    }

    public function update(MediaFolder $folder): void
    {
        $this->db->table('media_folders')->where('id', $folder->id)->update([
            'parent_id' => $folder->parentId,
            'name' => $folder->name,
            'updated_at' => Sql::dateTime($folder->updatedAt),
        ]);
    }

    public function delete(string $id): void
    {
        // Los medios borrados (lógicamente) que quedaban en la carpeta pasan a la raíz.
        $this->db->table('media_assets')->where('folder_id', $id)->update(['folder_id' => null]);
        $this->db->table('media_folders')->where('id', $id)->delete();
    }

    public function childCount(string $id): int
    {
        return $this->db->table('media_folders')->where('parent_id', $id)->count();
    }

    public function assetCount(string $id): int
    {
        return $this->db->table('media_assets')->where('folder_id', $id)->whereNull('deleted_at')->count();
    }
}
