<?php

declare(strict_types=1);

namespace App\Application\Ports\Cms;

use DateTimeImmutable;

/** Lo que autoriza un token de vista previa: ver el borrador de una página (o una versión concreta) hasta `expiresAt`. */
final readonly class PreviewGrant
{
    public function __construct(
        public string $pageId,
        public ?int $versionNo,
        public DateTimeImmutable $expiresAt,
    ) {}
}
