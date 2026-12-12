<?php

declare(strict_types=1);

namespace App\Domain\Seo;

/**
 * A qué se aplican los metadatos SEO: páginas del builder, perfiles de aliado, landings de zona y de ocasión, y el listado
 * `/allies` (`entity_id = 'allies'`). Las ocasiones se identifican por su clave (`christmas`), no por un UUID.
 */
enum SeoEntityType: string
{
    case Page = 'page';
    case Ally = 'ally';
    case Zone = 'zone';
    case Occasion = 'occasion';
    case Listing = 'listing';
}
