<?php

declare(strict_types=1);

namespace App\Application\UseCases\Cms;

use App\Application\Ports\AuditEntry;
use App\Application\Ports\AuditLog;
use App\Application\Ports\Clock;
use App\Application\Ports\Cms\CmsTransaction;
use App\Application\Ports\Cms\PageRepository;
use App\Domain\Cms\CmsError;
use App\Domain\Shared\Result;

/**
 * "Borra" una página: la archiva (se conserva con su historial, sale del público y libera su ruta). La portada y las legales
 * (de sistema) no se archivan: `409 system_page`.
 */
final class ArchivePage
{
    public function __construct(
        private readonly PageRepository $pages,
        private readonly CmsTransaction $transaction,
        private readonly PageSideEffects $effects,
        private readonly Revalidator $revalidator,
        private readonly Clock $clock,
        private readonly AuditLog $audit,
    ) {}

    /** @return Result<null> */
    public function execute(CmsActionInput $input): Result
    {
        $allowed = CmsAccess::requireEditor($input->actor);
        if ($allowed->isErr()) {
            return $allowed;
        }

        $result = $this->transaction->run(function () use ($input): Result {
            $page = $this->pages->lock($input->id);
            if ($page === null) {
                return CmsError::notFound('La página no existe');
            }
            if ($page->isArchived()) {
                return Result::ok(null);
            }
            if ($page->isSystem) {
                return CmsError::conflict('system_page', 'La portada y las páginas legales no se pueden borrar');
            }
            $archived = $page->archive($input->actor->userId, $this->clock->now());
            $this->pages->update($archived);
            $this->effects->usagesChanged($archived);
            $this->effects->linksChanged($archived, null);
            $this->audit->record(new AuditEntry($input->actor->userId, 'cms.page.archived', 'page', $page->id, ['path' => $page->path->value]));

            return Result::ok($page);
        });
        if ($result->isErr()) {
            return $result;
        }

        $before = $result->value();
        if ($before !== null && $before->isPublished()) {
            $this->revalidator->page($before);
        }

        return Result::ok(null);
    }
}
