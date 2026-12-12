<?php

declare(strict_types=1);

namespace App\Application\UseCases\Cms;

use App\Application\Ports\Cms\PageTranslationRef;
use App\Application\UseCases\Seo\ResolvedSeo;
use App\Domain\Cms\Media\MediaAsset;
use App\Domain\Cms\Page;
use App\Domain\Cms\PageVersion;

/**
 * Página lista para pintar: la página, la versión (publicada, o la de trabajo en vista previa), su SEO resuelto, sus traducciones
 * publicadas, las migas de pan y los medios que usa el contenido (por `mediaId`, con ruta, `alt` y derivados).
 */
final readonly class ResolvedPage
{
    /**
     * @param  list<PageTranslationRef>  $alternates  Traducciones publicadas, incluida la propia.
     * @param  list<Breadcrumb>  $breadcrumbs
     * @param  array<string, MediaAsset>  $media
     */
    public function __construct(
        public Page $page,
        public PageVersion $version,
        public ResolvedSeo $seo,
        public array $alternates,
        public array $breadcrumbs,
        public array $media,
    ) {}
}
