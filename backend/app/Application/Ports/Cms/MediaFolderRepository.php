<?php

declare(strict_types=1);

namespace App\Application\Ports\Cms;

use App\Domain\Cms\Media\MediaFolder;

/** Carpetas de la biblioteca de medios. */
interface MediaFolderRepository
{
    public function find(string $id): ?MediaFolder;

    public function insert(MediaFolder $folder): void;

    public function update(MediaFolder $folder): void;

    public function delete(string $id): void;

    public function childCount(string $id): int;

    /** Medios no borrados en la carpeta. */
    public function assetCount(string $id): int;
}
