<?php

declare(strict_types=1);

namespace App\Application\UseCases\Seo;

use App\Application\Actor;

/** `POST /admin/seo/not-found/{id}/redirect`: a dónde redirigir esa ruta 404 y con qué código. */
final readonly class RedirectNotFoundInput
{
    public function __construct(
        public Actor $actor,
        public int $id,
        public string $target,
        public int $statusCode = 301,
    ) {}
}
