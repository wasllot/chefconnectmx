<?php

declare(strict_types=1);

namespace App\Domain\Seo\NotFound;

/** Estado de una ruta del registro de 404: por revisar, ignorada o ya redirigida. */
enum NotFoundStatus: string
{
    case Open = 'open';
    case Ignored = 'ignored';
    case Redirected = 'redirected';
}
