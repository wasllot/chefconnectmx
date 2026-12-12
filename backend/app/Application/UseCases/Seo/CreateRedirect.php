<?php

declare(strict_types=1);

namespace App\Application\UseCases\Seo;

use App\Application\Ports\Cms\CmsTransaction;
use App\Application\UseCases\Cms\CacheTags;
use App\Application\UseCases\Cms\CmsAccess;
use App\Application\UseCases\Cms\Revalidator;
use App\Domain\Seo\Redirects\RedirectOrigin;
use App\Domain\Seo\Redirects\RedirectRule;
use App\Domain\Shared\Result;

/** Crea una redirección a mano (rechaza bucles con `422 redirect_loop`) y avisa al front para refrescar la instantánea. */
final class CreateRedirect
{
    public function __construct(
        private readonly RedirectWriter $writer,
        private readonly CmsTransaction $transaction,
        private readonly Revalidator $revalidator,
    ) {}

    /** @return Result<RedirectRule> */
    public function execute(SaveRedirectInput $input): Result
    {
        $allowed = CmsAccess::requireEditor($input->actor);
        if ($allowed->isErr()) {
            return $allowed;
        }
        $result = $this->transaction->run(fn (): Result => $this->writer->create($input->draft, RedirectOrigin::Manual, $input->actor->userId));
        if ($result->isOk()) {
            $this->revalidator->tags([CacheTags::REDIRECTS]);
        }

        return $result;
    }
}
