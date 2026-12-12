<?php

declare(strict_types=1);

namespace App\Domain\Cms;

use DateTimeImmutable;

/**
 * Bloque reutilizable (tabla `cms_blocks`): una lista de componentes de Puck que el editor inserta en varias páginas. Una página
 * lo referencia con una propiedad `blockId`; borrar un bloque en uso da 409.
 */
final readonly class CmsBlock
{
    /** @param  list<array<string, mixed>>  $content */
    public function __construct(
        public string $id,
        public string $name,
        public BlockKind $kind,
        public array $content,
        public ?string $thumbnailMediaId,
        public ?string $createdBy,
        public ?string $updatedBy,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {}

    /** @param  list<array<string, mixed>>  $content */
    public function withChanges(string $name, BlockKind $kind, array $content, ?string $thumbnailMediaId, ?string $actorId, DateTimeImmutable $now): self
    {
        return new self($this->id, $name, $kind, $content, $thumbnailMediaId, $this->createdBy, $actorId, $this->createdAt, $now);
    }

    /** Contenido como sobre de página, para reutilizar los recorridos de `PageContent` (medios, textos). */
    public function asPageContent(): PageContent
    {
        return PageContent::fromArray(['puck' => ['content' => $this->content]]);
    }
}
