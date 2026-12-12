<?php

declare(strict_types=1);

namespace App\Application\UseCases\Cms;

use App\Application\Ports\AuditEntry;
use App\Application\Ports\AuditLog;
use App\Application\Ports\Clock;
use App\Application\Ports\Cms\CmsTransaction;
use App\Application\Ports\Cms\PageRepository;
use App\Application\UseCases\Seo\RedirectWriter;
use App\Domain\Cms\CmsError;
use App\Domain\Cms\PagePath;
use App\Domain\Shared\Result;

/**
 * Cambia ruta, título, plantilla o página madre. Si cambia la ruta de una página que ya estuvo publicada, crea una redirección
 * 301 automática (`auto_slug_change`) de la ruta vieja a la nueva y aplana las que apuntaban a la vieja. La portada y las
 * legales no cambian de ruta.
 */
final class UpdatePage
{
    public function __construct(
        private readonly PageRepository $pages,
        private readonly CmsTransaction $transaction,
        private readonly RedirectWriter $redirects,
        private readonly Revalidator $revalidator,
        private readonly Clock $clock,
        private readonly AuditLog $audit,
        private readonly CmsSettings $settings,
    ) {}

    /** @return Result<array{redirectCreated: bool}> */
    public function execute(UpdatePageInput $input): Result
    {
        $allowed = CmsAccess::requireEditor($input->actor);
        if ($allowed->isErr()) {
            return $allowed;
        }
        $newPath = null;
        if ($input->path !== null) {
            $parsed = PagePath::parse($input->path, $this->settings->reservedSegments, $this->settings->editablePaths);
            if ($parsed->isErr()) {
                return $parsed;
            }
            $newPath = $parsed->value();
        }
        $newTitle = null;
        if ($input->title !== null) {
            $parsed = PageFields::title($input->title);
            if ($parsed->isErr()) {
                return $parsed;
            }
            $newTitle = $parsed->value();
        }

        $result = $this->transaction->run(function () use ($input, $newPath, $newTitle): Result {
            $page = $this->pages->lock($input->pageId);
            if ($page === null || $page->isArchived()) {
                return CmsError::notFound('La página no existe');
            }
            $path = $newPath ?? $page->path;
            $pathChanged = ! $path->equals($page->path);
            if ($pathChanged) {
                if ($page->isSystem) {
                    return CmsError::conflict('system_page', 'La ruta de la portada y de las páginas legales no se puede cambiar');
                }
                $taken = $this->pages->findByPath($page->locale, $path);
                if ($taken !== null && $taken->id !== $page->id) {
                    return CmsError::invalid('path', 'Ya hay una página con esa ruta en este idioma', 'path_taken');
                }
            }
            $parentId = $page->parentId;
            if ($input->changeParent) {
                $parent = PageFields::parent($this->pages, $input->parentId, $page->id, $page->locale);
                if ($parent->isErr()) {
                    return $parent;
                }
                $parentId = $parent->value();
            }

            $now = $this->clock->now();
            $actorId = $input->actor->userId;
            $updated = $page->withDetails($path, $newTitle ?? $page->title, $input->template ?? $page->template, $parentId, $actorId, $now);
            $this->pages->update($updated);

            $redirectCreated = $pathChanged && $page->wasEverPublished()
                && $this->redirects->autoSlugChange($page->locale, $page->path, $path, $actorId);

            $this->audit->record(new AuditEntry($actorId, $pathChanged ? 'cms.page.path_changed' : 'cms.page.updated', 'page', $page->id, [
                'from' => $page->path->value,
                'to' => $path->value,
                'title' => $updated->title,
                'template' => $updated->template->value,
                'redirectCreated' => $redirectCreated,
            ]));

            return Result::ok(['before' => $page, 'after' => $updated, 'redirectCreated' => $redirectCreated]);
        });
        if ($result->isErr()) {
            return $result;
        }

        $value = $result->value();
        if ($value['after']->isPublished()) {
            $this->revalidator->page($value['after'], $value['before']->path);
        }
        if ($value['redirectCreated']) {
            $this->revalidator->tags([CacheTags::REDIRECTS]);
        }

        return Result::ok(['redirectCreated' => $value['redirectCreated']]);
    }
}
