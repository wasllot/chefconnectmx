<?php

declare(strict_types=1);

namespace App\Application\UseCases\Seo;

/** Imagen para compartir (OG/Twitter): ruta relativa del disco público (el front arma la URL con `mediaBaseUrl`). */
final readonly class SeoImage
{
    public function __construct(
        public string $path,
        public ?int $width,
        public ?int $height,
        public string $alt,
        public ?string $mediaId,
    ) {}
}
