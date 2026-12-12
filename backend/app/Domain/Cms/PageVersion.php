<?php

declare(strict_types=1);

namespace App\Domain\Cms;

use DateTimeImmutable;

/** Una versión del contenido de una página (tabla `page_versions`). `versionNo` es consecutivo por página. */
final readonly class PageVersion
{
    public function __construct(
        public string $id,
        public string $pageId,
        public int $versionNo,
        public VersionKind $kind,
        public PageContent $content,
        public string $contentSha1,
        public int $wordCount,
        public ?string $note,
        public ?string $createdBy,
        public DateTimeImmutable $createdAt,
    ) {}

    public static function create(
        string $id,
        string $pageId,
        int $versionNo,
        VersionKind $kind,
        PageContent $content,
        ?string $note,
        ?string $createdBy,
        DateTimeImmutable $now,
    ): self {
        return new self($id, $pageId, $versionNo, $kind, $content, $content->sha1(), $content->wordCount(), $note, $createdBy, $now);
    }
}
