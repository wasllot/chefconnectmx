<?php

declare(strict_types=1);

namespace App\Application\UseCases\Seo;

use App\Application\Ports\AuditEntry;
use App\Application\Ports\AuditLog;
use App\Application\Ports\Cms\CmsTransaction;
use App\Application\Ports\Cms\RedirectRepository;
use App\Application\UseCases\Cms\CacheTags;
use App\Application\UseCases\Cms\CmsAccess;
use App\Application\UseCases\Cms\CmsActionInput;
use App\Application\UseCases\Cms\Revalidator;
use App\Domain\Cms\CmsError;
use App\Domain\Shared\Result;

/** Borra una redirección. */
final class DeleteRedirect
{
    public function __construct(
        private readonly RedirectRepository $redirects,
        private readonly CmsTransaction $transaction,
        private readonly Revalidator $revalidator,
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
            $rule = $this->redirects->find($input->id);
            if ($rule === null) {
                return CmsError::notFound('La redirección no existe');
            }
            $this->redirects->delete($rule->id);
            $this->audit->record(new AuditEntry($input->actor->userId, 'seo.redirect.deleted', 'redirect', $rule->id, [
                'source' => $rule->sourcePath,
                'target' => $rule->target,
            ]));

            return Result::ok(null);
        });
        if ($result->isOk()) {
            $this->revalidator->tags([CacheTags::REDIRECTS]);
        }

        return $result;
    }
}
