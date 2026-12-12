<?php

declare(strict_types=1);

namespace App\Application\UseCases\Seo;

use App\Application\Ports\Cms\CmsTransaction;
use App\Application\Ports\Cms\RedirectRepository;
use App\Application\UseCases\Cms\CacheTags;
use App\Application\UseCases\Cms\CmsAccess;
use App\Application\UseCases\Cms\Revalidator;
use App\Domain\Cms\CmsError;
use App\Domain\Seo\Redirects\RedirectRule;
use App\Domain\Shared\Result;

/** Edita una redirección (mismas reglas que al crearla). */
final class UpdateRedirect
{
    public function __construct(
        private readonly RedirectRepository $redirects,
        private readonly RedirectWriter $writer,
        private readonly CmsTransaction $transaction,
        private readonly Revalidator $revalidator,
    ) {}

    /** @return Result<RedirectRule> */
    public function execute(UpdateRedirectInput $input): Result
    {
        $allowed = CmsAccess::requireEditor($input->actor);
        if ($allowed->isErr()) {
            return $allowed;
        }

        $result = $this->transaction->run(function () use ($input): Result {
            $current = $this->redirects->find($input->id);
            if ($current === null) {
                return CmsError::notFound('La redirección no existe');
            }
            $draft = new RedirectDraft(
                source: $input->source ?? $current->sourcePath,
                target: $input->target ?? $current->target,
                statusCode: $input->statusCode ?? $current->statusCode,
                matchType: $input->matchType ?? $current->matchType,
                preserveQuery: $input->preserveQuery ?? $current->preserveQuery,
                isActive: $input->isActive ?? $current->isActive,
                note: $input->note ?? $current->note,
            );

            return $this->writer->update($current, $draft, $input->actor->userId);
        });
        if ($result->isOk()) {
            $this->revalidator->tags([CacheTags::REDIRECTS]);
        }

        return $result;
    }
}
