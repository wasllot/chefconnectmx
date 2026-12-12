<?php

declare(strict_types=1);

namespace App\Application\UseCases\Cms;

use App\Application\Ports\AuditEntry;
use App\Application\Ports\AuditLog;
use App\Application\Ports\Clock;
use App\Application\Ports\Cms\CmsTransaction;
use App\Application\Ports\Cms\PageRepository;
use App\Domain\Cms\CmsError;
use App\Domain\Cms\ContentValidator;
use App\Domain\Cms\PublishPlan;
use App\Domain\Shared\Result;

/**
 * Publica una versión ya o la programa. Antes vuelve a validar el contenido contra el catálogo vigente (pudo cambiar desde que
 * se guardó). Al publicar: la versión queda `published`, se recalculan usos y enlaces, se audita y se avisa al front
 * (revalidación de la ruta, sus traducciones y el sitemap). Programar no avisa: lo hará la tarea `cms:publish-scheduled`.
 */
final class PublishPage
{
    public function __construct(
        private readonly PageRepository $pages,
        private readonly CmsTransaction $transaction,
        private readonly ContentValidator $validator,
        private readonly PagePublisher $publisher,
        private readonly Revalidator $revalidator,
        private readonly Clock $clock,
        private readonly AuditLog $audit,
    ) {}

    /** @return Result<PublishOutcome> */
    public function execute(PublishPageInput $input): Result
    {
        $allowed = CmsAccess::requireEditor($input->actor);
        if ($allowed->isErr()) {
            return $allowed;
        }
        $plan = PublishPlan::decide($this->clock->now(), $input->publishAt, $input->unpublishAt);
        if ($plan->isErr()) {
            return $plan;
        }
        $plan = $plan->value();

        $result = $this->transaction->run(function () use ($input, $plan): Result {
            $page = $this->pages->lock($input->pageId);
            if ($page === null || $page->isArchived()) {
                return CmsError::notFound('La página no existe');
            }
            $version = $input->versionNo === null
                ? $this->pages->latestVersion($page->id)
                : $this->pages->version($page->id, $input->versionNo);
            if ($version === null) {
                return CmsError::notFound('Esa versión no existe');
            }
            // Ida y vuelta por JSON: el validador recibe lo mismo que llegaría por HTTP (objetos vacíos como arreglos).
            $valid = $this->validator->validatePage(json_decode($version->content->toJson(), true));
            if ($valid->isErr()) {
                return $valid;
            }

            $actorId = $input->actor->userId;
            if ($plan->isImmediate()) {
                $page = $this->publisher->publishNow($page, $version, $plan->unpublishAt, $actorId);

                return Result::ok(['page' => $page, 'versionNo' => $version->versionNo, 'notify' => true]);
            }

            $publishAt = $plan->publishAt;
            if ($publishAt === null) {
                return CmsError::invalid('publishAt', 'Fecha de publicación no válida', 'invalid_schedule');
            }
            $page = $page->schedule($version->id, $publishAt, $plan->unpublishAt, $actorId, $this->clock->now());
            $this->pages->update($page);
            $this->audit->record(new AuditEntry($actorId, 'cms.page.scheduled', 'page', $page->id, [
                'versionNo' => $version->versionNo,
                'publishAt' => $publishAt->format(DATE_ATOM),
            ]));

            return Result::ok(['page' => $page, 'versionNo' => $version->versionNo, 'notify' => false]);
        });
        if ($result->isErr()) {
            return $result;
        }

        ['page' => $page, 'versionNo' => $versionNo, 'notify' => $notify] = $result->value();
        if ($notify) {
            $this->revalidator->page($page);
        }

        return Result::ok(new PublishOutcome($page->status, $versionNo, $page->publishedAt, $page->publishAt, $page->unpublishAt));
    }
}
