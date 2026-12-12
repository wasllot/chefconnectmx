<?php

declare(strict_types=1);

namespace App\Application\Ports\Cms;

use App\Domain\Cms\Media\MediaAsset;

/** Un medio con el número de lugares donde se usa. */
final readonly class MediaListItem
{
    public function __construct(
        public MediaAsset $asset,
        public int $usageCount,
    ) {}
}
