<?php

declare(strict_types=1);

namespace App\Application\UseCases\Cms;

use App\Application\Ports\Clock;
use App\Application\Ports\Cms\CmsQueries;
use App\Application\Ports\Cms\PreviewTokens;
use App\Domain\Cms\CmsError;
use App\Domain\Shared\Result;

/**
 * `GET /cms/pages/preview?token=…`: la página con su versión de trabajo (o la del token), aunque no esté publicada. Sin token
 * válido o vencido → `forbidden`.
 */
final class PreviewPage
{
    public function __construct(
        private readonly PreviewTokens $tokens,
        private readonly CmsQueries $queries,
        private readonly PageAssembler $assembler,
        private readonly Clock $clock,
    ) {}

    /** @return Result<ResolvedPage> */
    public function execute(PreviewPageInput $input): Result
    {
        $grant = $this->tokens->verify($input->token, $this->clock->now());
        if ($grant === null) {
            return CmsError::forbidden('El enlace de vista previa no es válido o ya venció');
        }
        $page = $this->queries->findPage($grant->pageId);
        if ($page === null || $page->isArchived()) {
            return CmsError::notFound('La página ya no existe');
        }
        $version = $grant->versionNo === null
            ? $this->queries->latestVersion($page->id)
            : $this->queries->version($page->id, $grant->versionNo);
        if ($version === null) {
            return CmsError::notFound('La página no tiene contenido');
        }

        return Result::ok($this->assembler->assemble($page, $version));
    }
}
