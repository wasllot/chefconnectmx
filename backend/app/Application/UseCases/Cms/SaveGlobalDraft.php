<?php

declare(strict_types=1);

namespace App\Application\UseCases\Cms;

use App\Application\Ports\Clock;
use App\Application\Ports\Cms\CmsTransaction;
use App\Application\Ports\Cms\MediaRepository;
use App\Application\Ports\Cms\SiteGlobalRepository;
use App\Domain\Cms\ContentValidator;
use App\Domain\Cms\PageContent;
use App\Domain\Cms\SiteGlobal;
use App\Domain\Shared\Result;

/**
 * Guarda el borrador de un global (encabezado, pie, aviso, contacto) como formulario estructurado (§6.7, fase 1). Se valida
 * con las mismas reglas de URL y texto que las páginas (≤ 64 KB). No cambia lo publicado.
 */
final class SaveGlobalDraft
{
    public function __construct(
        private readonly SiteGlobalRepository $globals,
        private readonly CmsTransaction $transaction,
        private readonly ContentValidator $validator,
        private readonly MediaRepository $media,
        private readonly Clock $clock,
    ) {}

    /** @return Result<SiteGlobal> */
    public function execute(SaveGlobalInput $input): Result
    {
        $allowed = CmsAccess::requireEditor($input->actor);
        if ($allowed->isErr()) {
            return $allowed;
        }
        $content = $this->validator->validateGlobal($input->key, $input->content);
        if ($content->isErr()) {
            return $content;
        }

        return $this->transaction->run(function () use ($input, $content): Result {
            $now = $this->clock->now();
            $global = $this->globals->lock($input->key, $input->locale) ?? SiteGlobal::blank($input->key, $input->locale, $now);
            $global = $global->withDraft($content->value(), $input->actor->userId, $now);
            $this->globals->save($global);
            $this->media->replaceUsages('global', "{$input->key->value}:{$input->locale->value}", array_values(array_unique([
                ...PageContent::valuesOf($global->draft, 'mediaId'),
                ...PageContent::valuesOf($global->published ?? [], 'mediaId'),
            ])));

            return Result::ok($global);
        });
    }
}
