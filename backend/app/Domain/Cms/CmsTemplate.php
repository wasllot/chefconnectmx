<?php

declare(strict_types=1);

namespace App\Domain\Cms;

use App\Domain\Shared\Locale;
use DateTimeImmutable;

/**
 * Plantilla de página (tabla `page_templates`): un contenido de partida para crear páginas nuevas. Las de fábrica
 * (`isBuiltin`) no se borran.
 */
final readonly class CmsTemplate
{
    public function __construct(
        public string $id,
        public string $name,
        public string $description,
        public ?Locale $locale,
        public PageContent $content,
        public ?string $thumbnailMediaId,
        public bool $isBuiltin,
        public ?string $createdBy,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {}

    public function withChanges(string $name, string $description, ?Locale $locale, PageContent $content, ?string $thumbnailMediaId, DateTimeImmutable $now): self
    {
        return new self($this->id, $name, $description, $locale, $content, $thumbnailMediaId, $this->isBuiltin, $this->createdBy, $this->createdAt, $now);
    }
}
