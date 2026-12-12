<?php

declare(strict_types=1);

namespace App\Application\Ports\Cms;

/** Dimensiones de una imagen leídas de su cabecera (sin decodificarla completa). */
final readonly class ImageInfo
{
    public function __construct(
        public int $width,
        public int $height,
    ) {}
}
