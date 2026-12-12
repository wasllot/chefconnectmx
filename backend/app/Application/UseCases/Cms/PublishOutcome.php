<?php

declare(strict_types=1);

namespace App\Application\UseCases\Cms;

use App\Domain\Cms\PageStatus;
use DateTimeImmutable;

/** Resultado de publicar o programar: el estado de la página, la versión y las fechas vigentes. */
final readonly class PublishOutcome
{
    public function __construct(
        public PageStatus $status,
        public int $versionNo,
        public ?DateTimeImmutable $publishedAt,
        public ?DateTimeImmutable $publishAt,
        public ?DateTimeImmutable $unpublishAt,
    ) {}
}
