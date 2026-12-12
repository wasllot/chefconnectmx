<?php

declare(strict_types=1);

namespace App\Domain\Cms;

/** Tipo de una versión de página. Se conservan las últimas 50 `autosave` y todas las `draft` y `published`. */
enum VersionKind: string
{
    case Autosave = 'autosave';
    case Draft = 'draft';
    case Published = 'published';
}
