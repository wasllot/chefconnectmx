<?php

declare(strict_types=1);

namespace App\Application\UseCases\Cms;

use App\Application\Ports\AuditEntry;
use App\Application\Ports\AuditLog;
use App\Application\Ports\Clock;
use App\Application\Ports\Cms\CmsTransaction;
use App\Application\Ports\Cms\PageRepository;
use App\Application\Ports\IdGenerator;
use App\Domain\Cms\CmsError;
use App\Domain\Cms\Page;
use App\Domain\Cms\PageContent;
use App\Domain\Cms\PagePath;
use App\Domain\Cms\PageVersion;
use App\Domain\Cms\VersionKind;
use App\Domain\Shared\Result;

/**
 * Copia una página (su versión de trabajo) en una ruta nueva, como borrador. Si la copia es en otro idioma y el grupo de
 * traducción no tiene página en ese idioma, queda como su traducción; si no, empieza un grupo propio.
 */
final class DuplicatePage
{
    public function __construct(
        private readonly PageRepository $pages,
        private readonly CmsTransaction $transaction,
        private readonly PageSideEffects $effects,
        private readonly IdGenerator $ids,
        private readonly Clock $clock,
        private readonly AuditLog $audit,
        private readonly CmsSettings $settings,
    ) {}

    /** @return Result<string> id de la copia */
    public function execute(DuplicatePageInput $input): Result
    {
        $allowed = CmsAccess::requireEditor($input->actor);
        if ($allowed->isErr()) {
            return $allowed;
        }
        $path = PagePath::parse($input->path, $this->settings->reservedSegments, $this->settings->editablePaths);
        if ($path->isErr()) {
            return $path;
        }

        return $this->transaction->run(function () use ($input, $path): Result {
            $source = $this->pages->find($input->pageId);
            if ($source === null || $source->isArchived()) {
                return CmsError::notFound('La página no existe');
            }
            $locale = $input->locale ?? $source->locale;
            if ($this->pages->findByPath($locale, $path->value()) !== null) {
                return CmsError::invalid('path', 'Ya hay una página con esa ruta en este idioma', 'path_taken');
            }
            $sameLocale = $locale === $source->locale;
            $groupId = $this->ids->uuid();
            if (! $sameLocale) {
                $taken = array_filter($this->pages->inGroup($source->translationGroupId), static fn (Page $p): bool => $p->locale === $locale);
                $groupId = $taken === [] ? $source->translationGroupId : $groupId;
            }

            $latest = $this->pages->latestVersion($source->id);
            $content = $latest !== null ? $latest->content : PageContent::blank($source->title, $this->settings->puckVersion);
            $title = $sameLocale ? mb_substr($source->title.' (copia)', 0, PageFields::MAX_TITLE) : $source->title;
            $now = $this->clock->now();
            $actorId = $input->actor->userId;

            $page = Page::create($this->ids->uuid(), $groupId, $locale, $path->value(), $source->template, $title, $sameLocale ? $source->parentId : null, $actorId, $now);
            $this->pages->insert($page);
            $version = PageVersion::create($this->ids->uuid(), $page->id, 1, VersionKind::Draft, $content, "Copia de {$source->path->localized($source->locale)}", $actorId, $now);
            $this->pages->insertVersion($version);
            $page = $page->withDraftVersion($version->id, $actorId, $now);
            $this->pages->update($page);
            $this->effects->usagesChanged($page);
            $this->audit->record(new AuditEntry($actorId, 'cms.page.duplicated', 'page', $page->id, ['sourcePageId' => $source->id]));

            return Result::ok($page->id);
        });
    }
}
