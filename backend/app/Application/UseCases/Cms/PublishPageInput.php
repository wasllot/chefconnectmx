<?php

declare(strict_types=1);

namespace App\Application\UseCases\Cms;

use App\Application\Actor;
use DateTimeImmutable;

/**
 * `POST /admin/cms/pages/{id}/publish`: qué versión (por defecto la más reciente), cuándo (vacío o pasado = ya) y, opcional,
 * cuándo despublicar.
 */
final readonly class PublishPageInput
{
    public function __construct(
        public Actor $actor,
        public string $pageId,
        public ?int $versionNo = null,
        public ?DateTimeImmutable $publishAt = null,
        public ?DateTimeImmutable $unpublishAt = null,
    ) {}
}
