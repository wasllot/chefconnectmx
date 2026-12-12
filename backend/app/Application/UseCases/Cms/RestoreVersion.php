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
use App\Domain\Cms\PageVersion;
use App\Domain\Cms\VersionKind;
use App\Domain\Shared\Result;

/**
 * Recupera una versión anterior como **nueva** versión de trabajo (borrador): el historial no se reescribe y lo publicado no
 * cambia hasta publicar.
 */
final class RestoreVersion
{
    public function __construct(
        private readonly PageRepository $pages,
        private readonly CmsTransaction $transaction,
        private readonly PageSideEffects $effects,
        private readonly IdGenerator $ids,
        private readonly Clock $clock,
        private readonly AuditLog $audit,
    ) {}

    /** @return Result<int> número de la versión nueva */
    public function execute(RestoreVersionInput $input): Result
    {
        $allowed = CmsAccess::requireEditor($input->actor);
        if ($allowed->isErr()) {
            return $allowed;
        }

        return $this->transaction->run(function () use ($input): Result {
            $page = $this->pages->lock($input->pageId);
            if ($page === null || $page->isArchived()) {
                return CmsError::notFound('La página no existe');
            }
            $source = $this->pages->version($page->id, $input->versionNo);
            if ($source === null) {
                return CmsError::notFound('Esa versión no existe');
            }
            $latest = $this->pages->latestVersion($page->id);
            $now = $this->clock->now();
            $actorId = $input->actor->userId;
            $version = PageVersion::create(
                $this->ids->uuid(),
                $page->id,
                ($latest === null ? 0 : $latest->versionNo) + 1,
                VersionKind::Draft,
                $source->content,
                "Restaurada desde la versión {$source->versionNo}",
                $actorId,
                $now,
            );
            $this->pages->insertVersion($version);
            $page = $page->withDraftVersion($version->id, $actorId, $now);
            $this->pages->update($page);
            $this->effects->usagesChanged($page);
            $this->audit->record(new AuditEntry($actorId, 'cms.page.restored', 'page', $page->id, [
                'fromVersionNo' => $source->versionNo,
                'versionNo' => $version->versionNo,
            ]));

            return Result::ok($version->versionNo);
        });
    }
}
