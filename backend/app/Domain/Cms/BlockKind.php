<?php

declare(strict_types=1);

namespace App\Domain\Cms;

/** Bloque reutilizable: una sección completa (varios componentes) o un solo componente. */
enum BlockKind: string
{
    case Section = 'section';
    case Component = 'component';
}
