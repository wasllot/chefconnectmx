<?php

declare(strict_types=1);

namespace App\Application\Ports\Cms;

use App\Domain\Cms\GlobalKey;
use App\Domain\Cms\SiteGlobal;
use App\Domain\Shared\Locale;

/** Globales del sitio (encabezado, pie, aviso, contacto) por idioma. */
interface SiteGlobalRepository
{
    /** Con candado de escritura: úsalo dentro de `CmsTransaction::run`. */
    public function lock(GlobalKey $key, Locale $locale): ?SiteGlobal;

    /** Inserta o reemplaza. */
    public function save(SiteGlobal $global): void;
}
