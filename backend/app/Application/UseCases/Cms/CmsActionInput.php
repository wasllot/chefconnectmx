<?php

declare(strict_types=1);

namespace App\Application\UseCases\Cms;

use App\Application\Actor;

/** Entrada de las acciones del CMS que solo necesitan quién y sobre qué (archivar, despublicar, borrar…). */
final readonly class CmsActionInput
{
    public function __construct(
        public Actor $actor,
        public string $id,
    ) {}
}
