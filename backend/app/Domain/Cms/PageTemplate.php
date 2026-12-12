<?php

declare(strict_types=1);

namespace App\Domain\Cms;

/** Plantilla de maquetación de una página (columna `pages.template`): decide el marco que pinta el front y la plantilla SEO. */
enum PageTemplate: string
{
    case Default = 'default';
    case Landing = 'landing';
    case Legal = 'legal';
    case Home = 'home';
}
