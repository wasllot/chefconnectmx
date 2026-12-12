<?php

declare(strict_types=1);

namespace App\Application\Ports\Cms;

/** Lado de lectura de la biblioteca de medios (panel). */
interface MediaQueries
{
    /** @return Paginated<MediaListItem> */
    public function list(MediaListFilter $filter): Paginated;

    public function item(string $id): ?MediaListItem;

    /** @return list<MediaUsageRef> */
    public function usagesOf(string $assetId): array;

    /** @return list<MediaFolderRow> */
    public function folders(): array;
}
