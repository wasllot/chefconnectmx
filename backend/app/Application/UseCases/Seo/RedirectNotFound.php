<?php

declare(strict_types=1);

namespace App\Application\UseCases\Seo;

use App\Application\Ports\Cms\CmsTransaction;
use App\Application\Ports\Cms\NotFoundLog;
use App\Application\UseCases\Cms\CacheTags;
use App\Application\UseCases\Cms\CmsAccess;
use App\Application\UseCases\Cms\Revalidator;
use App\Domain\Cms\CmsError;
use App\Domain\Seo\NotFound\NotFoundStatus;
use App\Domain\Seo\Redirects\RedirectMatchType;
use App\Domain\Seo\Redirects\RedirectOrigin;
use App\Domain\Shared\Result;

/** Crea una redirección exacta desde una ruta del registro de 404 y la marca como `redirected`. */
final class RedirectNotFound
{
    public function __construct(
        private readonly NotFoundLog $log,
        private readonly RedirectWriter $writer,
        private readonly CmsTransaction $transaction,
        private readonly Revalidator $revalidator,
    ) {}

    /** @return Result<string> id de la redirección */
    public function execute(RedirectNotFoundInput $input): Result
    {
        $allowed = CmsAccess::requireEditor($input->actor);
        if ($allowed->isErr()) {
            return $allowed;
        }

        $result = $this->transaction->run(function () use ($input): Result {
            $entry = $this->log->find($input->id);
            if ($entry === null) {
                return CmsError::notFound('Esa ruta no está en el registro de 404');
            }
            $rule = $this->writer->create(
                new RedirectDraft($entry->path, $input->target, $input->statusCode, RedirectMatchType::Exact, true, true, 'Desde el registro de 404'),
                RedirectOrigin::Manual,
                $input->actor->userId,
            );
            if ($rule->isErr()) {
                return $rule;
            }
            $this->log->setStatus($entry->id, NotFoundStatus::Redirected, $rule->value()->id);

            return Result::ok($rule->value()->id);
        });
        if ($result->isOk()) {
            $this->revalidator->tags([CacheTags::REDIRECTS]);
        }

        return $result;
    }
}
