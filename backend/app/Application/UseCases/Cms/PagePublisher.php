<?php

declare(strict_types=1);

namespace App\Application\UseCases\Cms;

use App\Application\Ports\AuditEntry;
use App\Application\Ports\AuditLog;
use App\Application\Ports\Clock;
use App\Application\Ports\Cms\PageRepository;
use App\Domain\Cms\Page;
use App\Domain\Cms\PageVersion;
use App\Domain\Cms\VersionKind;
use DateTimeImmutable;

/**
 * Publicar y despublicar ya (lo comparten la publicación manual y la tarea programada). Se llama dentro de una transacción con la
 * página bloqueada; avisar al front es responsabilidad de quien llama (después de confirmar).
 */
final class PagePublisher
{
    public function __construct(
        private readonly PageRepository $pages,
        private readonly PageSideEffects $effects,
        private readonly Clock $clock,
        private readonly AuditLog $audit,
    ) {}

    public function publishNow(Page $page, PageVersion $version, ?DateTimeImmutable $unpublishAt, ?string $actorId, bool $scheduled = false): Page
    {
        $now = $this->clock->now();
        if ($version->kind !== VersionKind::Published) {
            $this->pages->setVersionKind($version->id, VersionKind::Published);
        }
        $published = $page->publish($version->id, $unpublishAt, $actorId, $now);
        $this->pages->update($published);
        $this->effects->usagesChanged($published);
        $this->effects->linksChanged($published, $version->content);
        $this->audit->record(new AuditEntry($actorId, 'cms.page.published', 'page', $page->id, [
            'versionNo' => $version->versionNo,
            'path' => $page->path->value,
            'locale' => $page->locale->value,
            'scheduled' => $scheduled,
        ]));

        return $published;
    }

    public function unpublishNow(Page $page, ?string $actorId, bool $scheduled = false): Page
    {
        $unpublished = $page->unpublish($actorId, $this->clock->now());
        $this->pages->update($unpublished);
        $this->effects->usagesChanged($unpublished);
        $this->effects->linksChanged($unpublished, null);
        $this->audit->record(new AuditEntry($actorId, 'cms.page.unpublished', 'page', $page->id, [
            'path' => $page->path->value,
            'locale' => $page->locale->value,
            'scheduled' => $scheduled,
        ]));

        return $unpublished;
    }
}
