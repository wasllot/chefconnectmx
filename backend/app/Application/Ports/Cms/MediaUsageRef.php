<?php

declare(strict_types=1);

namespace App\Application\Ports\Cms;

/** Dónde se usa un medio: tipo (`page`, `block`, `template`, `global`, `seo`, `setting`), id y una etiqueta legible. */
final readonly class MediaUsageRef
{
    public function __construct(
        public string $entityType,
        public string $entityId,
        public string $label,
    ) {}
}
