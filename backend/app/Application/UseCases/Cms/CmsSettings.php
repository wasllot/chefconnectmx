<?php

declare(strict_types=1);

namespace App\Application\UseCases\Cms;

use App\Domain\Cms\BlockCatalog;
use App\Domain\Cms\ReservedSegments;
use App\Domain\Shared\Locale;

/** Ajustes del CMS que vienen de la configuración (los arma `CmsServiceProvider`). */
final readonly class CmsSettings
{
    /**
     * @param  list<string>  $siteHosts  Hosts propios (el de `FRONTEND_URL` y los de `CMS_SITE_HOSTS`), en minúsculas.
     * @param  list<string>  $reservedSegments
     * @param  list<string>  $editablePaths  Rutas exactas de páginas en código que el CMS puede reemplazar (`/faq`).
     */
    public function __construct(
        public string $frontendUrl,
        public array $siteHosts,
        public array $reservedSegments,
        public string $puckVersion,
        public int $maxUploadBytes,
        public int $previewTtlMinutes,
        public BlockCatalog $catalog,
        public array $editablePaths = ReservedSegments::EDITABLE_PATHS,
    ) {}

    /** URL pública absoluta de una ruta sin prefijo de idioma (`/nosotros` → `https://…/es/nosotros`). */
    public function publicUrl(Locale $locale, string $path): string
    {
        return rtrim($this->frontendUrl, '/').'/'.$locale->value.($path === '/' ? '' : $path);
    }
}
