<?php

declare(strict_types=1);

namespace App\Domain\Cms;

use App\Domain\Shared\Locale;
use DateTimeImmutable;

/** Contenido global de un idioma (encabezado, pie, aviso, contacto): un borrador editable y lo publicado (`null` si nunca). */
final readonly class SiteGlobal
{
    /**
     * @param  array<string, mixed>  $draft
     * @param  array<string, mixed>|null  $published
     */
    public function __construct(
        public GlobalKey $key,
        public Locale $locale,
        public array $draft,
        public ?array $published,
        public ?DateTimeImmutable $publishedAt,
        public ?string $updatedBy,
        public DateTimeImmutable $updatedAt,
    ) {}

    public static function blank(GlobalKey $key, Locale $locale, DateTimeImmutable $now): self
    {
        return new self($key, $locale, [], null, null, null, $now);
    }

    /** @param  array<string, mixed>  $draft */
    public function withDraft(array $draft, ?string $actorId, DateTimeImmutable $now): self
    {
        return new self($this->key, $this->locale, $draft, $this->published, $this->publishedAt, $actorId, $now);
    }

    public function publish(?string $actorId, DateTimeImmutable $now): self
    {
        return new self($this->key, $this->locale, $this->draft, $this->draft, $now, $actorId, $now);
    }

    public function hasUnpublishedChanges(): bool
    {
        return $this->published !== $this->draft;
    }
}
