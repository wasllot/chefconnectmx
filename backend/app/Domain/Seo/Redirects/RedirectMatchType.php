<?php

declare(strict_types=1);

namespace App\Domain\Seo\Redirects;

/**
 * Cómo compara una redirección su origen con la ruta pedida:
 *  - `exact`: la ruta normalizada es igual al origen.
 *  - `prefix`: la ruta es el origen o cuelga de él por segmentos (`/blog` cubre `/blog/x`, no `/blogger`); el resto se agrega al
 *    destino (`/blog/x` → `{destino}/x`).
 *  - `regex`: expresión regular (sintaxis común a PCRE y JavaScript) sobre la ruta normalizada; el destino admite `$1`…`$9`.
 */
enum RedirectMatchType: string
{
    case Exact = 'exact';
    case Prefix = 'prefix';
    case Regex = 'regex';
}
