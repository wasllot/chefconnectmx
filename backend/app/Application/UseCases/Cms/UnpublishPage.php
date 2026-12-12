<?php

declare(strict_types=1);

namespace App\Application\UseCases\Cms;

use App\Application\Ports\Cms\CmsTransaction;
use App\Application\Ports\Cms\PageRepository;
use App\Domain\Cms\CmsError;
use App\Domain\Cms\PageStatus;
use App\Domain\Shared\Result;

/** Retira una página del público (vuelve a borrador) y cancela lo programado. Idempotente. */
final class UnpublishPage
{
    public function __construct(
        private readonly PageRepository $pages,
        private readonly CmsTransaction $transaction,
        private readonly PagePublisher $publisher,
        private readonly Revalidator $revalidator,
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
            if ($page === null || $page->isArchived()) {
                return CmsError::notFound('La página no existe');
            }
            if ($page->status === PageStatus::Draft) {
                return Result::ok(null);
            }
            $this->publisher->unpublishNow($page, $input->actor->userId);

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
