<?php

declare(strict_types=1);

namespace App\Domain\Cms\Media;

use DateTimeImmutable;

/** Carpeta de la biblioteca de medios (árbol por `parentId`). */
final readonly class MediaFolder
{
    public function __construct(
        public string $id,
        public ?string $parentId,
        public string $name,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {}

    public function withChanges(string $name, ?string $parentId, DateTimeImmutable $now): self
    {
        return new self($this->id, $parentId, $name, $this->createdAt, $now);
    }
}
