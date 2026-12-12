<?php

declare(strict_types=1);

namespace App\Application\UseCases\Cms;

/** Un paso de las migas de pan: nombre y ruta sin prefijo de idioma. */
final readonly class Breadcrumb
{
    public function __construct(
        public string $name,
        public string $path,
    ) {}
}
