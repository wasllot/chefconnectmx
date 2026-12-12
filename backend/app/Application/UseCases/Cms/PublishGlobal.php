<?php

declare(strict_types=1);

namespace App\Application\UseCases\Cms;

use App\Application\Ports\AuditEntry;
use App\Application\Ports\AuditLog;
use App\Application\Ports\Clock;
use App\Application\Ports\Cms\CmsTransaction;
use App\Application\Ports\Cms\SiteGlobalRepository;
use App\Domain\Cms\CmsError;
use App\Domain\Cms\SiteGlobal;
use App\Domain\Shared\Result;

/** Publica el borrador de un global en un idioma, registra sus enlaces (cuentan como entrantes) y avisa al front (`cms:globals`). */
final class PublishGlobal
{
    public function __construct(
        private readonly SiteGlobalRepository $globals,
        private readonly CmsTransaction $transaction,
        private readonly PageSideEffects $effects,
        private readonly Revalidator $revalidator,
        private readonly Clock $clock,
        private readonly AuditLog $audit,
    ) {}

    /** @return Result<SiteGlobal> */
    public function execute(GlobalActionInput $input): Result
    {
        $allowed = CmsAccess::requireEditor($input->actor);
        if ($allowed->isErr()) {
            return $allowed;
        }

        $result = $this->transaction->run(function () use ($input): Result {
            $global = $this->globals->lock($input->key, $input->locale);
            if ($global === null) {
                return CmsError::notFound('Ese global no tiene borrador que publicar');
            }
            $published = $global->publish($input->actor->userId, $this->clock->now());
            $this->globals->save($published);
            $id = "{$input->key->value}:{$input->locale->value}";
            $this->effects->globalLinksChanged($id, $input->locale, $published->published);
            $this->audit->record(new AuditEntry($input->actor->userId, 'cms.global.published', 'site_global', $id));

            return Result::ok($published);
        });
        if ($result->isOk()) {
            $this->revalidator->tags([CacheTags::GLOBALS, CacheTags::globals($input->locale)]);
        }

        return $result;
    }
}
