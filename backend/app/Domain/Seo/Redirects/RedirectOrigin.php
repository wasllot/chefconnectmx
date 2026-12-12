<?php

declare(strict_types=1);

namespace App\Domain\Seo\Redirects;

/** De dónde salió una redirección: creada a mano, automática al cambiar la ruta de una página publicada, o importada por CSV. */
enum RedirectOrigin: string
{
    case Manual = 'manual';
    case AutoSlugChange = 'auto_slug_change';
    case Import = 'import';
}
