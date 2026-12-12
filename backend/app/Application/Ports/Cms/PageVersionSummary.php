<?php

declare(strict_types=1);

namespace App\Application\Ports\Cms;

use App\Domain\Cms\VersionKind;
use DateTimeImmutable;

/** Versión sin su contenido (historial del panel). */
final readonly class PageVersionSummary
{
    public function __construct(
        public string $id,
        public int $versionNo,
        public VersionKind $kind,
        public string $contentSha1,
        public int $wordCount,
        public ?string $note,
        public ?string $createdBy,
        public DateTimeImmutable $createdAt,
    ) {}
}
