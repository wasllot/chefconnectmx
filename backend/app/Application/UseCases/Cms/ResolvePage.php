<?php

declare(strict_types=1);

namespace App\Application\UseCases\Cms;

use App\Application\Ports\Cms\CmsQueries;
use App\Application\Ports\Cms\RedirectRepository;
use App\Domain\Cms\CmsError;
use App\Domain\Cms\PagePath;
use App\Domain\Seo\Redirects\RedirectEngine;
use App\Domain\Shared\Result;

/**
 * Lo que hay publicado en una ruta del front: la página (con su versión publicada) o, si no hay, una redirección activa que
 * coincida con la ruta completa (`/{locale}{path}`; se sigue la cadena hasta su destino final). Si no hay nada: `not_found`.
 */
final class ResolvePage
{
    public function __construct(
        private readonly CmsQueries $queries,
        private readonly PageAssembler $assembler,
        private readonly RedirectRepository $redirects,
        private readonly CmsSettings $settings,
    ) {}

    /** @return Result<PageResolution> */
    public function execute(ResolvePageInput $input): Result
    {
        $path = PagePath::normalize($input->path);
        $page = $this->queries->findPublished($input->locale, $path);
        $version = $page?->publishedVersionId === null ? null : $this->queries->versionById($page->publishedVersionId);
        if ($page !== null && $version !== null) {
            return Result::ok(PageResolution::page($this->assembler->assemble($page, $version)));
        }

        $trace = (new RedirectEngine($this->redirects->active(), $this->settings->siteHosts))
            ->trace(PagePath::trusted($path)->localized($input->locale));
        if ($trace->chain !== [] && ! $trace->loop) {
            $last = $trace->chain[count($trace->chain) - 1];

            return Result::ok(PageResolution::redirect($last->to, $trace->chain[0]->status));
        }

        return CmsError::notFound('No hay una página publicada en esta ruta');
    }
}
