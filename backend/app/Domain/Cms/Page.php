<?php

declare(strict_types=1);

namespace App\Domain\Cms;

use App\Domain\Shared\Locale;
use DateTimeImmutable;

/**
 * Página del builder (tabla `pages`). Inmutable: cada cambio devuelve una página nueva.
 *
 * Las versiones de contenido viven aparte (`PageVersion`); la página solo apunta a la de trabajo (`draftVersionId`, la más
 * reciente), a la publicada y a la programada.
 */
final readonly class Page
{
    public function __construct(
        public string $id,
        public string $translationGroupId,
        public Locale $locale,
        public PagePath $path,
        public PageTemplate $template,
        public string $title,
        public PageStatus $status,
        public ?string $publishedVersionId,
        public ?string $draftVersionId,
        public ?string $scheduledVersionId,
        public ?DateTimeImmutable $publishAt,
        public ?DateTimeImmutable $unpublishAt,
        public ?string $parentId,
        public bool $isSystem,
        public ?string $createdBy,
        public ?string $updatedBy,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public ?DateTimeImmutable $publishedAt,
        public ?DateTimeImmutable $deletedAt,
    ) {}

    /** Página nueva en borrador. La portada (`/`) y las legales son "de sistema": no se archivan ni cambian de ruta. */
    public static function create(
        string $id,
        string $translationGroupId,
        Locale $locale,
        PagePath $path,
        PageTemplate $template,
        string $title,
        ?string $parentId,
        ?string $actorId,
        DateTimeImmutable $now,
    ): self {
        return new self(
            id: $id,
            translationGroupId: $translationGroupId,
            locale: $locale,
            path: $path,
            template: $template,
            title: $title,
            status: PageStatus::Draft,
            publishedVersionId: null,
            draftVersionId: null,
            scheduledVersionId: null,
            publishAt: null,
            unpublishAt: null,
            parentId: $parentId,
            isSystem: $path->isRoot() || $template === PageTemplate::Legal,
            createdBy: $actorId,
            updatedBy: $actorId,
            createdAt: $now,
            updatedAt: $now,
            publishedAt: null,
            deletedAt: null,
        );
    }

    public function isArchived(): bool
    {
        return $this->status === PageStatus::Archived;
    }

    public function isPublished(): bool
    {
        return $this->status === PageStatus::Published;
    }

    /** ¿Estuvo publicada alguna vez? (si cambia de ruta, la anterior merece una redirección). */
    public function wasEverPublished(): bool
    {
        return $this->publishedAt !== null;
    }

    public function withDraftVersion(string $versionId, ?string $actorId, DateTimeImmutable $now): self
    {
        return $this->with(['draftVersionId' => $versionId, 'updatedBy' => $actorId, 'updatedAt' => $now]);
    }

    public function withDetails(PagePath $path, string $title, PageTemplate $template, ?string $parentId, ?string $actorId, DateTimeImmutable $now): self
    {
        return $this->with([
            'path' => $path,
            'title' => $title,
            'template' => $template,
            'parentId' => $parentId,
            'updatedBy' => $actorId,
            'updatedAt' => $now,
        ]);
    }

    /** Publica `$versionId` ya. Borra cualquier programación pendiente; `unpublishAt` (opcional) la despublicará después. */
    public function publish(string $versionId, ?DateTimeImmutable $unpublishAt, ?string $actorId, DateTimeImmutable $now): self
    {
        return $this->with([
            'status' => PageStatus::Published,
            'publishedVersionId' => $versionId,
            'scheduledVersionId' => null,
            'publishAt' => null,
            'unpublishAt' => $unpublishAt,
            'publishedAt' => $now,
            'updatedBy' => $actorId,
            'updatedAt' => $now,
        ]);
    }

    /**
     * Programa `$versionId` para `$publishAt`. Si la página ya está publicada sigue visible con su versión actual hasta entonces;
     * si no, queda `scheduled`.
     */
    public function schedule(string $versionId, DateTimeImmutable $publishAt, ?DateTimeImmutable $unpublishAt, ?string $actorId, DateTimeImmutable $now): self
    {
        return $this->with([
            'status' => $this->isPublished() ? PageStatus::Published : PageStatus::Scheduled,
            'scheduledVersionId' => $versionId,
            'publishAt' => $publishAt,
            'unpublishAt' => $unpublishAt,
            'updatedBy' => $actorId,
            'updatedAt' => $now,
        ]);
    }

    /** Retira la página del público (vuelve a borrador) y cancela cualquier programación. */
    public function unpublish(?string $actorId, DateTimeImmutable $now): self
    {
        return $this->with([
            'status' => PageStatus::Draft,
            'publishedVersionId' => null,
            'scheduledVersionId' => null,
            'publishAt' => null,
            'unpublishAt' => null,
            'updatedBy' => $actorId,
            'updatedAt' => $now,
        ]);
    }

    public function archive(?string $actorId, DateTimeImmutable $now): self
    {
        return $this->with([
            'status' => PageStatus::Archived,
            'publishedVersionId' => null,
            'scheduledVersionId' => null,
            'publishAt' => null,
            'unpublishAt' => null,
            'deletedAt' => $now,
            'updatedBy' => $actorId,
            'updatedAt' => $now,
        ]);
    }

    /**
     * @param  array{path?: PagePath, title?: string, template?: PageTemplate, status?: PageStatus, publishedVersionId?: ?string, draftVersionId?: ?string, scheduledVersionId?: ?string, publishAt?: ?DateTimeImmutable, unpublishAt?: ?DateTimeImmutable, parentId?: ?string, updatedBy?: ?string, updatedAt?: DateTimeImmutable, publishedAt?: ?DateTimeImmutable, deletedAt?: ?DateTimeImmutable}  $c
     */
    private function with(array $c): self
    {
        return new self(
            id: $this->id,
            translationGroupId: $this->translationGroupId,
            locale: $this->locale,
            path: $c['path'] ?? $this->path,
            template: $c['template'] ?? $this->template,
            title: $c['title'] ?? $this->title,
            status: $c['status'] ?? $this->status,
            publishedVersionId: array_key_exists('publishedVersionId', $c) ? $c['publishedVersionId'] : $this->publishedVersionId,
            draftVersionId: array_key_exists('draftVersionId', $c) ? $c['draftVersionId'] : $this->draftVersionId,
            scheduledVersionId: array_key_exists('scheduledVersionId', $c) ? $c['scheduledVersionId'] : $this->scheduledVersionId,
            publishAt: array_key_exists('publishAt', $c) ? $c['publishAt'] : $this->publishAt,
            unpublishAt: array_key_exists('unpublishAt', $c) ? $c['unpublishAt'] : $this->unpublishAt,
            parentId: array_key_exists('parentId', $c) ? $c['parentId'] : $this->parentId,
            isSystem: $this->isSystem,
            createdBy: $this->createdBy,
            updatedBy: array_key_exists('updatedBy', $c) ? $c['updatedBy'] : $this->updatedBy,
            createdAt: $this->createdAt,
            updatedAt: $c['updatedAt'] ?? $this->updatedAt,
            publishedAt: array_key_exists('publishedAt', $c) ? $c['publishedAt'] : $this->publishedAt,
            deletedAt: array_key_exists('deletedAt', $c) ? $c['deletedAt'] : $this->deletedAt,
        );
    }
}
