<?php

declare(strict_types=1);

namespace App\Application\Ports\Cms;

use App\Domain\Cms\Media\MediaFolder;

/** Carpeta con sus conteos (medios no borrados y subcarpetas). */
final readonly class MediaFolderRow
{
    public function __construct(
        public MediaFolder $folder,
        public int $assetCount,
        public int $childCount,
    ) {}
}
