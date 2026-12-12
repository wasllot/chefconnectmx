<?php

declare(strict_types=1);

namespace App\Application\UseCases\Cms;

use App\Application\Ports\AuditEntry;
use App\Application\Ports\AuditLog;
use App\Application\Ports\Clock;
use App\Application\Ports\Cms\CmsTemplateRepository;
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
 * Crea una página en borrador con su versión 1 (vacía o copiada de una plantilla). La ruta no puede usar un segmento
 * reservado ni repetirse en el mismo idioma.
 */
final class CreatePage
{
    public function __construct(
        private readonly PageRepository $pages,
        private readonly CmsTemplateRepository $templates,
        private readonly CmsTransaction $transaction,
        private readonly PageSideEffects $effects,
        private readonly IdGenerator $ids,
        private readonly Clock $clock,
        private readonly AuditLog $audit,
        private readonly CmsSettings $settings,
    ) {}

    /** @return Result<string> id de la página nueva */
    public function execute(CreatePageInput $input): Result
    {
        $allowed = CmsAccess::requireEditor($input->actor);
        if ($allowed->isErr()) {
            return $allowed;
        }
        $path = PagePath::parse($input->path, $this->settings->reservedSegments, $this->settings->editablePaths);
        if ($path->isErr()) {
            return $path;
        }
        $title = PageFields::title($input->title);
        if ($title->isErr()) {
            return $title;
        }

        $content = PageContent::blank($title->value(), $this->settings->puckVersion);
        if ($input->fromTemplateId !== null) {
            $template = $this->templates->find($input->fromTemplateId);
            if ($template === null) {
                return CmsError::invalid('fromTemplateId', 'La plantilla no existe', 'unknown_template');
            }
            $content = $template->content;
        }

        return $this->transaction->run(function () use ($input, $path, $title, $content): Result {
            if ($this->pages->findByPath($input->locale, $path->value()) !== null) {
                return CmsError::invalid('path', 'Ya hay una página con esa ruta en este idioma', 'path_taken');
            }
            $groupId = $input->translationGroupId ?? $this->ids->uuid();
            if ($input->translationGroupId !== null) {
                $group = $this->pages->inGroup($input->translationGroupId);
                if ($group === []) {
                    return CmsError::invalid('translationGroupId', 'El grupo de traducción no existe', 'unknown_group');
                }
                foreach ($group as $sibling) {
                    if ($sibling->locale === $input->locale) {
                        return CmsError::invalid('locale', 'Esa página ya tiene versión en este idioma', 'translation_exists', ['pageId' => $sibling->id]);
                    }
                }
            }
            $parent = PageFields::parent($this->pages, $input->parentId, null, $input->locale);
            if ($parent->isErr()) {
                return $parent;
            }

            $now = $this->clock->now();
            $actorId = $input->actor->userId;
            $page = Page::create($this->ids->uuid(), $groupId, $input->locale, $path->value(), $input->template, $title->value(), $parent->value(), $actorId, $now);
            $this->pages->insert($page);
            $version = PageVersion::create($this->ids->uuid(), $page->id, 1, VersionKind::Draft, $content, 'Versión inicial', $actorId, $now);
            $this->pages->insertVersion($version);
            $page = $page->withDraftVersion($version->id, $actorId, $now);
            $this->pages->update($page);
            $this->effects->usagesChanged($page);

            $this->audit->record(new AuditEntry($actorId, 'cms.page.created', 'page', $page->id, [
                'locale' => $page->locale->value,
                'path' => $page->path->value,
            ]));

            return Result::ok($page->id);
        });
    }
}
